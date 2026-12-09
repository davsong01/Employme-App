<?php

namespace App\Http\Controllers;

use App\Services\Assessments\AssessmentGradebookService;
use Illuminate\Http\Request;
use Rap2hpoutre\FastExcel\FastExcel;

class AssessmentGradebookController extends Controller
{
    public function index(Request $request, AssessmentGradebookService $book)
    {
        $actor = resolveAuthUser();
        $filters = $request->validate([
            'program_id' => 'nullable|integer', 'search' => 'nullable|string|max:255', 'name' => 'nullable|string|max:255',
            'queue' => 'nullable|in:all,awaiting_marking,incomplete,marked,resit_active,resit_expired',
        ]);
        if (empty($filters['program_id']) && $request->filled('p_id')) {
            $filters['program_id'] = $request->integer('p_id');
        }
        $programs = $book->programs($actor);
        $query = $book->query($actor, $filters);
        if ($request->filled('columns') || $request->boolean('export')) {
            $exportIds = $programs->filter(fn ($p) => in_array('result.export', $book->permissions($actor, $p->id), true))->pluck('id');
            abort_if($exportIds->isEmpty() || (! empty($filters['program_id']) && ! $exportIds->contains($filters['program_id'])), 403);
            $rows = function () use ($query, $exportIds, $book, $actor) {
                foreach ($query->whereIn('program_id', $exportIds)->lazy(100)->chunk(100) as $chunk) {
                    $book->prime($chunk->all());
                    foreach ($chunk as $record) {
                        $state = $book->state($record);
                        $permissions = $book->permissions($actor, $record->program_id);
                        foreach ($state['entries'] as $entry) {
                            if (! in_array(AssessmentGradebookService::VIEW[$entry['category']], $permissions, true)) {
                                continue;
                            }
                            yield ['Participant' => $record->user->name, 'Program' => $record->program->p_name, 'Assessment' => $entry['title'],
                                'Status' => $entry['status'], 'Counted score' => $entry['score'], 'Score rule' => $entry['policy'],
                                'Selected attempt' => $entry['selected_attempt_id'], 'Resit' => $entry['resit_state'],
                                'Program total' => in_array('view-total-score', $permissions, true) ? ($record->training_result->total_score ?? null) : null];
                        }
                    }
                }
            };

            return (new FastExcel($rows()))->download('Assessment gradebook.xlsx');
        }
        $users = $query->paginate(adminPaginationRecords())->withQueryString();
        $book->prime($users->getCollection());
        $issues = app(\App\Services\Assessments\AssessmentDataGuard::class)->batchIssues($users->getCollection());
        foreach ($users as $record) {
            $permissions = $book->permissions($actor, $record->program_id);
            $record->gradebook = $book->state($record);
            $record->visible_entries = $record->gradebook['entries']->filter(fn ($entry) => in_array(AssessmentGradebookService::VIEW[$entry['category']], $permissions, true));
            $record->legacy_data_issues = $issues[$record->program_id.':'.$record->user_id] ?? [];
            $record->can_view_total = in_array('view-total-score', $permissions, true);
            $settings = $record->program->scoresettings;
            $manualWeights = ['certification' => $settings?->certification, 'email' => $settings?->email, 'role_play' => $settings?->role_play, 'crm' => $settings?->crm_test];
            $record->can_mark = $record->visible_entries->contains(fn ($entry) => ($manualWeights[$entry['category']] ?? 0) > 0 && ((checkRoleHas(['Admin'], $actor) && (int) $actor->id === 1) || in_array(\App\Services\Assessments\AssessmentPermissions::EDIT[$entry['category']] ?? '', $permissions, true)));
            $record->can_manage_resits = in_array('results.destroy', $permissions, true);

            // Older score entry screens saved the grader names on the result row,
            // while the gradebook summary may predate those fields. Keep the
            // fallback scoped to this participant's enrolment and certification rows.
            $trainingResult = $record->training_result;
            $certificationRows = $record->results->where('program_id', $record->program_id)->filter(function ($result) {
                return $result->certification_test_details !== null
                    || (float) ($result->certification_test_score ?? 0) > 0
                    || filled($result->marked_by)
                    || filled($result->grader);
            });
            $latestCertificationRow = $certificationRows->sortByDesc('updated_at')->first();
            $markerRow = $certificationRows->filter(fn ($result) => filled($result->marked_by))->sortByDesc('updated_at')->first();
            $graderRow = $certificationRows->filter(fn ($result) => filled($result->grader))->sortByDesc('updated_at')->first();
            $record->certification_marked_by = data_get($trainingResult, 'certification_facilitator')
                ?: $markerRow?->marked_by;
            $record->certification_graded_by = data_get($trainingResult, 'certification_grader')
                ?: $graderRow?->grader;
            $record->certification_marked_at = $markerRow?->updated_at;
            $record->certification_graded_at = $graderRow?->updated_at;
            $record->gradebook_last_updated_at = collect([
                data_get($trainingResult, 'last_updated_at'),
                $latestCertificationRow?->updated_at,
            ])->filter(fn ($value) => $value instanceof \DateTimeInterface
                || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:$|[T ])/', $value)))
                ->sort()->last();
        }
        $canExport = $programs->contains(fn ($program) => (empty($filters['program_id']) || (int) $filters['program_id'] === (int) $program->id) && in_array('result.export', $book->permissions($actor, $program->id), true));
        $routePrefix = $request->is('admin/*') ? 'admin.' : '';

        return view('dashboard.assessments.gradebook', compact('users', 'programs', 'filters', 'routePrefix', 'canExport'));
    }
}
