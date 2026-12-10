<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Mocks;
use App\Models\Module;
use App\Models\Result;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Bridges existing submissions to audited attempts without requiring a destructive import. */
class AssessmentMarkingService
{
    public function ready(): bool
    {
        return Schema::hasColumn('assessment_attempts', 'source_key')
            && Schema::hasColumn('assessment_score_changes', 'context');
    }

    public function canGrade($actor, array $definition): bool
    {
        return $definition['category'] !== 'class_test' && $this->canSelectOutcome($actor, $definition);
    }

    public function canSelectOutcome($actor, array $definition): bool
    {
        $permission = AssessmentPermissions::EDIT[$definition['category']] ?? null;

        return $permission && ! empty($definition['max_score']) && empty($definition['reference_only'])
            && app(AssessmentPermissions::class)->allows($actor, $definition['program_id'], $permission);
    }

    /** Read-only form state. The fingerprint detects changed scores, feedback or resit answers. */
    public function prepare(Transaction $enrolment, array $definition, string $reference): array
    {
        $source = $this->source($enrolment, $definition, $reference);
        $attempt = AssessmentAttempt::where('source_key', $source['key'])->first();
        $revision = $attempt?->grade_revision ?? 0;
        $lastChange = $attempt?->scoreChanges()->reorder('revision', 'desc')->first();
        $feedback = $revision > 0 ? $attempt->feedback : ($source['raw_feedback'][0] ?? $attempt?->feedback ?? $source['feedback']);
        $facilitatorFeedback = $lastChange?->context['new_facilitator_feedback'] ?? ($source['raw_feedback'][1] ?? null);
        $recordedDate = $definition['delivery'] === 'offline' && $attempt && ! $attempt->completed_on
            ? $attempt->scoreChanges()->first()?->changed_at : null;

        return array_merge($source, [
            'reference' => $reference, 'feedback' => $feedback, 'facilitator_feedback' => $facilitatorFeedback, 'revision' => $revision,
            'max_score' => $attempt?->assessment_snapshot['max_score'] ?? $definition['max_score'],
            'completed_on' => $attempt?->completed_on?->format('Y-m-d') ?? $recordedDate?->format('Y-m-d'),
            'completed_on_is_fallback' => $recordedDate !== null,
            'last_change' => $lastChange ? ['actor_id' => $lastChange->actor_id, 'actor_name' => $lastChange->actor_name,
                'actor_role' => $lastChange->actor_role, 'changed_at' => $lastChange->changed_at,
                'performed_by' => $lastChange->context['performed_by'] ?? null] : null,
            'token' => hash('sha256', json_encode([$source['key'], $source['score'], $source['raw_feedback'], $source['answers'], $revision, $feedback, $facilitatorFeedback, $definition['max_score']])),
        ]);
    }

