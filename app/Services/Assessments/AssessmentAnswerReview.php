<?php

namespace App\Services\Assessments;

use App\Models\Question;
use Illuminate\Support\Collection;

/** Display-only comparison. Never recalculates or changes a recorded score. */
class AssessmentAnswerReview
{
    public function questions(?int $moduleId, int $programId): Collection
    {
        return $moduleId ? Question::where('module_id', $moduleId)->whereHas('module', fn ($q) => $q->where('program_id', $programId))
            ->get()->mapWithKeys(fn ($question) => [$question->id => $question->only(['id', 'title', 'optionA', 'optionB', 'optionC', 'optionD', 'correct'])]) : collect();
    }

    public function forRecord(array $record, Collection $currentQuestions): array
    {
        $snapshot = $record['question_details'] ?? null;
        $questions = $snapshot !== null ? collect($snapshot) : $currentQuestions;
        $answers = $record['answers'] ?? [];
        // Only a saved question set can tell us which omitted questions were unanswered.
        $ids = collect($snapshot !== null ? array_keys($snapshot) : [])->merge(array_keys($answers))->unique()
            ->filter(fn ($id) => ctype_digit((string) $id) && (int) $id > 0);
        $finished = ! in_array(str_replace(' ', '_', strtolower($record['status'] ?? '')), ['in_progress', 'awaiting_assessment', 'voided'], true);

        return $ids->map(function ($id) use ($record, $questions, $answers, $finished, $snapshot) {
            $question = $questions->get($id, []);
            $answer = $answers[$id] ?? '';
            $selected = is_scalar($answer) ? strtoupper(trim((string) $answer)) : '';
            $key = $finished ? strtoupper(trim((string) ($question['correct'] ?? ''))) : '';
            $validKey = in_array($key, ['A', 'B', 'C', 'D'], true);
            $validChoice = in_array($selected, ['A', 'B', 'C', 'D'], true);
            $state = ! $finished ? 'in_progress' : (! $validKey ? 'unverified' : ($selected === '' ? 'unanswered' : ($selected === $key ? 'correct' : 'incorrect')));

            return [
                'id' => $id, 'title' => $this->text($question['title'] ?? $record['question_labels'][$id] ?? null) ?? 'Question #'.$id.' — original text unavailable',
                'selected_option' => $validChoice ? $selected : null,
                'selected_text' => $validChoice ? ($this->text($question['option'.$selected] ?? null) ?? 'Option text unavailable')
                    : ($selected === '' ? 'No answer selected' : 'Unrecognized option: '.($this->text($answer) ?? 'Unavailable')),
                'correct_option' => $validKey ? $key : null,
                'correct_text' => $validKey ? ($this->text($question['option'.$key] ?? null) ?? 'Option text unavailable') : null,
                'state' => $state, 'uses_snapshot' => $snapshot !== null,
            ];
        })->values()->all();
    }

    private function text($value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<(?:br\s*\/?|\/p|\/div|\/li|\/tr)\s*>/i', "\n", (string) $value)), ENT_QUOTES, 'UTF-8'));

        return $text === '' ? null : $text;
    }
}
