<?php

namespace App\Services\Assessments;

use App\Models\AssessmentAttempt;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/** A read-only overview of the assessments this viewer is permitted to see. */
class AssessmentHistoryOverview
{
    public function build(Transaction $enrolment, Collection $definitions, LegacyAssessmentCatalog $catalog): array
    {
        $book = app(AssessmentGradebookService::class);
        $book->prime([$enrolment]);
        $postScores = $book->state($enrolment)['entries']->keyBy('key');
        $attempts = AssessmentAttempt::whereIn('assessment_id', $definitions->pluck('assessment_id')->filter())
            ->where('user_id', $enrolment->user_id)->where('status', '<>', 'voided')
            ->orderByDesc('attempt_number')->get();
        $latest = $attempts->groupBy('assessment_id')->map->first();
        $groups = [
            'post' => ['label' => 'Post-tests', 'description' => 'Class tests and certification submissions.', 'entries' => collect()],
            'offline' => ['label' => 'Offline exercises', 'description' => 'Email, role-play and CRM scores recorded by staff.', 'entries' => collect()],
            'pre' => ['label' => 'Pre-tests', 'description' => 'Assessments taken before the training.', 'entries' => collect()],
        ];
        $recordsTotal = 0;
        $changesTotal = collect();
        foreach ($definitions as $definition) {
            $records = $catalog->records($enrolment, $definition);
            $changes = $records->flatMap(fn ($record) => $record['history'])->unique('id');
            $lastChange = $changes->sortByDesc(fn ($change) => [$change->changed_at->getTimestamp(), $change->id])->first();
            $attempt = $latest->get($definition['assessment_id'] ?? null);
            $current = $postScores->get($definition['key']);
            $score = $current ? $current['score'] : $attempt?->score;
            $counted = ! empty($current['selected_attempt_id']) ? $attempts->firstWhere('id', $current['selected_attempt_id']) : $attempt;
            $status = $current['status'] ?? $attempt?->status ?? 'not_started';
            // Older records do not prove that a default zero was explicitly graded.
            if (! $current && ! $attempt && $records->isNotEmpty()) {
                $source = $records->first(fn ($record) => ! str_starts_with($record['reference'], 'result_threads:')) ?? $records->first();
                $known = $definition['category'] === 'class_test' ? count($source['answers']) > 0 : (float) $source['score'] > 0;
                $score = $known ? $source['score'] : null;
                $status = $known ? 'marked' : 'legacy_review';
            }
            if (! $definition['max_score'] && $score === null && $changes->isEmpty()) {
                $status = 'not_configured';
            }
            $group = $definition['phase'] === 'pre' ? 'pre' : ($definition['delivery'] === 'offline' ? 'offline' : 'post');
            $groups[$group]['entries']->push(array_merge($definition, [
                'score' => $score, 'max_score' => $counted?->assessment_snapshot['max_score'] ?? $definition['max_score'], 'state' => $status, 'record_count' => $records->count(),
                'change_count' => $changes->count(), 'last_change' => $lastChange,
                'score_policy' => $current['policy'] ?? null,
            ]));
            $recordsTotal += $records->count();
            $changesTotal = $changesTotal->merge($changes);
        }

        return ['groups' => collect($groups)->filter(fn ($group) => $group['entries']->isNotEmpty()),
            'assessment_count' => $definitions->count(), 'record_count' => $recordsTotal,
            'change_count' => $changesTotal->unique('id')->count()];
    }
}
