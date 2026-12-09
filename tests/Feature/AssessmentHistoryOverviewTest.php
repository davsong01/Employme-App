<?php

namespace Tests\Feature;

use App\Http\Controllers\AssessmentRecordController;
use App\Models\Admin;
use App\Models\AssessmentOutcome;
use App\Models\Program;
use App\Models\Transaction;
use App\Services\Assessments\AssessmentHistoryOverview;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\AssessmentOutcomeService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\AssessmentDatabaseTestCase;

class AssessmentHistoryOverviewTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['000003_add_source_key_to_assessment_attempts', '000004_add_participant_assessment_lifecycle', '000005_add_resit_grants_and_outcomes'] as $migration) {
            (require database_path('migrations/2026_12_04_'.$migration.'.php'))->up();
        }
        DB::table('score_settings')->update(['class_test' => 30]);
        DB::table('questions')->insert([['module_id' => 6, 'title' => 'First question'], ['module_id' => 6, 'title' => 'Second question']]);
        DB::table('results')->insert([
            ['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 1, 'class_test_details' => '{"1":"B"}', 'certification_test_score' => null, 'certification_test_details' => null],
            ['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'class_test_score' => null, 'class_test_details' => null, 'certification_test_score' => 0, 'certification_test_details' => '{"2":"Pending answer"}'],
        ]);
        DB::table('mocks')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 0, 'class_test_details' => '{"1":"A"}']);
    }

    private function actor(): Admin
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'name' => 'Assessment editor', 'roles' => ['Admin']]);

        return $actor;
    }

    private function overview(?string $category = null): array
    {
        $catalog = app(LegacyAssessmentCatalog::class);
        $definitions = $catalog->definitions(Program::find(12));
        if ($category) {
            $definitions = $definitions->where('category', $category);
        }

        return app(AssessmentHistoryOverview::class)->build(Transaction::first(), $definitions, $catalog);
    }

    private function markEmail(): void
    {
        $definition = app(LegacyAssessmentCatalog::class)->definitions(Program::find(12))['post-email'];
        $marking = app(AssessmentMarkingService::class);
        $form = $marking->prepare(Transaction::first(), $definition, 'offline');
        $marking->save(Transaction::first(), $definition, 'offline', ['score' => 13, 'token' => $form['token'], 'reason' => 'Recorded exercise'], $this->actor());
    }

    public function test_groups_keep_pretests_posttests_and_offline_exercises_separate_without_writes(): void
    {
        $writes = [];
        DB::listen(function ($q) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|alter|create|drop)\b/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });
        $overview = $this->overview();
        $this->assertSame(['post', 'offline', 'pre'], $overview['groups']->keys()->all());
        $post = $overview['groups']['post']['entries']->keyBy('key');
        $pre = $overview['groups']['pre']['entries']->keyBy('key');
        $this->assertEquals(1, $post['post-module-6']['score']);
        $this->assertEquals(2, $post['post-module-6']['max_score']);
        $this->assertSame('awaiting_marking', $post['post-module-7']['state']);
        $this->assertNull($post['post-module-7']['score']);
        $this->assertEquals(0, $pre['pre-module-6']['score']);
        $this->assertSame(5, $overview['record_count']);
        $this->assertSame(0, $overview['change_count']);
        $this->assertSame([], $writes);
    }

    public function test_last_editor_and_score_changes_are_taken_from_the_audit_trail(): void
    {
        $this->markEmail();
        $overview = $this->overview();
        $entry = $overview['groups']['offline']['entries']->firstWhere('key', 'post-email');
        $this->assertSame('Assessment editor', $entry['last_change']->actor_name);
        $this->assertSame(1, $entry['change_count']);
        $this->assertEquals(13, $entry['score']);
        $this->assertSame(1, $overview['change_count']);
        $restricted = $this->overview('class_test');
        $this->assertFalse($restricted['groups']->has('offline'));
        $this->assertSame(0, $restricted['change_count']);
        $this->assertSame(['class_test'], $restricted['groups']->flatMap(fn ($group) => $group['entries'])->pluck('category')->unique()->values()->all());
    }

    public function test_pending_approved_selection_does_not_display_an_uncounted_score(): void
    {
        $this->markEmail();
        $definition = app(LegacyAssessmentCatalog::class)->definitions(Program::find(12))['post-email'];
        app(AssessmentOutcomeService::class)->configure(Transaction::first(), $definition, ['policy' => 'approved', 'attempt_id' => null, 'revision' => AssessmentOutcome::first()->revision, 'reason' => 'Await review'], $this->actor());
        $entry = $this->overview()['groups']['offline']['entries']->firstWhere('key', 'post-email');
        $this->assertNull($entry['score']);
        $this->assertSame('awaiting_approval', $entry['state']);
        $this->assertSame('approved', $entry['score_policy']);
    }

    public function test_page_renders_tabs_and_scoped_history_links_without_marking_controls(): void
    {
        $this->actingAs($this->actor(), 'admin');
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $request = Request::create('/admin/assessment-records/12/34?p_id=12');
        app()->instance('request', $request);
        $view = app(AssessmentRecordController::class)->index($request, 12, 34, new LegacyAssessmentCatalog);
        $html = $view->with('layout', 'assessment_tests::layout')->render();
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('Post-tests', $html);
        $this->assertStringContainsString('Offline exercises', $html);
        $this->assertStringContainsString('Pre-tests', $html);
        $this->assertStringContainsString('post-module-6?p_id=12', $html);
        $this->assertStringContainsString('pre-module-6?p_id=12', $html);
        $this->assertStringContainsString('No history yet', $html);
        $this->assertStringNotContainsString('data-assessment-action="marking"', $html);
    }
}
