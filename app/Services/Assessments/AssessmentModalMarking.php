<?php

namespace App\Services\Assessments;

use App\Models\AssessmentAttempt;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The familiar combined marking form, backed by independently audited assessments. */
class AssessmentModalMarking
{
    public function entries(Transaction $enrolment, $actor, array $categories): array
    {
        $catalog = app(LegacyAssessmentCatalog::class);
        $marking = app(AssessmentMarkingService::class);
        abort_unless($marking->ready(), 503, 'Assessment migrations must be installed before marking.');
        $entries = [];
        foreach ($catalog->definitions($enrolment->program) as $definition) {
            if ($definition['phase'] !== 'post' || ! in_array($definition['category'], $categories, true) || ! $marking->canGrade($actor, $definition)) {
                continue;
            }
            $records = $catalog->records($enrolment, $definition);
            $reference = 'offline';
            $record = null;
            $notice = null;
            if ($definition['delivery'] === 'online') {
                $latest = isset($definition['assessment_id']) ? AssessmentAttempt::where('assessment_id', $definition['assessment_id'])
                    ->where('user_id', $enrolment->user_id)->where('status', '<>', 'voided')->orderByDesc('attempt_number')->first() : null;
                $record = $latest ? $records->first(fn ($item) => ($item['mark_reference'] ?? $item['reference']) === 'attempt:'.$latest->id)
                    : $records->first(fn ($item) => str_starts_with($item['reference'], 'results:'));
                $reference = $record['mark_reference'] ?? $record['reference'] ?? null;
                if (! $reference) {
                    $notice = 'No certification submission is available for marking.';
                }
            }
            $form = null;
            if ($reference) {
                try {
                    $form = $marking->prepare($enrolment, $definition, $reference);
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                    if ($exception->getStatusCode() !== 409) {
                        throw $exception;
                    }
                    $notice = 'This assessment is not currently available for score entry. Review its history.';
                }
            }
            $entries[] = ['definition' => $definition, 'form' => $form, 'record' => $record,
                'questions' => $catalog->questionLabels($definition['module_id']), 'notice' => $notice];
        }

        return $entries;
    }

    public function save(Transaction $enrolment, $actor, array $categories, array $data): int
    {
        $data = Validator::make($data, ['entries' => 'required|array|max:100',
            'entries.*' => 'array', 'entries.*.edited' => 'required|boolean', 'entries.*.score' => 'nullable',
            'entries.*.source_reference' => 'nullable', 'entries.*.token' => 'nullable', 'entries.*.feedback' => 'nullable',
            'entries.*.facilitator_feedback' => 'nullable'])->validate();
        $changes = collect($data['entries'])->filter(fn ($entry) => (bool) $entry['edited']);
        if ($changes->isEmpty()) {
            throw ValidationException::withMessages(['entries' => 'No scores or feedback have been changed.']);
        }

        return DB::transaction(function () use ($enrolment, $actor, $categories, $changes) {
            $enrolment = Transaction::whereKey($enrolment->id)->lockForUpdate()->firstOrFail();
            app(AssessmentDataGuard::class)->assertUnambiguous($enrolment);
            $current = collect($this->entries($enrolment, $actor, $categories))->keyBy('definition.key');
            foreach ($changes as $key => $entry) {
                $state = $current->get($key);
                abort_unless($state, 403, 'You cannot enter a score for this assessment.');
                $entry = Validator::make($entry, ['score' => 'required|integer', 'source_reference' => 'required|string|max:100',
                    'token' => 'required|string|size:64', 'feedback' => 'nullable|string|max:20000',
                    'facilitator_feedback' => 'nullable|string|max:20000'])->validate();
                if (! $state['form'] || $entry['source_reference'] !== $state['form']['reference']) {
                    throw ValidationException::withMessages(['revision' => 'The current submission has changed. Reopen View/Update before saving.']);
                }
                app(AssessmentMarkingService::class)->save($enrolment, $state['definition'], $entry['source_reference'], array_merge($entry, [
                    'reason' => 'Score or feedback saved through View/Update.',
                    'previous_facilitator_feedback' => $state['form']['facilitator_feedback'],
                ]), $actor, true);
            }

            return $changes->count();
        });
    }
}
