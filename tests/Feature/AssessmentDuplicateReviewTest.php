<?php

namespace Tests\Feature;

use App\Services\Assessments\AssessmentDuplicateReview;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\AssessmentDatabaseTestCase;

class AssessmentDuplicateReviewTest extends AssessmentDatabaseTestCase
{
    private function copies(string $table, array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = DB::table($table)->insertGetId(array_merge(['program_id' => 12, 'user_id' => 34, 'module_id' => 6], $row));
        }

        return $ids;
    }

    public function test_matching_pretest_copies_are_reported_without_writes_or_answer_disclosure(): void
    {
        $ids = $this->copies('mocks', [
            ['class_test_score' => 1, 'class_test_details' => '{"2":"private answer","1":"B"}', 'grader' => 'Private marker'],
            ['class_test_score' => 1, 'class_test_details' => '{"1":"B","2":"private answer"}', 'grader' => 'Private marker'],
        ]);
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|create|alter|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $report = app(AssessmentDuplicateReview::class)->run();
        $group = $report['groups'][0];
        $this->assertSame([], $writes);
        $this->assertSame($ids, $group['row_ids']);
        $this->assertSame('matching_test_records', $group['classification']);
        $this->assertSame([], $group['different_fields']);
        $this->assertTrue($group['answers_match']);
        $this->assertSame('needs_review', $report['status']);
        $this->assertStringNotContainsString('private answer', json_encode($report));
        $this->assertStringNotContainsString('Private marker', json_encode($report));
        $this->assertCount(2, DB::table('mocks')->get());
    }

    public function test_matching_scores_do_not_hide_conflicting_enrolment_references(): void
    {
        Schema::table('program_user', fn (Blueprint $t) => $t->string('invoice_id')->nullable());
        DB::table('program_user')->update(['invoice_id' => 'private-invoice-1']);
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34, 'training_result' => DB::table('program_user')->value('training_result'), 'invoice_id' => 'private-invoice-2']);
        $report = app(AssessmentDuplicateReview::class)->run();
        $group = $report['groups'][0];
        $this->assertSame('enrolment_reference_or_data_conflict', $group['classification']);
        $this->assertSame(['invoice_id'], $group['different_fields']);
        $this->assertStringContainsString('invoice', $group['proposed_next_step']);
        $this->assertStringNotContainsString('private-invoice-', json_encode($report));
    }

    public function test_matching_answers_keep_marking_and_offline_score_differences_visible(): void
    {
        $ids = $this->copies('results', [
            ['certification_test_details' => '{"1":"Private response"}', 'certification_test_score' => 20, 'email_test_score' => 13, 'grader' => 'Marker'],
            ['certification_test_details' => '{"1":"Private response"}', 'certification_test_score' => null, 'email_test_score' => null],
        ]);
        DB::table('result_threads')->insert(['result_id' => $ids[0], 'program_id' => 12, 'user_id' => 34, 'module_id' => 6]);
        $group = app(AssessmentDuplicateReview::class)->run()['groups'][0];
        $this->assertSame('matching_answers_different_metadata_or_marks', $group['classification']);
        $this->assertContains('certification_test_score', $group['different_fields']);
        $this->assertContains('email_test_score', $group['different_fields']);
        $this->assertSame(1, $group['rows'][0]['linked_archives']);
        $this->assertTrue($group['rows'][0]['marking_identity_recorded']);
        $this->assertFalse($group['rows'][1]['marking_identity_recorded']);
        $this->assertArrayNotHasKey('selected_row_id', $group);
    }

    public function test_different_answers_and_invalid_json_are_not_called_matching_submissions(): void
    {
        $this->copies('mocks', [['class_test_details' => '{"1":"A"}'], ['class_test_details' => '{"1":"B"}']]);
        $review = app(AssessmentDuplicateReview::class);
        $this->assertSame('different_or_unverified_submissions', $review->run()['groups'][0]['classification']);
        DB::table('mocks')->update(['class_test_details' => 'invalid JSON']);
        $group = $review->run()['groups'][0];
        $this->assertSame('different_or_unverified_submissions', $group['classification']);
        $this->assertFalse($group['answers_match']);
    }

    public function test_source_edits_including_metadata_change_the_review_fingerprint(): void
    {
        $ids = $this->copies('mocks', [['class_test_details' => '{"1":"B"}'], ['class_test_details' => '{"1":"B"}']]);
        $review = app(AssessmentDuplicateReview::class);
        $first = $review->run()['groups'][0]['fingerprint'];
        $this->assertSame($first, $review->run()['groups'][0]['fingerprint']);
        DB::table('mocks')->where('id', $ids[0])->update(['updated_at' => '2026-12-07 12:30:00']);
        $this->assertNotSame($first, $review->run()['groups'][0]['fingerprint']);
    }

    public function test_filters_and_limit_keep_unreported_groups_visible(): void
    {
        $this->copies('mocks', [['class_test_details' => '{"1":"B"}'], ['class_test_details' => '{"1":"B"}']]);
        $this->copies('results', [['class_test_details' => '{"1":"B"}'], ['class_test_details' => '{"1":"B"}']]);
        $report = app(AssessmentDuplicateReview::class)->run(null, null, 1);
        $this->assertSame(2, $report['total_groups']);
        $this->assertSame(1, $report['reported_groups']);
        $this->assertTrue($report['truncated']);
        $this->assertSame(['mocks' => 1], app(AssessmentDuplicateReview::class)->run(12, 'mocks')['duplicate_groups']);
        $this->assertSame('clear', app(AssessmentDuplicateReview::class)->run(99)['status']);
    }

    public function test_cli_reports_review_status_and_rejects_invalid_filters(): void
    {
        $this->artisan('assessments:review-duplicates', ['--json' => true])->assertSuccessful();
        $this->copies('mocks', [['class_test_details' => '{"1":"B"}'], ['class_test_details' => '{"1":"B"}']]);
        $this->artisan('assessments:review-duplicates', ['--json' => true])->assertFailed();
        $this->artisan('assessments:review-duplicates', ['--program' => '12 OR 1=1'])->assertExitCode(2);
        $this->artisan('assessments:review-duplicates', ['--table' => 'users'])->assertExitCode(2);
        $this->artisan('assessments:review-duplicates', ['--limit' => '0'])->assertExitCode(2);
    }

    public function test_missing_legacy_table_requires_review_instead_of_silently_passing(): void
    {
        Schema::drop('mocks');
        $report = app(AssessmentDuplicateReview::class)->run();
        $this->assertSame('needs_review', $report['status']);
        $this->assertSame(['mocks'], $report['missing_legacy_tables']);
    }

    public function test_payment_references_remain_separate_and_wrong_participant_links_are_visible(): void
    {
        Schema::table('program_user', function (Blueprint $t) {
            $t->string('transid')->nullable();
            $t->string('invoice_id')->nullable();
        });
        Schema::create('temp_transactions', function (Blueprint $t) {
            $t->id();
            $t->integer('user_id');
            $t->string('transid')->nullable();
            $t->string('invoice_id')->nullable();
            $t->string('status');
        });
        Schema::create('payment_threads', function (Blueprint $t) {
            $t->id();
            $t->string('parent_transaction_id');
        });
        DB::table('program_user')->update(['transid' => 'private-reference', 'invoice_id' => 'private-invoice']);
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34]);
        DB::table('temp_transactions')->insert([
            ['user_id' => 34, 'transid' => 'private-reference', 'invoice_id' => 'another-invoice', 'status' => 'complete'],
            ['user_id' => 35, 'transid' => 'other-reference', 'invoice_id' => 'private-invoice', 'status' => 'complete'],
            ['user_id' => 34, 'transid' => null, 'invoice_id' => null, 'status' => 'pending'],
        ]);
        DB::table('payment_threads')->insert(['parent_transaction_id' => 'private-reference']);
        $report = app(AssessmentDuplicateReview::class)->run();
        $rows = $report['groups'][0]['rows'];
        $this->assertCount(2, $rows[0]['payment_links']['transaction_records']);
        $this->assertTrue($rows[0]['payment_links']['transaction_records'][0]['participant_matches']);
        $this->assertFalse($rows[0]['payment_links']['transaction_records'][1]['participant_matches']);
        $this->assertSame(['transid'], $rows[0]['payment_links']['transaction_records'][0]['matched_on']);
        $this->assertSame(['invoice_id'], $rows[0]['payment_links']['transaction_records'][1]['matched_on']);
        $this->assertSame(1, $rows[0]['payment_links']['payment_thread_count']);
        $this->assertSame([], $rows[1]['payment_links']['transaction_records']);
        $this->assertStringNotContainsString('private-reference', json_encode($report));
        $this->assertStringNotContainsString('private-invoice', json_encode($report));
        $this->assertSame(3, DB::table('temp_transactions')->count());
    }
}
