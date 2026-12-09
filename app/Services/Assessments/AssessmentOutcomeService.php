<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentOutcome;
use App\Models\AssessmentOutcomeChange;
use App\Models\Module;
use App\Models\Result;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssessmentOutcomeService
{
    public function ready(): bool
    {
        return Schema::hasTable('assessment_outcomes');
    }

    public function refresh(Assessment $assessment, int $userId, bool $audit = false): AssessmentOutcome
    {
        $outcome = AssessmentOutcome::firstOrCreate(['assessment_id' => $assessment->id, 'user_id' => $userId]);
        $candidates = $assessment->attempts()->where('user_id', $userId)->where('status', 'marked')->whereNotNull('score')->get();
        $selected = $outcome->policy === 'approved' ? $candidates->firstWhere('id', $outcome->selected_attempt_id)
            : ($outcome->policy === 'highest'
                ? $candidates->sortByDesc(fn ($attempt) => [(float) $attempt->score / max(0.01, (float) ($attempt->assessment_snapshot['max_score'] ?? 0)), $attempt->attempt_number, $attempt->id])->first()
                : $candidates->sortByDesc(fn ($attempt) => [$attempt->attempt_number, $attempt->id])->first());
        $previous = $outcome->selected_attempt_id;
        $outcome->update(['selected_attempt_id' => $selected?->id]);
        if ($audit) {
            $outcome->increment('revision');
            AssessmentOutcomeChange::create([
                'assessment_outcome_id' => $outcome->id, 'revision' => $outcome->revision,
                'previous_policy' => $outcome->policy, 'new_policy' => $outcome->policy,
                'previous_attempt_id' => $previous, 'new_attempt_id' => $selected?->id,
                'actor_id' => 0, 'actor_name' => 'Score selection', 'actor_role' => 'System', 'actor_model' => 'system',
                'reason' => 'Re-evaluated the selected score after marking.', 'changed_at' => now(),
            ]);
        }

        return $outcome;
    }

    public function configure(Transaction $enrolment, array $definition, array $data, $actor): AssessmentOutcome
    {
        abort_unless($this->ready() && app(AssessmentMarkingService::class)->canSelectOutcome($actor, $definition), 403);
        $data = Validator::make($data, ['policy' => 'required|in:latest,highest,approved', 'attempt_id' => 'nullable|integer', 'revision' => 'required|integer|min:0', 'reason' => 'required|string|max:2000'])->validate();

        return DB::transaction(function () use ($enrolment, $definition, $data, $actor) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            $assessment = app(AssessmentResitService::class)->assessment($definition);
            app(AssessmentResitService::class)->captureBaseline($enrolment, $definition);
            $outcome = $this->refresh($assessment, $enrolment->user_id);
            if ($outcome->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'The score selection changed. Reload before saving.']);
            }
            $selected = null;
            if ($data['policy'] === 'approved' && ! empty($data['attempt_id'])) {
                $selected = $assessment->attempts()->where('user_id', $enrolment->user_id)->where('status', 'marked')->whereNotNull('score')->whereKey($data['attempt_id'])->firstOrFail();
            }
            $previous = $outcome->only(['policy', 'selected_attempt_id']);
            $beforeTotal = $enrolment->training_result->total_score ?? null;
            $outcome->update(['policy' => $data['policy'], 'selected_attempt_id' => $selected?->id]);
            $outcome = $this->refresh($assessment, $enrolment->user_id);
            if ($previous === $outcome->only(['policy', 'selected_attempt_id'])) {
                return $outcome;
            }
            $outcome->increment('revision');
            $this->project($enrolment, $definition);
            AssessmentOutcomeChange::create([
                'assessment_outcome_id' => $outcome->id, 'revision' => $outcome->revision,
                'previous_policy' => $previous['policy'], 'new_policy' => $outcome->policy,
                'previous_attempt_id' => $previous['selected_attempt_id'], 'new_attempt_id' => $outcome->selected_attempt_id,
                'actor_id' => $actor->id, 'actor_name' => $actor->name, 'actor_role' => implode(', ', (array) $actor->roles), 'actor_model' => get_class($actor),
                'reason' => $data['reason'], 'changed_at' => now(),
                'context' => ['previous_total' => $beforeTotal, 'new_total' => $enrolment->fresh()->training_result->total_score ?? null],
            ]);

            return $outcome;
        });
    }

    /** Updates only the affected component. Unmigrated scores remain authoritative elsewhere. */
    public function project(Transaction $enrolment, array $definition): void
    {
        if ($definition['phase'] !== 'post') {
            return;
        }
        $summary = (array) $enrolment->fresh()->training_result;
        $rows = Result::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->get();
        foreach (['email_test_score' => 'email_test_score', 'roleplay_test_score' => 'role_play_score', 'crm_test_score' => 'crm_test_score', 'certification_test_score' => 'certification_test_score'] as $field => $legacy) {
            $summary[$field] ??= $rows->sum($legacy);
        }
        $summary['class_test_score'] ??= 0;
        $assessments = Assessment::where('program_id', $enrolment->program_id)->where('phase', 'post')->where('category', $definition['category'])->get();
        $outcomes = AssessmentOutcome::with('selectedAttempt')->where('user_id', $enrolment->user_id)->whereIn('assessment_id', $assessments->pluck('id'))->get()->keyBy('assessment_id');
        if ($definition['delivery'] === 'offline') {
            $assessment = $assessments->firstWhere('legacy_key', $enrolment->program_id.':'.$definition['key']);
            $summary[LegacyAssessmentCatalog::OFFLINE[$definition['category']]['field']] = (float) ($outcomes->get($assessment?->id)?->selectedAttempt?->score ?? 0);
        } elseif ($definition['category'] === 'class_test') {
            $modules = Module::where('program_id', $enrolment->program_id)->where('type', 0)->where('computation_status', 1)->withCount('questions')->get();
            $raw = $max = 0;
            foreach ($modules as $module) {
                $assessment = $assessments->firstWhere('module_id', $module->id);
                $outcome = $outcomes->get($assessment?->id);
                $selected = $outcome?->selectedAttempt;
                if ($outcome) {
                    // Keep module weighting fixed while comparing different question-set versions.
                    $weight = (float) ($assessment?->max_score ?: $module->questions_count);
                    $snapshotMax = (float) ($selected?->assessment_snapshot['max_score'] ?? 0);
                    $raw += $selected && $snapshotMax > 0 ? (float) $selected->score / $snapshotMax * $weight : 0;
                    $max += $weight;
                } else {
                    $raw += $rows->where('module_id', $module->id)->sum('class_test_score');
                    $max += $module->questions_count;
                }
            }
            $summary['class_test_score'] = $max > 0 ? round($raw * ($enrolment->program->scoresettings?->class_test ?? 0) / $max, 0) : 0;
        } else {
            $total = $rows->sum('certification_test_score');
            foreach ($assessments as $assessment) {
                $outcome = $outcomes->get($assessment->id);
                if (! $outcome) {
                    continue;
                }
                $total -= $rows->where('module_id', $assessment->module_id)->sum('certification_test_score');
                $total += (float) ($outcome->selectedAttempt?->score ?? 0);
            }
            $summary['certification_test_score'] = $total;
        }
        if (in_array($definition['category'], ['certification', 'role_play'], true)) {
            $countedIds = $outcomes->pluck('selected_attempt_id')->filter();
            $change = $countedIds->isNotEmpty() ? \App\Models\AssessmentScoreChange::whereIn('assessment_attempt_id', $countedIds)->orderByDesc('changed_at')->orderByDesc('id')->first() : null;
            if ($change) {
                if ($definition['category'] === 'certification') {
                    $summary['certification_grader'] = $change->actor_name;
                    $summary['certification_grader_comment'] = $change->new_feedback;
                } else {
                    $summary['certification_facilitator'] = $change->actor_name;
                }
            }
        }
        $summary['total_score'] = array_sum(array_map(fn ($key) => (float) ($summary[$key] ?? 0), ['class_test_score', 'certification_test_score', 'email_test_score', 'roleplay_test_score', 'crm_test_score']));
        $summary['last_updated_at'] = now()->toDateTimeString();
        $enrolment->update(['training_result' => $summary]);
        $state = app(AssessmentGradebookService::class)->state($enrolment->fresh());
        $summary['assessment_complete'] = $state['complete'];
        $enrolment->update(['training_result' => $summary]);
    }
}
