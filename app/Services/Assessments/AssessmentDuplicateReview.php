<?php

namespace App\Services\Assessments;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use JsonException;

/** Evidence for a human review. This service never selects, merges or deletes records. */
class AssessmentDuplicateReview
{
    private const KEYS = [
        'program_user' => ['program_id', 'user_id'],
        'results' => ['program_id', 'user_id', 'module_id'],
        'mocks' => ['program_id', 'user_id', 'module_id'],
    ];

    private const JSON_FIELDS = ['training_result', 'training_result_histories', 'class_test_details', 'certification_test_details'];

    public function run(?int $programId = null, ?string $table = null, int $limit = 100): array
    {
        if (($programId !== null && $programId < 1) || ($table !== null && ! isset(self::KEYS[$table])) || $limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Use a positive program ID, a supported legacy table, and a limit between 1 and 1000.');
        }
        $groups = [];
        $counts = [];
        $missing = [];
        foreach (self::KEYS as $name => $keys) {
            if ($table !== null && $table !== $name) {
                continue;
            }
            if (! Schema::hasTable($name)) {
                $missing[] = $name;

                continue;
            }
            $query = DB::table($name)->when($programId, fn ($q) => $q->where('program_id', $programId))
                ->select($keys)->groupBy($keys)->havingRaw('COUNT(*) > 1');
            $counts[$name] = DB::query()->fromSub(clone $query, 'duplicate_groups')->count();
            $remaining = $limit - count($groups);
            if ($remaining < 1) {
                continue;
            }
            foreach ($query->orderBy('program_id')->orderBy('user_id')->when(in_array('module_id', $keys), fn ($q) => $q->orderBy('module_id'))->limit($remaining)->get() as $scope) {
                $rows = DB::table($name);
                foreach ($keys as $key) {
                    $rows->where($key, $scope->{$key});
                }
                $groups[] = $this->review($name, (array) $scope, $rows->orderBy('id')->get());
            }
        }

        return [
            'status' => array_sum($counts) || $missing ? 'needs_review' : 'clear',
            'read_only' => true, 'program_id' => $programId, 'table_filter' => $table,
            'missing_legacy_tables' => $missing, 'duplicate_groups' => $counts,
            'total_groups' => array_sum($counts), 'reported_groups' => count($groups),
            'truncated' => count($groups) < array_sum($counts), 'groups' => $groups,
            'review_policy' => 'No primary record is selected automatically. Preserve every original record and its references. Recheck fingerprints on the target database before a separately reviewed reconciliation.',
            'reference_scope' => 'Linked evidence covers result_threads, assessment_attempts, temp_transactions and payment_threads when available. Reference matches may be reused and do not establish ownership. This is not a complete audit of all application references.',
        ];
    }

