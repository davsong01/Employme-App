<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentResitGrant;
use App\Models\Mocks;
use App\Models\Module;
use App\Models\Program;
use App\Models\Result;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class AssessmentResitService
{
    public function ready(): bool
    {
        return Schema::hasTable('assessment_resit_grants');
    }

    public function canManage($actor, array $definition): bool
    {
        return $this->ready() && ! empty($definition['max_score']) && empty($definition['reference_only'])
            && app(AssessmentPermissions::class)->allows($actor, $definition['program_id'], 'results.destroy');
    }

    public function assessment(array $definition): Assessment
    {
        if (! empty($definition['assessment_id'])) {
            return Assessment::whereKey($definition['assessment_id'])->where('program_id', $definition['program_id'])->firstOrFail();
        }

        return Assessment::firstOrCreate(['legacy_key' => $definition['program_id'].':'.$definition['key']], collect($definition)->except(['key', 'reference_only', 'assessment_id'])->all());
    }

    /** Copies a known legacy baseline only on an explicit write. Unknown times stay null. */
    public function captureBaseline(Transaction $enrolment, array $definition): ?AssessmentAttempt
    {
        app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $definition['phase']);
        $assessment = $this->assessment($definition);
        $reference = 'offline';
        if ($definition['delivery'] === 'online') {
            $model = $definition['phase'] === 'pre' ? Mocks::class : Result::class;
            $row = $model::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->where('module_id', $definition['module_id'])->first();
            if (! $row) {
                return null;
            }
            $reference = $row->getTable().':'.$row->id;
        }
        try {
            $source = app(AssessmentMarkingService::class)->prepare($enrolment, $definition, $reference);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || ! isset($row) || (int) $row->redo_test !== 1) {
                throw $exception;
            }
            // Preserve the last submission even when a legacy category resit left its row flagged.
            $source = ['key' => app(LegacyAssessmentCatalog::class)->submissionKey($reference, $row->toArray()),
                'score' => $definition['category'] === 'class_test' ? $row->class_test_score : $row->certification_test_score,
                'feedback' => trim(strip_tags(($row->grader_comment ?? '')."\n".($row->facilitator_comment ?? ''))) ?: null,
                'answers' => json_decode($row->certification_test_details ?? $row->class_test_details ?? '{}', true), 'row' => $row];
        }
        $existing = AssessmentAttempt::where('source_key', $source['key'])->first();
        if ($existing) {
            return $existing;
        }
        if ($source['score'] === null && ! $source['row']) {
            return null;
        }
        $knownMarked = ($definition['category'] === 'class_test' && $source['row']?->class_test_details !== null)
            || (float) $source['score'] > 0 || ! empty($source['row']?->grader) || ! empty($source['row']?->marked_by);

        return $assessment->attempts()->create([
            'user_id' => $enrolment->user_id, 'source_key' => $source['key'],
            'attempt_number' => $assessment->attempts()->where('user_id', $enrolment->user_id)->max('attempt_number') + 1,
            'status' => $knownMarked ? 'marked' : ($definition['delivery'] === 'offline' ? 'awaiting_assessment' : 'awaiting_marking'),
            'score' => $source['score'], 'feedback' => $source['feedback'], 'answers' => $source['answers'],
            'legacy_result_table' => $source['row']?->getTable(), 'legacy_result_id' => $source['row']?->id,
            'assessment_snapshot' => array_merge(collect($definition)->except('assessment_id')->all(), ['legacy_baseline' => true]),
        ]);
    }

    public function authorize(Transaction $enrolment, array $definition, array $data, $actor): AssessmentResitGrant
    {
        abort_unless($this->canManage($actor, $definition), 403);
        $data = Validator::make($data, ['reason' => 'nullable|string|max:2000', 'expires_at' => 'required|date|after:now'])->validate();
        if ($definition['delivery'] === 'online') {
            $module = Module::whereKey($definition['module_id'])->where('program_id', $enrolment->program_id)->firstOrFail();
            abort_if($definition['phase'] === 'post' && (int) $module->computation_status !== 1, 422, 'Enable this module for assessment before granting a resit.');
            abort_if($definition['phase'] === 'pre' && ! Program::findOrFail($enrolment->program_id)->hasmock, 422, 'Enable pre-tests for this program before granting a resit.');
        }

        return DB::transaction(function () use ($enrolment, $definition, $data, $actor) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            $assessment = $this->assessment($definition);
            abort_if($assessment->attempts()->where('user_id', $enrolment->user_id)->whereNotNull('active_key')->exists(), 409, 'An attempt is already open. Complete or revoke it before authorizing another resit.');
            abort_if($this->available($assessment->id, $enrolment->user_id), 409, 'An active resit authorization already exists.');
            $baseline = $this->captureBaseline($enrolment, $definition);
            app(AssessmentOutcomeService::class)->refresh($assessment, $enrolment->user_id);
            $grant = AssessmentResitGrant::create([
                'assessment_id' => $assessment->id, 'user_id' => $enrolment->user_id, 'delivery' => $definition['delivery'],
                'authorized_by' => $actor->id, 'authorizer_name' => $actor->name,
                'authorizer_role' => implode(', ', (array) $actor->roles), 'authorizer_model' => get_class($actor),
                'reason' => $data['reason'] ?? '', 'expires_at' => Carbon::parse($data['expires_at']),
            ]);
            if ($definition['delivery'] === 'offline') {
                $attempt = $assessment->attempts()->create([
                    'user_id' => $enrolment->user_id, 'source_key' => 'offline-resit:'.$grant->id,
                    'active_key' => 'offline:'.$assessment->id.':'.$enrolment->user_id, 'resit_grant_id' => $grant->id,
                    'attempt_number' => $assessment->attempts()->where('user_id', $enrolment->user_id)->max('attempt_number') + 1,
                    'status' => 'awaiting_assessment', 'assessment_snapshot' => collect($definition)->except('assessment_id')->all(),
                ]);
                $grant->update(['attempt_id' => $attempt->id]);
            }

            return $grant;
        });
    }

    /** Authorize one or more selected modules together while retaining per-module grants. */
    public function authorizeMany(Transaction $enrolment, array $definitions, array $data, $actor): array
    {
        return DB::transaction(function () use ($enrolment, $definitions, $data, $actor) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            $created = [];
            $alreadyActive = 0;
            $noPreviousAttempt = 0;
            foreach ($definitions as $definition) {
                $assessment = $this->assessment($definition);
                if ($this->available($assessment->id, $enrolment->user_id)) {
                    $alreadyActive++;
                    continue;
                }
                $baseline = $this->captureBaseline($enrolment, $definition);
                $created[] = $this->authorize($enrolment, $definition, $data, $actor);
            }

            return ['created' => $created, 'already_active' => $alreadyActive, 'no_previous_attempt' => $noPreviousAttempt];
        });
    }

    public function available(int $assessmentId, int $userId): ?AssessmentResitGrant
    {
        if (! $this->ready()) {
            return null;
        }

        return AssessmentResitGrant::where('assessment_id', $assessmentId)->where('user_id', $userId)->whereNull('consumed_at')->whereNull('revoked_at')->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->first();
    }

    public function consume(AssessmentAttempt $attempt): void
    {
        if (! $attempt->resit_grant_id) {
            return;
        }
        $grant = AssessmentResitGrant::whereKey($attempt->resit_grant_id)->lockForUpdate()->firstOrFail();
        abort_if($grant->revoked_at, 409, 'This resit authorization was revoked.');
        if ($attempt->assessment_snapshot['delivery'] === 'offline' && ! $grant->consumed_at) {
            abort_if($grant->expires_at && now()->gte($grant->expires_at), 403, 'The score-entry window for this resit has expired.');
        }
        if (! $grant->consumed_at) {
            $grant->update(['consumed_at' => now(), 'attempt_id' => $attempt->id]);
        }
    }

    public function revoke(Transaction $enrolment, array $definition, int $grantId, string $reason, $actor): void
    {
        abort_unless($this->canManage($actor, $definition), 403);
        Validator::make(['reason' => $reason], ['reason' => 'nullable|string|max:2000'])->validate();
        DB::transaction(function () use ($enrolment, $definition, $grantId, $reason, $actor) {
            Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            $assessment = $this->assessment($definition);
            $grant = AssessmentResitGrant::whereKey($grantId)->where('assessment_id', $assessment->id)->where('user_id', $enrolment->user_id)->lockForUpdate()->firstOrFail();
            abort_if($grant->consumed_at || $grant->revoked_at, 409, 'This authorization has already ended.');
            $grant->update(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revoker_name' => $actor->name, 'revoker_role' => implode(', ', (array) $actor->roles), 'revoker_model' => get_class($actor), 'revocation_reason' => $reason ?: null]);
            if ($grant->attempt_id) {
                AssessmentAttempt::whereKey($grant->attempt_id)->whereIn('status', ['in_progress', 'awaiting_assessment'])->update(['status' => 'voided', 'active_key' => null]);
            }
        });
    }
}
