<?php

namespace App\Services\Assessments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Aggregate, read-only checks. Never repairs, migrates, grades or sends notifications. */
class AssessmentReadinessAudit
{
    public function run(): array
    {
        $required = ['assessments', 'assessment_attempts', 'assessment_score_changes', 'assessment_notifications', 'assessment_outcomes', 'assessment_outcome_changes', 'assessment_resit_grants', 'assessment_resit_notifications'];
        $missing = array_values(array_filter($required, fn ($table) => ! Schema::hasTable($table)));
        $missingColumns = [];
        foreach (['assessments' => ['legacy_key'], 'assessment_attempts' => ['source_key', 'active_key', 'deadline_at', 'last_saved_at', 'answer_revision', 'submission_method', 'resit_grant_id', 'legacy_result_table', 'legacy_result_id']] as $table => $columns) {
            if (in_array($table, $missing, true)) {
                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missingColumns[] = $table.'.'.$column;
                }
            }
        }
        $duplicates = [];
        foreach (['program_user' => ['program_id', 'user_id'], 'results' => ['program_id', 'user_id', 'module_id'], 'mocks' => ['program_id', 'user_id', 'module_id']] as $table => $keys) {
            $grouped = DB::table($table)->select($keys)->groupBy($keys)->havingRaw('COUNT(*) > 1');
            $duplicates[$table] = DB::query()->fromSub($grouped, 'duplicates')->count();
        }
        $invalidKeys = 0;
        foreach (DB::table('questions as q')->join('modules as m', 'm.id', '=', 'q.module_id')->where('m.type', 0)->where('m.status', 1)->select('q.correct')->cursor() as $question) {
            if (! in_array($question->correct, ['A', 'B', 'C', 'D'], true)) {
                $invalidKeys++;
            }
        }
        $empty = DB::table('modules as m')->where('m.status', 1)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('questions as q')->whereColumn('q.module_id', 'm.id'))->count();
        $invalidJson = DB::table('program_user')->whereNotNull('training_result')->whereRaw('NOT JSON_VALID(training_result)')->count();
        $engines = [];
        if (DB::getDriverName() === 'mysql') {
            foreach (DB::select('SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [DB::getDatabaseName()]) as $table) {
                if (in_array($table->table_name, ['program_user', 'results', 'mocks', 'result_threads', 'assessment_attempts', 'assessment_score_changes', 'assessment_outcomes', 'assessment_resit_grants'], true)) {
                    $engines[$table->table_name] = $table->engine;
                }
            }
        }
        $blocking = [];
        if ($missing || $missingColumns) {
            $blocking[] = 'Assessment migrations are incomplete.';
        }
        foreach ($duplicates as $table => $count) {
            if ($count > 0) {
                $blocking[] = $count.' duplicate record groups in '.$table.' require review; no records were modified.';
            }
        }
        if ($empty) {
            $blocking[] = 'Active modules without questions require review.';
        }
        if ($invalidKeys) {
            $blocking[] = 'Active class-test questions have invalid answer keys.';
        }
        if ($invalidJson) {
            $blocking[] = 'Legacy training result JSON requires review.';
        }
        if (array_filter($engines, fn ($engine) => $engine !== 'InnoDB')) {
            $blocking[] = 'Score-writing tables must support transactions.';
        }

        return [
            'status' => $blocking ? 'needs_review' : 'ready', 'read_only' => true, 'database_driver' => DB::getDriverName(),
            'missing_assessment_tables' => $missing, 'missing_assessment_columns' => $missingColumns, 'duplicate_groups' => $duplicates,
            'active_empty_modules' => $empty, 'active_invalid_answer_keys' => $invalidKeys,
            'invalid_training_result_json' => $invalidJson, 'transaction_engines' => $engines,
            'required_reviews' => $blocking,
        ];
    }
}