    private function source(Transaction $enrolment, array $definition, string $reference, bool $lock = false): array
    {
        abort_unless((int) $definition['program_id'] === (int) $enrolment->program_id, 404);
        if (preg_match('/^attempt:(\d+)$/', $reference, $native)) {
            $attempt = AssessmentAttempt::whereKey($native[1])->where('user_id', $enrolment->user_id)->where('assessment_id', $definition['assessment_id'] ?? 0)->firstOrFail();
            abort_unless(in_array($attempt->status, ['marked', 'awaiting_marking'], true), 409, 'This attempt is not ready for marking.');
            $row = null;
            if ($attempt->legacy_result_id && in_array($attempt->legacy_result_table, ['results', 'mocks'], true)) {
                $model = $attempt->legacy_result_table === 'results' ? Result::class : Mocks::class;
                $candidate = $model::whereKey($attempt->legacy_result_id)->where('user_id', $enrolment->user_id)->where('program_id', $enrolment->program_id)->first();
                if ($candidate && app(LegacyAssessmentCatalog::class)->submissionKey($candidate->getTable().':'.$candidate->id, $candidate->toArray()) === $attempt->source_key) {
                    $row = $candidate;
                }
            }

            return ['key' => $attempt->source_key, 'score' => $attempt->score, 'feedback' => $attempt->feedback,
                'raw_feedback' => $row ? [$row->grader_comment, $row->facilitator_comment] : [$attempt->feedback, null],
                'answers' => $attempt->answers, 'row' => $row];
        }
        if ($reference === 'offline') {
            abort_unless($definition['delivery'] === 'offline' && isset(LegacyAssessmentCatalog::OFFLINE[$definition['category']]), 404);
            if (app(AssessmentResitService::class)->ready() && isset($definition['assessment_id'])) {
                $latest = AssessmentAttempt::where('assessment_id', $definition['assessment_id'])->where('user_id', $enrolment->user_id)
                    ->whereIn('status', ['marked', 'awaiting_assessment'])->orderByDesc('attempt_number')->first();
                if ($latest) {
                    if ($latest->resit_grant_id && $latest->status === 'awaiting_assessment') {
                        $grant = \App\Models\AssessmentResitGrant::findOrFail($latest->resit_grant_id);
                        abort_if($grant->revoked_at || ($grant->expires_at && now()->gte($grant->expires_at)), 409, 'The offline resit score-entry window has ended.');
                    }

                    $lastChange = $latest->scoreChanges()->reorder('revision', 'desc')->first();
                    return ['key' => $latest->source_key, 'score' => $latest->score, 'feedback' => $latest->feedback,
                        'raw_feedback' => [$latest->feedback, $lastChange?->context['new_facilitator_feedback'] ?? null], 'answers' => $latest->answers, 'row' => null];
                }
            }
            $field = LegacyAssessmentCatalog::OFFLINE[$definition['category']]['field'];
            $summary = (array) $enrolment->training_result;
            $score = $summary[$field] ?? null;
            // Preserve pre-summary production scores as the initial baseline.
            if ($score === null) {
                $legacyField = $definition['category'] === 'role_play' ? 'role_play_score' : $field;
                $rows = Result::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->get();
                $values = $rows->pluck($legacyField)->filter(fn ($value) => $value !== null);
                $score = $values->isEmpty() ? null : $values->sum();
            }

            return ['key' => 'offline:'.$enrolment->id.':'.$definition['category'], 'score' => $score,
                'feedback' => null, 'raw_feedback' => null, 'answers' => null, 'row' => null];
        }
        abort_unless(preg_match('/^(results|mocks):(\d+)$/', $reference, $match), 404);
        abort_unless($definition['delivery'] === 'online' && $match[1] === ($definition['phase'] === 'pre' ? 'mocks' : 'results'), 404);
        $model = $match[1] === 'mocks' ? Mocks::class : Result::class;
        $query = $model::whereKey($match[2])->where('program_id', $enrolment->program_id)
            ->where('user_id', $enrolment->user_id)->where('module_id', $definition['module_id']);
        $row = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        // `redo_test` is a legacy row flag and can remain set after an old resit flow.
        // Active resits are represented by assessment attempts and grants; the flag alone
        // must not prevent staff from marking this saved submission.
        $answers = $row->certification_test_details ?? $row->class_test_details;
        $field = $definition['category'] === 'class_test' ? 'class_test_score' : 'certification_test_score';

        return ['key' => app(LegacyAssessmentCatalog::class)->submissionKey($reference, $row->toArray()), 'score' => $row->{$field},
            'feedback' => trim(strip_tags(($row->grader_comment ?? '')."\n".($row->facilitator_comment ?? ''))) ?: null,
            'raw_feedback' => [$row->grader_comment, $row->facilitator_comment],
            'answers' => is_string($answers) ? json_decode($answers, true) : null, 'row' => $row];
    }

