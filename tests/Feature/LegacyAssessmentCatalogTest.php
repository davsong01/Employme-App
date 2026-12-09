<?php

namespace Tests\Feature;

use App\Http\Controllers\AssessmentRecordController;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Program;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AssessmentDatabaseTestCase;

class LegacyAssessmentCatalogTest extends AssessmentDatabaseTestCase
{
    private function program(): Program
    {
        return Program::findOrFail(12);
    }

    private function enrolment(): Transaction
    {
        return Transaction::firstOrFail();
    }

    public function test_mapping_is_additive_repeatable_and_keeps_existing_scores(): void
    {
        $catalog = new LegacyAssessmentCatalog;
        $before = DB::table('program_user')->first()->training_result;
        $this->assertSame(7, $catalog->backfill($this->program()));
        $ids = Assessment::pluck('id', 'legacy_key')->all();
        $this->assertSame(0, $catalog->backfill($this->program()));
        $this->assertSame($ids, Assessment::pluck('id', 'legacy_key')->all());
        $this->assertSame($before, DB::table('program_user')->first()->training_result);
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertNull(Assessment::where('legacy_key', '12:post-email')->first()->module_id);
    }

    public function test_class_history_is_scoped_to_module_program_and_participant(): void
    {
        DB::table('results')->insert([
            ['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 2, 'class_test_details' => '{"1":"A","p_id":12}'],
            ['program_id' => 99, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 9, 'class_test_details' => '{}'],
            ['program_id' => 12, 'user_id' => 35, 'module_id' => 6, 'class_test_score' => 8, 'class_test_details' => '{}'],
        ]);
        DB::table('result_threads')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6,
            'class_test_details' => json_encode([
                ['module_id' => 6, 'class_test_score' => 0, 'class_test_details' => '{"1":"B"}', 'submitted_on' => '2025-01-01 12:00:00'],
                ['module_id' => 7, 'class_test_score' => 10, 'class_test_details' => '{}'],
            ])]);
        $catalog = new LegacyAssessmentCatalog;
        $definition = $catalog->definitions($this->program())['post-module-6'];
        $records = $catalog->records($this->enrolment(), $definition);
        $this->assertCount(2, $records);
        $this->assertSame(2, $records[0]['score']);
        $this->assertSame(0, $records[1]['score']);
        $this->assertNull($records[0]['started_at']);
        $this->assertNull($records[0]['submitted_at']);
        $this->assertSame('2025-01-01 12:00:00', $records[1]['submitted_at']);
        $this->assertSame(['1' => 'B'], $records[1]['answers']);
    }

    public function test_offline_legacy_score_is_visible_without_a_certification_result(): void
    {
        $catalog = new LegacyAssessmentCatalog;
        $records = $catalog->records($this->enrolment(), $catalog->definitions($this->program())['post-email']);
        $this->assertSame(0, $records[0]['score']);
        $this->assertStringContainsString('unverified', $records[0]['status']);
        $this->assertSame(0, DB::table('results')->count());
    }

    public function test_old_form_changes_are_reflected_without_reimporting(): void
    {
        $catalog = new LegacyAssessmentCatalog;
        $catalog->backfill($this->program());
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'certification_test_score' => 5]);
        $definition = $catalog->definitions($this->program())['post-module-7'];
        $this->assertSame(5, $catalog->records($this->enrolment(), $definition)[0]['score']);
        DB::table('results')->update(['certification_test_score' => 12]);
        $this->assertSame(12, $catalog->records($this->enrolment(), $definition)[0]['score']);
    }

    public function test_preview_command_does_not_write_definitions(): void
    {
        $this->artisan('assessments:backfill-catalog', ['program' => 12])->assertSuccessful();
        $this->assertSame(0, Assessment::count());
        $this->artisan('assessments:backfill-catalog', ['program' => 12, '--apply' => true])->assertSuccessful();
        $this->assertSame(7, Assessment::count());
    }

    public function test_participant_cannot_open_another_participants_records(): void
    {
        $actor = new User;
        $actor->forceFill(['id' => 35, 'roles' => 'Student']);
        $this->actingAs($actor);
        $this->expectException(HttpException::class);
        app(AssessmentRecordController::class)->index(Request::create('/assessment-records/12/34'), 12, 34, new LegacyAssessmentCatalog);
    }

    public function test_facilitator_requires_assignment_and_category_permission(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'roles' => ['Facilitator']]);
        $this->actingAs($actor, 'admin');
        $request = Request::create('/admin/assessment-records/12/34');
        app()->instance('request', $request);
        try {
            app(AssessmentRecordController::class)->index($request, 12, 34, new LegacyAssessmentCatalog);
            $this->fail('An unassigned facilitator must be denied.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-class-score"]']);
        $view = app(AssessmentRecordController::class)->index($request, 12, 34, new LegacyAssessmentCatalog);
        $this->assertSame(['class_test'], $view->getData()['definitions']->pluck('category')->unique()->values()->all());
        $this->expectException(HttpException::class);
        app(AssessmentRecordController::class)->show($request, 12, 34, 'post-module-7', new LegacyAssessmentCatalog);
    }

    public function test_removed_module_in_grouped_archive_remains_discoverable(): void
    {
        DB::table('result_threads')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6,
            'class_test_details' => json_encode([['module_id' => 999, 'class_test_score' => 3, 'class_test_details' => '{"1":"A"}']])]);
        $catalog = new LegacyAssessmentCatalog;
        $definition = $catalog->definitions($this->program())['post-module-999'];
        $this->assertTrue($definition['reference_only']);
        $this->assertSame(3, $catalog->records($this->enrolment(), $definition)[0]['score']);
        $catalog->backfill($this->program());
        $this->assertFalse(Assessment::where('legacy_key', '12:post-module-999')->exists());
    }

    public function test_details_render_answers_safely_and_do_not_write_records(): void
    {
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7,
            'certification_test_details' => json_encode(['1' => '<script>alert("unsafe")</script><p>Answer text</p>', 'p_id' => 12]),
            'certification_test_score' => 5]);
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'roles' => ['Admin']]);
        $this->actingAs($actor, 'admin');
        $request = Request::create('/admin/assessment-records/12/34/post-module-7');
        app()->instance('request', $request);
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $view = app(AssessmentRecordController::class)->show($request, 12, 34, 'post-module-7', new LegacyAssessmentCatalog);
        $html = $view->with(['layout' => 'assessment_tests::layout', 'errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $this->assertStringContainsString('Answer text', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('Question #p_id', $html);
        $this->assertSame(0, Assessment::count());
        $this->assertSame(0, AssessmentAttempt::count());
    }

    public function test_offline_scores_on_old_results_and_archives_remain_visible(): void
    {
        DB::table('program_user')->update(['training_result' => null]);
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'email_test_score' => 13]);
        DB::table('result_threads')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'email_test_score' => 10]);
        $catalog = new LegacyAssessmentCatalog;
        $records = $catalog->records($this->enrolment(), $catalog->definitions($this->program())['post-email']);
        $this->assertSame([13, 10], $records->pluck('score')->all());
    }
}
