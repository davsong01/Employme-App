<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentResitGrant;
use App\Models\AssessmentScoreChange;
use App\Models\Mocks;
use App\Models\Module;
use App\Models\Program;
use App\Models\Result;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ParticipantAssessmentService
{
    public function ready(): bool
    {
        return Schema::hasColumn('assessment_attempts', 'active_key') && Schema::hasTable('assessment_notifications');
    }

    public function access(int $programId, int $moduleId, $actor, string $phase): array
    {
        abort_unless($actor && checkRoleHas(['Student'], $actor) && in_array($phase, ['pre', 'post'], true), 403);
        $program = Program::findOrFail($programId);
        $module = Module::whereKey($moduleId)->where('program_id', $programId)->firstOrFail();
        $enrolment = Transaction::where('program_id', $programId)->where('user_id', $actor->id)->firstOrFail();
        abort_if($program->program_lock, 403, 'This training is locked.');
        if ($error = programPaymentRestrictionError($program, $phase === 'pre' ? 'pre_class_tests' : 'post_class_tests', $actor->id)) {
            abort(403, $error);
        }

        return [$program, $module, $enrolment];
    }

    private function eligibility(Program $program, Module $module, Transaction $enrolment, string $phase, bool $repeat): array
    {
        $mapped = Assessment::where('legacy_key', $program->id.':'.$phase.'-module-'.$module->id)->first();
        $explicit = $mapped ? app(AssessmentResitService::class)->available($mapped->id, $enrolment->user_id) : null;
        $prefix = $module->type === 'Class Test' ? 'class_test' : 'certification_test';
        $summary = (array) $enrolment->training_result;
        $grant = $explicit || (int) ($summary[$prefix.'_resit_status'] ?? 0) === 1;
        $expiry = $explicit?->expires_at ?? ($grant && ! empty($summary[$prefix.'_resit_expiry']) ? Carbon::parse($summary[$prefix.'_resit_expiry']) : null);
        if ($phase === 'pre') {
            abort_unless($program->hasmock, 403, 'Pre-tests are not available for this training.');
            $existing = Mocks::where('program_id', $program->id)->where('module_id', $module->id)->where('user_id', $enrolment->user_id)->first();
            abort_if($existing && ! $explicit, 409, 'This pre-test has already been submitted.');

            return ['resit' => (bool) $explicit, 'grant_expiry' => $explicit?->expires_at, 'self_repeat' => false, 'grant' => $explicit];
        }
        abort_unless((int) $module->computation_status === 1, 403, 'This module is not available for assessment.');
        abort_if($grant && $expiry?->isPast(), 403, 'The resit window has expired.');
        abort_unless((int) $module->status === 1 || $grant, 403, 'This test is not currently open.');
        if ($program->hasmock) {
            $required = Module::where('program_id', $program->id)->where('type', 0)->pluck('id');
            $completed = Mocks::where('program_id', $program->id)->where('user_id', $enrolment->user_id)->whereIn('module_id', $required)->distinct()->pluck('module_id');
            abort_if($required->diff($completed)->isNotEmpty(), 403, 'Complete all required pre-tests before starting post-tests.');
        }
        $existing = Result::where('program_id', $program->id)->where('module_id', $module->id)->where('user_id', $enrolment->user_id)->first();
        $selfRepeat = $repeat && $existing && $module->type === 'Class Test' && (int) $module->allow_test_retake === 1
            && ($summary['total_score'] ?? 0) < ($program->scoresettings?->passmark ?? 0);
        abort_if($repeat && ! $selfRepeat, 403, 'A repeat is not available for this module.');
        abort_if($existing && ! $selfRepeat && ! $explicit && ! ($grant && (int) $existing->redo_test === 1), 409, 'This test has already been submitted.');

        return ['resit' => $grant, 'grant_expiry' => $expiry, 'self_repeat' => (bool) $selfRepeat, 'grant' => $explicit];
    }

    public function grantsFor(int $programId, int $userId): \Illuminate\Support\Collection
    {
        if (! app(AssessmentResitService::class)->ready()) {
            return collect();
        }

        return AssessmentResitGrant::with('assessment')->whereHas('assessment', fn ($query) => $query->where('program_id', $programId)->where('delivery', 'online'))
            ->where('user_id', $userId)->whereNull('consumed_at')->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get()
            ->keyBy(fn ($grant) => $grant->assessment->phase.':'.$grant->assessment->module_id);
    }

    public function activeFor(int $programId, int $userId): \Illuminate\Support\Collection
    {
        if (! $this->ready()) {
            return collect();
        }

        return AssessmentAttempt::query()->join('assessments', 'assessments.id', '=', 'assessment_attempts.assessment_id')
            ->where('assessments.program_id', $programId)->where('assessment_attempts.user_id', $userId)
            ->whereNotNull('assessment_attempts.active_key')->select('assessment_attempts.*')->get()
            ->keyBy(fn ($attempt) => $attempt->assessment_snapshot['phase'].':'.$attempt->assessment_snapshot['module_id']);
    }

    public function preview(int $programId, int $moduleId, $actor, string $phase, bool $repeat = false): array
    {
        abort_unless($this->ready(), 503, 'Assessment updates must be installed before tests can start.');
        [$program, $module, $enrolment] = $this->access($programId, $moduleId, $actor, $phase);
        app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $phase, true);
        $active = AssessmentAttempt::where('active_key', $phase.':'.$module->id.':'.$actor->id)->first();
        if (! $active) {
            $this->eligibility($program, $module, $enrolment, $phase, $repeat);
        }

        return compact('program', 'module', 'enrolment', 'active', 'phase', 'repeat');
    }

    public function start(int $programId, int $moduleId, $actor, string $phase, bool $repeat = false): AssessmentAttempt
    {
        abort_unless($this->ready(), 503, 'Assessment updates must be installed before tests can start.');
        [$program, $module, $enrolment] = $this->access($programId, $moduleId, $actor, $phase);

        return DB::transaction(function () use ($program, $module, $enrolment, $actor, $phase, $repeat) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $phase, true);
            $key = $phase.':'.$module->id.':'.$actor->id;
            $active = AssessmentAttempt::where('active_key', $key)->first();
            if ($active) {
                return $active;
            }
            $eligibility = $this->eligibility($program, $module, $enrolment, $phase, $repeat);
            $questions = $module->questions()->orderBy('id')->get();
            abort_if($questions->isEmpty(), 409, 'No questions are available for this assessment.');
            if ($module->type === 'Class Test') {
                abort_if($questions->contains(fn ($question) => ! in_array($question->correct, ['A', 'B', 'C', 'D'], true)), 409, 'This assessment needs a valid answer key before it can start.');
            }
            $definition = [
                'program_id' => $program->id, 'module_id' => $module->id, 'title' => $module->title,
                'category' => $module->type === 'Class Test' ? 'class_test' : 'certification',
                'phase' => $phase, 'delivery' => 'online', 'published' => false,
                'max_score' => $module->type === 'Class Test' ? $questions->count() : ($program->scoresettings?->certification ?? 0),
            ];
            $assessment = Assessment::firstOrCreate(['legacy_key' => $program->id.':'.$phase.'-module-'.$module->id], $definition);
            $assessment = Assessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            $minutes = max(0, (int) $module->time);
            $deadline = $minutes > 0 ? now()->addMinutes($minutes) : null;
            if ($eligibility['grant_expiry'] && (! $deadline || $deadline->gt($eligibility['grant_expiry']))) {
                $deadline = $eligibility['grant_expiry'];
            }
            if ($eligibility['self_repeat'] && ! app(AssessmentResitService::class)->ready()) {
                $row = Result::where('program_id', $program->id)->where('module_id', $module->id)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
                // Preserve the original before marking the row as being rewritten.
                app(\App\Http\Controllers\Admin\ResultController::class)->createResultThread($row);
                $row->update(['redo_test' => 1]);
            }
            $grant = $eligibility['grant'];
            if ($eligibility['self_repeat'] && app(AssessmentResitService::class)->ready()) {
                $mappedDefinition = array_merge($definition, ['key' => $phase.'-module-'.$module->id, 'assessment_id' => $assessment->id]);
                app(AssessmentResitService::class)->captureBaseline($enrolment, $mappedDefinition);
                app(AssessmentOutcomeService::class)->refresh($assessment, $actor->id);
                $grant = AssessmentResitGrant::create([
                    'assessment_id' => $assessment->id, 'user_id' => $actor->id,
                    'authorized_by' => $actor->id, 'authorizer_name' => $actor->name, 'authorizer_role' => 'Student', 'authorizer_model' => get_class($actor),
                    'reason' => 'Participant used the module policy allowing a repeat before certification.', 'expires_at' => $deadline,
                ]);
            }
            $snapshot = array_merge($definition, [
                'program_name' => $program->p_name, 'participant_name' => $actor->name,
                'recipient' => $actor->email, 'resit' => $eligibility['resit'], 'self_repeat' => $eligibility['self_repeat'],
                'questions' => $questions->map(fn ($question) => $question->only(['id', 'title', 'optionA', 'optionB', 'optionC', 'optionD', 'correct']))->all(),
            ]);
            $attempt = $assessment->attempts()->create([
                'user_id' => $actor->id, 'active_key' => $key,
                'attempt_number' => $assessment->attempts()->where('user_id', $actor->id)->max('attempt_number') + 1,
                'status' => 'in_progress', 'started_at' => now(), 'deadline_at' => $deadline,
                'assessment_snapshot' => $snapshot, 'answers' => [],
            ]);
            if ($grant) {
                $attempt->update(['resit_grant_id' => $grant->id]);
                $grant->update(['attempt_id' => $attempt->id]);
            }
            app(AssessmentNotificationService::class)->record($attempt, 'started');

            return $attempt;
        });
    }

    public function owned(int $attemptId, $actor): AssessmentAttempt
    {
        abort_unless($actor && checkRoleHas(['Student'], $actor), 403);
        $attempt = AssessmentAttempt::whereKey($attemptId)->where('user_id', $actor->id)->firstOrFail();
        abort_unless($attempt->started_at && isset($attempt->assessment_snapshot['questions']), 404);
        abort_if($attempt->status === 'voided', 403, 'This resit was revoked. Its saved answers remain in history.');
        $snapshot = $attempt->assessment_snapshot;
        $this->access($snapshot['program_id'], $snapshot['module_id'], $actor, $snapshot['phase']);

        return $attempt;
    }

    private function validatedAnswers(AssessmentAttempt $attempt, array $answers): array
    {
        $questions = collect($attempt->assessment_snapshot['questions'])->keyBy('id');
        $clean = [];
        foreach ($answers as $id => $answer) {
            if (! $questions->has($id) || ! is_string($answer)) {
                throw ValidationException::withMessages(['answers' => 'An answer does not belong to this assessment.']);
            }
            if ($attempt->assessment_snapshot['category'] === 'class_test') {
                if (! in_array($answer, ['', 'A', 'B', 'C', 'D'], true)) {
                    throw ValidationException::withMessages(['answers' => 'Choose a valid answer option.']);
                }
            } elseif (mb_strlen($answer) > 15000 || preg_match_all('/\S+/u', strip_tags($answer)) > 500) {
                throw ValidationException::withMessages(['answers' => 'Written answers must be no more than 500 words and 15,000 characters each.']);
            }
            $clean[$id] = $answer;
        }

        return $clean;
    }

    public function saveAnswers(AssessmentAttempt $owned, array $answers, int $revision, bool $submit = false): AssessmentAttempt
    {
        return DB::transaction(function () use ($owned, $answers, $revision, $submit) {
            $enrolment = Transaction::where('program_id', $owned->assessment_snapshot['program_id'])->where('user_id', $owned->user_id)->lockForUpdate()->firstOrFail();
            app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $owned->assessment_snapshot['phase'], true);
            $attempt = AssessmentAttempt::whereKey($owned->id)->lockForUpdate()->firstOrFail();
            if ($attempt->submitted_at) {
                return $attempt;
            }
            abort_unless($attempt->status === 'in_progress', 409, 'This attempt cannot be changed.');
            if ($attempt->deadline_at && now()->gte($attempt->deadline_at)) {
                return $this->finalize($attempt, $enrolment, 'deadline');
            }
            if ($attempt->answer_revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Another tab changed the saved answers. Reload this test before continuing.']);
            }
            $clean = $this->validatedAnswers($attempt, $answers);
            $attempt->update(['answers' => $clean, 'last_saved_at' => now(), 'answer_revision' => $revision + 1]);

            return $submit ? $this->finalize($attempt, $enrolment, 'participant') : $attempt;
        });
    }

    public function expire(int $attemptId): void
    {
        DB::transaction(function () use ($attemptId) {
            $attempt = AssessmentAttempt::whereKey($attemptId)->lockForUpdate()->firstOrFail();
            if ($attempt->status !== 'in_progress' || ! $attempt->deadline_at || now()->lt($attempt->deadline_at)) {
                return;
            }
            $snapshot = $attempt->assessment_snapshot;
            $enrolment = Transaction::where('program_id', $snapshot['program_id'])
                ->where('user_id', $attempt->user_id)->lockForUpdate()->firstOrFail();
            app(AssessmentDataGuard::class)->assertUnambiguous($enrolment, $snapshot['phase'], true);

            // Expiry finalizes the latest server-saved answers without replacing
            // them with an empty payload from the timer or scheduler.
            $this->finalize($attempt, $enrolment, 'deadline');
        });
    }

    private function finalize(AssessmentAttempt $attempt, Transaction $enrolment, string $method): AssessmentAttempt
    {
        $snapshot = $attempt->assessment_snapshot;
        $model = $snapshot['phase'] === 'pre' ? Mocks::class : Result::class;
        $query = $model::where('program_id', $snapshot['program_id'])->where('module_id', $snapshot['module_id'])->where('user_id', $attempt->user_id);
        $row = $query->lockForUpdate()->first();
        if ($row) {
            abort_unless($attempt->resit_grant_id || ($snapshot['phase'] === 'post' && (int) $row->redo_test === 1 && ($snapshot['resit'] || $snapshot['self_repeat'])), 409, 'A submission already exists. Contact an administrator.');
        }
        $category = $snapshot['category'];
        $attributes = ['program_id' => $snapshot['program_id'], 'module_id' => $snapshot['module_id'], 'user_id' => $attempt->user_id];
        if ($snapshot['phase'] === 'post') {
            $attributes['redo_test'] = ($snapshot['resit'] || $snapshot['self_repeat']) ? 2 : 0;
        }
        if ($category === 'class_test') {
            $score = collect($snapshot['questions'])->filter(fn ($question) => ($attempt->answers[$question['id']] ?? null) === $question['correct'])->count();
            $attributes += ['class_test_details' => json_encode($attempt->answers ?: (object) []), 'class_test_score' => $score];
        } else {
            $attributes += ['certification_test_details' => json_encode($attempt->answers ?: (object) []),
                'certification_test_score' => 0, 'grader' => null, 'marked_by' => null];
            if ($snapshot['phase'] === 'post') {
                $attributes += ['grader_comment' => null, 'facilitator_comment' => null];
            }
        }
        if ($snapshot['phase'] === 'post') {
            $attributes['duplicate_key'] = $snapshot['module_id'].'-'.$attempt->user_id.'-'.$snapshot['program_id'];
        }
        if ($row) {
            $row->update($attributes);
        } else {
            $row = $model::create($attributes);
        }
        $source = ($snapshot['phase'] === 'pre' ? 'mocks:' : 'results:').$row->id;
        $attempt->update(['submitted_at' => now(), 'submission_method' => $method, 'active_key' => null,
            'source_key' => app(AssessmentResitService::class)->ready() ? 'submission:'.$attempt->id : app(LegacyAssessmentCatalog::class)->submissionKey($source, $row->toArray()),
            'status' => $category === 'class_test' ? 'marked' : 'awaiting_marking',
            'score' => $category === 'class_test' ? $score : null,
            'grade_revision' => $category === 'class_test' ? 1 : 0,
        ]);
        if (app(AssessmentResitService::class)->ready()) {
            $attempt->update(['legacy_result_table' => $row->getTable(), 'legacy_result_id' => $row->id]);
            app(AssessmentResitService::class)->consume($attempt);
        }
        $beforeTotal = $enrolment->training_result->total_score ?? null;
        if ($snapshot['phase'] === 'post') {
            app(AssessmentMarkingService::class)->project($enrolment, $snapshot, $attempt, (object) ['name' => 'Automatic marking']);
            if ($snapshot['resit'] && ! $attempt->resit_grant_id) {
                $summary = (array) $enrolment->fresh()->training_result;
                $prefix = $category === 'class_test' ? 'class_test' : 'certification_test';
                $complete = $category !== 'class_test' || Module::where('program_id', $enrolment->program_id)->where('type', 0)->where('computation_status', 1)
                    ->whereNotIn('id', Result::where('program_id', $enrolment->program_id)->where('user_id', $attempt->user_id)->whereNotNull('class_test_details')->pluck('module_id'))->doesntExist();
                if ($complete) {
                    $summary[$prefix.'_resit_status'] = 2;
                    $summary[$prefix.'_resit_expiry'] = null;
                    $enrolment->update(['training_result' => $summary]);
                }
            }
        }
        if ($snapshot['phase'] === 'pre' && app(AssessmentOutcomeService::class)->ready()) {
            app(AssessmentOutcomeService::class)->refresh($attempt->assessment, $attempt->user_id, $attempt->status === 'marked');
        }
        if ($category === 'class_test') {
            AssessmentScoreChange::create([
                'assessment_attempt_id' => $attempt->id, 'revision' => 1, 'previous_score' => null, 'new_score' => $score,
                'actor_id' => 0, 'actor_name' => 'Automatic marking', 'actor_role' => 'System',
                'reason' => 'Scored against the answer key saved when the assessment started.', 'changed_at' => now(),
                'context' => ['actor_model' => 'system', 'previous_total' => $beforeTotal,
                    'new_total' => $enrolment->fresh()->training_result->total_score ?? null],
            ]);
        }
        app(AssessmentNotificationService::class)->record($attempt, 'submitted');

        return $attempt;
    }
}