    public function save(Transaction $enrolment, array $definition, string $reference, array $data, $actor, bool $systemReason = false): AssessmentAttempt
    {
        abort_unless($this->ready(), 503, 'Assessment migrations must be applied before marking.');
        abort_unless($this->canGrade($actor, $definition), 403);
        Validator::make($data, ['score' => 'required|integer', 'reason' => 'required|string|max:2000', 'token' => 'required|string|size:64',
            'feedback' => 'nullable|string|max:20000', 'facilitator_feedback' => 'nullable|string|max:20000',
            'previous_facilitator_feedback' => 'nullable|string|max:20000'])->validate();

        return DB::transaction(function () use ($enrolment, $definition, $reference, $data, $actor, $systemReason) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $definition['phase']);
            $source = $this->source($enrolment, $definition, $reference, true);
            $current = $this->prepare($enrolment, $definition, $reference);
            if (! hash_equals($current['token'], (string) ($data['token'] ?? ''))) {
                throw ValidationException::withMessages(['revision' => 'This assessment changed. Reload its details before saving.']);
            }
            $assessment = app(AssessmentResitService::class)->ready() ? app(AssessmentResitService::class)->assessment($definition) : Assessment::firstOrCreate(['legacy_key' => $enrolment->program_id.':'.$definition['key']],
                collect($definition)->except(['key', 'assessment_id', 'reference_only'])->all());
            // Serialize allocation even when two participants are marked simultaneously.
            $assessment = Assessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            $attempt = AssessmentAttempt::where('source_key', $source['key'])->first();
            if (! $attempt) {
                $attempt = $assessment->attempts()->create([
                    'user_id' => $enrolment->user_id, 'source_key' => $source['key'],
                    'attempt_number' => $assessment->attempts()->where('user_id', $enrolment->user_id)->max('attempt_number') + 1,
                    'status' => $definition['delivery'] === 'offline' ? 'awaiting_assessment' : 'awaiting_marking',
                    'score' => $source['score'], 'feedback' => $source['feedback'],
                    'answers' => is_array($source['answers']) ? $source['answers'] : null,
                    'assessment_snapshot' => collect($definition)->except(['assessment_id'])->all(),
                ]);
            }
            $beforeSummary = (array) $enrolment->training_result;
            $previousRevision = $attempt->grade_revision;
            $auditContext = ['source_reference' => $reference, 'previous_total' => $beforeSummary['total_score'] ?? null,
                'actor_model' => get_class($actor), 'reason_source' => $systemReason ? 'system' : 'staff'];
            $impersonation = session('impersonation');
            if ($actor instanceof \App\Models\Admin && is_array($impersonation) && ($impersonation['type'] ?? null) === 'staff'
                && (int) ($impersonation['target_id'] ?? 0) === (int) $actor->id && (int) ($impersonation['original_admin_id'] ?? 0) !== (int) $actor->id) {
                $operator = \App\Models\Admin::find($impersonation['original_admin_id'] ?? 0);
                if ($operator) {
                    $auditContext['performed_by'] = ['id' => $operator->id, 'name' => $operator->name, 'model' => get_class($operator)];
                }
            }
            $attempt = app(AssessmentService::class)->grade($attempt->id, [
                'score' => $data['score'] ?? null, 'feedback' => $data['feedback'] ?? null,
                'facilitator_feedback' => $data['facilitator_feedback'] ?? null,
                'reason' => $data['reason'] ?? null,
                'actor_id' => $actor->id, 'actor_name' => $actor->name,
                'actor_role' => implode(', ', is_array($actor->roles) ? $actor->roles : explode(',', $actor->roles)),
            ], $current['revision'], array_merge($auditContext, [
                'previous_facilitator_feedback' => $data['previous_facilitator_feedback'] ?? $current['facilitator_feedback'],
            ]));
            if ($attempt->grade_revision === $previousRevision) {
                return $attempt;
            }
            if (app(AssessmentResitService::class)->ready()) {
                app(AssessmentResitService::class)->consume($attempt);
                if ($attempt->assessment_snapshot['delivery'] === 'offline') {
                    $attempt->update(['active_key' => null]);
                }
            }
            if ($source['row']) {
                $field = $definition['category'] === 'class_test' ? 'class_test_score' : 'certification_test_score';
                $attributes = [$field => $attempt->score, 'grader' => $actor->name];
                if ($definition['phase'] === 'post') {
                    $attributes['grader_comment'] = $attempt->feedback;
                    $attributes['facilitator_comment'] = $data['facilitator_feedback'] ?? null;
                }
                $source['row']->update($attributes);
            }
            if ($definition['phase'] === 'pre' && app(AssessmentOutcomeService::class)->ready()) {
                app(AssessmentOutcomeService::class)->refresh($attempt->assessment, $enrolment->user_id, true);
            }
            if ($definition['phase'] === 'post') {
                $this->project($enrolment, $definition, $attempt, $actor);
            }
            $change = $attempt->scoreChanges()->where('revision', $attempt->grade_revision)->first();
            if ($change) {
                // Attach total changes as part of the same transaction, before the event becomes visible.
                $passmark = $enrolment->program->scoresettings?->passmark;
                $newTotal = $enrolment->fresh()->training_result->total_score ?? null;
                DB::table('assessment_score_changes')->where('id', $change->id)->update(['context' => json_encode(array_merge($change->context ?? [], [
                    'program_id' => $enrolment->program_id, 'participant_id' => $enrolment->user_id,
                    'source_reference' => $reference, 'previous_total' => $beforeSummary['total_score'] ?? null,
                    'new_total' => $newTotal, 'passmark' => $passmark,
                    'previous_meets_passmark' => isset($beforeSummary['total_score'], $passmark) ? $beforeSummary['total_score'] >= $passmark : null,
                    'new_meets_passmark' => isset($newTotal, $passmark) ? $newTotal >= $passmark : null,
                ]))]);
            }

            return $attempt;
        });
    }

    public function project(Transaction $enrolment, array $definition, AssessmentAttempt $attempt, $actor): void
    {
        if (app(AssessmentOutcomeService::class)->ready()) {
            app(AssessmentOutcomeService::class)->refresh($attempt->assessment, $enrolment->user_id, $attempt->status === 'marked');
            app(AssessmentOutcomeService::class)->project($enrolment, $definition);

            return;
        }
        $summary = (array) $enrolment->training_result;
        $rows = Result::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->get();
        foreach (['email_test_score' => 'email_test_score', 'roleplay_test_score' => 'role_play_score', 'crm_test_score' => 'crm_test_score', 'certification_test_score' => 'certification_test_score'] as $field => $legacyField) {
            $summary[$field] ??= $rows->sum($legacyField);
        }
        $summary['class_test_score'] ??= 0;
        if ($definition['delivery'] === 'offline') {
            $summary[LegacyAssessmentCatalog::OFFLINE[$definition['category']]['field']] = (float) $attempt->score;
            if ($definition['category'] === 'role_play') {
                $summary['certification_facilitator'] = $actor->name;
            }
        } elseif ($definition['category'] === 'certification') {
            $summary['certification_test_score'] = $rows->sum('certification_test_score');
            $summary['certification_grader'] = $attempt->status === 'marked' ? $actor->name : null;
            $summary['certification_grader_comment'] = $attempt->status === 'marked' ? $attempt->feedback : null;
        } else {
            $modules = Module::where('program_id', $enrolment->program_id)->where('type', 0)->where('computation_status', 1)->withCount('questions')->get();
            $gradedAttempts = AssessmentAttempt::where('user_id', $enrolment->user_id)->whereNotNull('source_key')->get()->keyBy('source_key');
            $obtainable = $modules->sum(function ($module) use ($rows, $gradedAttempts) {
                $row = $rows->firstWhere('module_id', $module->id);
                $record = $row ? $gradedAttempts->get(app(LegacyAssessmentCatalog::class)->submissionKey('results:'.$row->id, $row->toArray())) : null;

                return $record?->assessment_snapshot['max_score'] ?? $module->questions_count;
            });
            $raw = $rows->whereIn('module_id', $modules->pluck('id'))->sum('class_test_score');
            $weight = $enrolment->program->scoresettings?->class_test ?? 0;
            $summary['class_test_score'] = $obtainable > 0 ? round($raw * $weight / $obtainable, 0) : 0;
        }
        $summary['total_score'] = array_sum(array_map(fn ($field) => (float) ($summary[$field] ?? 0), [
            'class_test_score', 'certification_test_score', 'email_test_score', 'roleplay_test_score', 'crm_test_score',
        ]));
        $summary['last_updated_at'] = now()->toDateTimeString();
        $enrolment->update(['training_result' => $summary]);
    }
}