    private function review(string $table, array $scope, Collection $rows): array
    {
        $different = [];
        foreach (array_keys((array) $rows->first()) as $field) {
            if (in_array($field, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }
            if ($rows->map(fn ($row) => serialize($this->comparable($field, $row->{$field})))->unique()->count() > 1) {
                $different[] = $field;
            }
        }
        $answersValid = $table !== 'program_user' && $rows->every(function ($row) {
            $present = false;
            foreach (['class_test_details', 'certification_test_details'] as $field) {
                if (($row->{$field} ?? null) !== null) {
                    $decoded = json_decode($row->{$field}, true);
                    if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                        return false;
                    }
                    $present = $present || count($decoded) > 0;
                }
            }

            return $present;
        });
        $answersMatch = $answersValid && ! array_intersect($different, ['class_test_details', 'certification_test_details']);
        $classification = $table === 'program_user'
            ? ($different ? 'enrolment_reference_or_data_conflict' : 'matching_enrolment_records')
            : (! $answersValid ? 'different_or_unverified_submissions' : (! $different ? 'matching_test_records' : ($answersMatch ? 'matching_answers_different_metadata_or_marks' : 'different_or_unverified_submissions')));
        $action = $table === 'program_user'
            ? 'Verify invoice and transaction references and enrolment ownership. Matching scores do not establish which billing record is authoritative.'
            : (! $different && $answersValid
                ? 'Review linked history, then propose retaining one active record and preserving the other copies in a reversible archive.'
                : ($answersMatch
                    ? 'Review marking evidence and every score component. Preserve both versions and their feedback before proposing a counted submission.'
                    : 'Treat these as separate or unverified submissions. Review answers, grading and resit history before selecting any counted result.'));
        $evidence = $rows->map(function ($row) use ($table) {
            $item = ['id' => (int) $row->id, 'record_created_at' => $row->created_at ?? null, 'record_updated_at' => $row->updated_at ?? null];
            if ($table === 'program_user') {
                $summary = json_decode($row->training_result ?? 'null', true);
                $item['recorded_scores'] = is_array($summary) ? array_intersect_key($summary, array_flip(['class_test_score', 'certification_test_score', 'email_test_score', 'roleplay_test_score', 'crm_test_score', 'total_score'])) : null;
                $item['summary_valid'] = $row->training_result === null || (json_last_error() === JSON_ERROR_NONE && is_array($summary));
                $item['payment_links'] = $this->paymentLinks($row);
            } else {
                $item['recorded_scores'] = [];
                foreach (['class_test_score', 'certification_test_score', 'email_test_score', 'role_play_score', 'crm_test_score'] as $field) {
                    if (property_exists($row, $field)) {
                        $item['recorded_scores'][$field] = $row->{$field};
                    }
                }
                $item['answer_counts'] = [];
                foreach (['class_test_details', 'certification_test_details'] as $field) {
                    $answers = json_decode($row->{$field} ?? 'null', true);
                    $item['answer_counts'][$field] = is_array($answers) ? count($answers) : null;
                }
                $item['marking_identity_recorded'] = ! empty($row->grader) || ! empty($row->marked_by);
                $item['feedback_recorded'] = ! empty($row->grader_comment) || ! empty($row->facilitator_comment);
                $item['linked_archives'] = $table === 'results' && Schema::hasTable('result_threads') ? DB::table('result_threads')->where('result_id', $row->id)->count() : 0;
                $item['linked_attempts'] = Schema::hasColumn('assessment_attempts', 'legacy_result_id')
                    ? DB::table('assessment_attempts')->where('legacy_result_table', $table)->where('legacy_result_id', $row->id)->count() : 0;
            }

            return $item;
        })->all();

        return [
            'table' => $table, 'scope' => $scope, 'row_ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            // Includes IDs, dates and raw fields so any concurrent source edit invalidates a review.
            'fingerprint' => hash('sha256', serialize($rows->map(fn ($row) => (array) $row)->all())),
            'classification' => $classification, 'different_fields' => $different,
            'answers_match' => $answersMatch, 'rows' => $evidence, 'proposed_next_step' => $action,
        ];
    }

    private function comparable(string $field, $value)
    {
        if ($value === null || ! in_array($field, self::JSON_FIELDS, true)) {
            return $value;
        }
        try {
            return ['json' => $this->normalize(json_decode($value, false, 512, JSON_THROW_ON_ERROR))];
        } catch (JsonException $exception) {
            return ['invalid_json' => $value];
        }
    }

    private function paymentLinks(object $row): array
    {
        $references = array_values(array_unique(array_filter([$row->transid ?? null, $row->invoice_id ?? null], fn ($value) => $value !== null && trim((string) $value) !== '')));
        $links = ['transaction_records' => [], 'payment_thread_count' => null];
        if (! $references) {
            return $links;
        }
        if (Schema::hasTable('temp_transactions')) {
            $payments = DB::table('temp_transactions')->where(function ($q) use ($row) {
                $q->whereRaw('1 = 0');
                foreach (['transid', 'invoice_id'] as $field) {
                    if (isset($row->{$field}) && trim((string) $row->{$field}) !== '') {
                        $q->orWhere($field, $row->{$field});
                    }
                }
            })->orderBy('id')->get(['id', 'user_id', 'status', 'transid', 'invoice_id']);
            $links['transaction_records'] = $payments->map(fn ($payment) => [
                'id' => (int) $payment->id, 'participant_matches' => (int) $payment->user_id === (int) $row->user_id,
                'status' => $payment->status,
                'matched_on' => array_values(array_filter(['transid', 'invoice_id'], fn ($field) => isset($row->{$field}) && trim((string) $row->{$field}) !== '' && (string) $payment->{$field} === (string) $row->{$field})),
            ])->all();
        }
        if (Schema::hasTable('payment_threads')) {
            $links['payment_thread_count'] = DB::table('payment_threads')->whereIn('parent_transaction_id', $references)->count();
        }

        return $links;
    }

    private function normalize($value)
    {
        if ($value instanceof \stdClass) {
            $properties = (array) $value;
            ksort($properties);

            return (object) array_map(fn ($item) => $this->normalize($item), $properties);
        }

        return is_array($value) ? array_map(fn ($item) => $this->normalize($item), $value) : $value;
    }
}
