<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentScoreChange;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Internal persistence API. Entry points must authorize the acting user before calling. */
class AssessmentService
{
    public function define(array $data): Assessment
    {
        $data = Validator::make($data, [
            'program_id' => 'required|integer|exists:programs,id',
            'module_id' => 'nullable|integer|exists:modules,id',
            'title' => 'required|string|max:255',
            'category' => 'required|in:class_test,certification,email,role_play,crm',
            'phase' => 'required|in:pre,post,practice',
            'delivery' => 'required|in:online,offline',
            'max_score' => 'required|numeric|min:0.01|max:99999999.99',
            'published' => 'sometimes|boolean',
        ])->validate();
        if (! empty($data['module_id']) && ! Module::whereKey($data['module_id'])->where('program_id', $data['program_id'])->exists()) {
            throw ValidationException::withMessages(['module_id' => 'The module must belong to this program.']);
        }

        return Assessment::create($data);
    }

    /** Resuming never changes the start time. A repeat requires a separate authorized action. */
    public function open(int $assessmentId, int $userId, bool $authorizeRepeat = false): AssessmentAttempt
    {
        return DB::transaction(function () use ($assessmentId, $userId, $authorizeRepeat) {
            $assessment = Assessment::whereKey($assessmentId)->lockForUpdate()->firstOrFail();
            if (! $assessment->published || ! DB::table('program_user')->where('program_id', $assessment->program_id)->where('user_id', $userId)->exists()) {
                throw ValidationException::withMessages(['assessment' => 'Assessment is unavailable for this participant.']);
            }
            $last = $assessment->attempts()->where('user_id', $userId)->orderByDesc('attempt_number')->first();
            if ($last && in_array($last->status, ['in_progress', 'awaiting_assessment'], true)) {
                return $last;
            }
            if ($last && ! $authorizeRepeat) {
                throw ValidationException::withMessages(['attempt' => 'A repeat requires authorization.']);
            }

            return $assessment->attempts()->create([
                'user_id' => $userId, 'attempt_number' => ($last?->attempt_number ?? 0) + 1,
                'status' => $assessment->delivery === 'online' ? 'in_progress' : 'awaiting_assessment',
                'started_at' => $assessment->delivery === 'online' ? now() : null,
                'assessment_snapshot' => $assessment->only(['title', 'category', 'phase', 'delivery', 'max_score', 'program_id', 'module_id']),
            ]);
        });
    }

    public function submit(int $attemptId, int $userId, array $answers): AssessmentAttempt
    {
        return DB::transaction(function () use ($attemptId, $userId, $answers) {
            $attempt = AssessmentAttempt::whereKey($attemptId)->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            if ($attempt->submitted_at) {
                return $attempt;
            }
            if ($attempt->status !== 'in_progress') {
                throw ValidationException::withMessages(['attempt' => 'This attempt cannot be submitted online.']);
            }
            $attempt->update(['answers' => $answers, 'submitted_at' => now(), 'status' => 'awaiting_marking']);

            return $attempt;
        });
    }

    /** expectedRevision prevents one marker silently overwriting another marker's work. */
    public function grade(int $attemptId, array $data, int $expectedRevision, array $auditContext = []): AssessmentAttempt
    {
        return DB::transaction(function () use ($attemptId, $data, $expectedRevision, $auditContext) {
            $attempt = AssessmentAttempt::whereKey($attemptId)->lockForUpdate()->firstOrFail();
            $data = Validator::make($data, [
                'score' => ['required', 'numeric', 'min:0', 'max:'.$attempt->assessment_snapshot['max_score'], 'decimal:0,2'],
                'feedback' => 'nullable|string', 'facilitator_feedback' => 'nullable|string|max:20000', 'reason' => 'required|string|max:2000',
                'actor_id' => 'required|integer|min:1', 'actor_name' => 'required|string|max:255',
                'actor_role' => 'required|string|max:255',
                'completed_on' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            ])->validate();
            if ($expectedRevision !== $attempt->grade_revision) {
                throw ValidationException::withMessages(['revision' => 'This score has changed. Reload before grading.']);
            }
            if (! in_array($attempt->status, ['awaiting_assessment', 'awaiting_marking', 'marked'], true)) {
                throw ValidationException::withMessages(['attempt' => 'The attempt is not ready for marking.']);
            }
            $score = number_format((float) $data['score'], 2, '.', '');
            $feedback = $data['feedback'] ?? null;
            $lastChange = $attempt->scoreChanges()->reorder('revision', 'desc')->first();
            $previousFacilitatorFeedback = $auditContext['previous_facilitator_feedback']
                ?? ($lastChange?->context['new_facilitator_feedback'] ?? null);
            $facilitatorFeedback = array_key_exists('facilitator_feedback', $data)
                ? $data['facilitator_feedback'] : $previousFacilitatorFeedback;
            $completedOn = $attempt->assessment_snapshot['delivery'] === 'offline'
                ? ($data['completed_on'] ?? $attempt->completed_on?->format('Y-m-d')) : $attempt->completed_on?->format('Y-m-d');
            if ($attempt->grade_revision > 0 && $attempt->score === $score && $attempt->feedback === $feedback
                && $previousFacilitatorFeedback === $facilitatorFeedback && $attempt->completed_on?->format('Y-m-d') === $completedOn) {
                return $attempt;
            }
            $change = [
                'assessment_attempt_id' => $attempt->id, 'revision' => $attempt->grade_revision + 1,
                'previous_score' => $attempt->score, 'new_score' => $score,
                'previous_feedback' => $attempt->feedback, 'new_feedback' => $feedback,
                'actor_id' => $data['actor_id'], 'actor_name' => $data['actor_name'],
                'actor_role' => $data['actor_role'], 'reason' => $data['reason'], 'changed_at' => now(),
            ];
            if ($auditContext || array_key_exists('facilitator_feedback', $data)) {
                $change['context'] = array_merge($auditContext, [
                    'previous_facilitator_feedback' => $previousFacilitatorFeedback,
                    'new_facilitator_feedback' => $facilitatorFeedback,
                    'previous_completed_on' => $attempt->completed_on?->format('Y-m-d'), 'new_completed_on' => $completedOn,
                ]);
            }
            AssessmentScoreChange::create($change);
            $attempt->update(['score' => $score, 'feedback' => $feedback, 'status' => 'marked',
                'grade_revision' => $attempt->grade_revision + 1,
                'completed_on' => $completedOn]);

            return $attempt;
        });
    }
}
