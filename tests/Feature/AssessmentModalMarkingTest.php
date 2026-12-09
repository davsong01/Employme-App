<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AssessmentAttempt;
use App\Models\Transaction;
use App\Services\Assessments\AssessmentModalMarking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AssessmentDatabaseTestCase;

class AssessmentModalMarkingTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['000003_add_source_key_to_assessment_attempts', '000004_add_participant_assessment_lifecycle', '000005_add_resit_grants_and_outcomes'] as $migration) {
            (require database_path('migrations/2026_12_04_'.$migration.'.php'))->up();
        }
        DB::table('questions')->insert(['module_id' => 7, 'title' => 'Certification question']);
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'certification_test_details' => '{"1":"Participant response"}', 'certification_test_score' => null]);
    }

    private function actor(): Admin
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'name' => 'Administrator', 'roles' => ['Admin']]);

        return $actor;
    }

    private function payload(array $scores): array
    {
        $states = collect(app(AssessmentModalMarking::class)->entries(Transaction::first(), $this->actor(), ['class_test', 'certification', 'email', 'role_play', 'crm']))->keyBy('definition.key');
        $entries = [];
        foreach ($scores as $key => $score) {
            $form = $states[$key]['form'];
            $entries[$key] = ['edited' => 1, 'score' => $score, 'token' => $form['token'], 'source_reference' => $form['reference']];
        }

        return ['entries' => $entries];
    }

    private function save(array $data): int
    {
        return app(AssessmentModalMarking::class)->save(Transaction::first(), $this->actor(), ['class_test', 'certification', 'email', 'role_play', 'crm'], $data);
    }

    public function test_combined_modal_audits_each_changed_score_without_marking_untouched_assessments(): void
    {
        $data = $this->payload(['post-email' => 13, 'post-role_play' => 22]);
        $data['entries']['post-module-7'] = ['edited' => 0, 'score' => ''];
        $this->assertSame(2, $this->save($data));
        $this->assertSame(2, AssessmentAttempt::count());
        $this->assertSame(2, DB::table('assessment_score_changes')->count());
        $this->assertNull(DB::table('results')->value('certification_test_score'));
        $this->assertEquals(13, Transaction::first()->training_result->email_test_score);
        $this->assertEquals(22, Transaction::first()->training_result->roleplay_test_score);
        $this->assertSame('Administrator', Transaction::first()->training_result->certification_facilitator);
    }

    public function test_invalid_second_score_rolls_back_the_whole_combined_save(): void
    {
        $before = DB::table('program_user')->value('training_result');
        try {
            $this->save($this->payload(['post-email' => 13, 'post-role_play' => 26]));
            $this->fail('Out-of-range score must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('score', $exception->errors());
        }
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertSame(0, DB::table('assessment_score_changes')->count());
        $this->assertSame($before, DB::table('program_user')->value('training_result'));
    }

    public function test_score_and_optional_feedback_save_without_a_reason_and_keep_audited_revisions(): void
    {
        $this->save($this->payload(['post-email' => 13]));
        $this->assertNull(AssessmentAttempt::first()->feedback);
        $data = $this->payload(['post-email' => 12]);
        $data['entries']['post-email']['feedback'] = 'Reviewed against the exercise rubric';
        $this->save($data);
        $attempt = AssessmentAttempt::first();
        $changes = $attempt->scoreChanges;
        $this->assertCount(2, $changes);
        $this->assertSame('13.00', $changes->last()->previous_score);
        $this->assertSame('12.00', $changes->last()->new_score);
        $this->assertSame(1, $changes->last()->actor_id);
        $this->assertSame('system', $changes->last()->context['reason_source']);
        $this->assertSame('Score or feedback saved through View/Update.', $changes->last()->reason);
        $this->assertSame('Reviewed against the exercise rubric', $changes->last()->new_feedback);
    }

    public function test_stale_token_rejects_changes_without_overwriting_newer_scores(): void
    {
        $data = $this->payload(['post-email' => 13]);
        $this->save($this->payload(['post-email' => 12]));
        try {
            $this->save($data);
            $this->fail('Stale token must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }
        $this->assertEquals(12, Transaction::first()->training_result->email_test_score);
        $this->assertSame(1, DB::table('assessment_score_changes')->count());
    }

    public function test_class_test_input_is_absent_and_forged_score_changes_are_forbidden(): void
    {
        $states = app(AssessmentModalMarking::class)->entries(Transaction::first(), $this->actor(), ['class_test', 'certification', 'email', 'role_play']);
        $this->assertNotContains('class_test', array_column(array_column($states, 'definition'), 'category'));
        $this->expectException(HttpException::class);
        $this->save(['reason' => 'Attempt class override', 'entries' => ['post-module-6' => ['edited' => 1]]]);
    }

    public function test_facilitator_can_only_save_assigned_score_categories(): void
    {
        $data = $this->payload(['post-role_play' => 22]);
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Facilitator', 'roles' => ['Facilitator']]);
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-email-score","update-email-score"]']);
        $this->expectException(HttpException::class);
        app(AssessmentModalMarking::class)->save(Transaction::first(), $actor, ['email'], $data);
    }

    public function test_modal_http_endpoints_use_program_and_participant_ids_and_preserve_validation_errors(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->actor(), 'admin');
        $this->get('/admin/assessment-marking/12/34')->assertOk()->assertSee('Update Test Scores')->assertSee('Pass Mark Set')->assertSee('Certificate Test Submission');
        $this->postJson('/admin/assessment-marking/12/34', $this->payload(['post-email' => 13]))->assertOk()->assertJson(['success' => true, 'saved' => 1]);
        $this->postJson('/admin/assessment-marking/12/34', ['reason' => 'No edits', 'entries' => ['post-email' => ['edited' => 0]]])->assertUnprocessable()->assertJsonValidationErrors('entries');
        $this->postJson('/admin/assessment-marking/12/34', ['reason' => 'Tamper', 'entries' => ['post-module-6' => ['edited' => 1]]])->assertForbidden();
        $this->get('/admin/assessment-marking/12/35')->assertNotFound();
    }

    public function test_certification_submission_and_feedback_are_saved_with_audited_score(): void
    {
        $data = $this->payload(['post-module-7' => 20]);
        $data['entries']['post-module-7']['feedback'] = 'Rubric feedback';
        $this->save($data);
        $this->assertEquals(20, DB::table('results')->value('certification_test_score'));
        $this->assertSame('Rubric feedback', AssessmentAttempt::first()->feedback);
        $this->assertSame(1, DB::table('assessment_score_changes')->count());
        $this->assertSame('Administrator', Transaction::first()->training_result->certification_grader);
    }

    public function test_resit_button_opens_the_selected_category_and_uses_the_audited_authorization(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->actor(), 'admin');
        $this->get('/admin/assessment-marking/12/34')->assertOk()->assertDontSee('modal-resit-test')->assertDontSee('Enable Resit');
        $this->get('/admin/assessment-marking/12/34?focus=resits&category=certification')->assertOk()->assertSee('Enable Resit')->assertSee('modal-resit-test')
            ->assertSee('Complete by')->assertDontSee('(Africa/Lagos)')->assertSee('<textarea', false)->assertDontSee('name="entries[post-email][score]"', false);
        $this->postJson('/admin/assessment-records/12/34/post-module-7/resits', ['reason' => 'Facilitator approved a resit', 'expires_at' => now()->addDay()->toDateTimeString()])->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, DB::table('assessment_resit_grants')->count());
        $this->assertSame(1, DB::table('results')->count());
    }

    public function test_admin_receives_a_setup_error_when_assessment_migrations_are_missing(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->actor(), 'admin');
        \Illuminate\Support\Facades\Schema::drop('assessment_score_changes');
        $this->getJson('/admin/assessment-marking/12/34')->assertStatus(503)
            ->assertJson(['message' => 'Assessment migrations must be installed before marking.']);
    }
}
