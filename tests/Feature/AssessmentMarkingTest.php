<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ResultController;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentScoreChange;
use App\Models\Program;
use App\Models\Transaction;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AssessmentDatabaseTestCase;

class AssessmentMarkingTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_04_000003_add_source_key_to_assessment_attempts.php'))->up();
    }

    private function actor(): Admin
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'name' => 'Actual marker', 'roles' => ['Admin']]);

        return $actor;
    }

    private function definition(string $key): array
    {
        return app(LegacyAssessmentCatalog::class)->definitions(Program::findOrFail(12))[$key];
    }

    private function payload(string $key, string $reference, int $score): array
    {
        $form = app(AssessmentMarkingService::class)->prepare(Transaction::firstOrFail(), $this->definition($key), $reference);

        return ['score' => $score, 'feedback' => 'Reviewed evidence', 'reason' => 'Initial marking',
            'token' => $form['token']];
    }

    private function save(string $key, string $reference, array $data): AssessmentAttempt
    {
        return app(AssessmentMarkingService::class)->save(Transaction::firstOrFail(), $this->definition($key), $reference, $data, $this->actor());
    }

    public function test_offline_grading_and_revision_are_independent_and_audited(): void
    {
        $data = $this->payload('post-email', 'offline', 13);
        $data['actor_id'] = 999; // Submitted actor details must not be trusted.
        $attempt = $this->save('post-email', 'offline', $data);
        $this->assertSame(0, DB::table('results')->count());
        $this->assertSame('13.00', $attempt->score);
        $change = $attempt->scoreChanges()->first();
        $this->assertSame('0.00', $change->previous_score);
        $this->assertSame(1, $change->actor_id);
        $this->assertSame('Actual marker', $change->actor_name);
        $this->assertEquals(35, Transaction::first()->training_result->total_score);
        $next = $this->payload('post-email', 'offline', 12);
        $next['reason'] = 'Corrected calculation';
        $updated = $this->save('post-email', 'offline', $next);
        $this->assertSame($attempt->id, $updated->id);
        $this->assertCount(2, $updated->scoreChanges);
        $revision = $updated->scoreChanges->last();
        $this->assertSame('13.00', $revision->previous_score);
        $this->assertEquals(35, $revision->context['previous_total']);
        $this->assertEquals(34, $revision->context['new_total']);
    }

    public function test_confirming_a_legacy_zero_still_records_first_marking(): void
    {
        $data = $this->payload('post-email', 'offline', 0);
        $data['feedback'] = null;
        $attempt = $this->save('post-email', 'offline', $data);
        $this->assertSame('marked', $attempt->status);
        $this->assertSame('0.00', $attempt->score);
        $this->assertSame(1, $attempt->scoreChanges()->count());
        $this->assertNull($attempt->completed_on);
        $this->assertNotNull($attempt->scoreChanges()->first()->changed_at);
    }

    public function test_stale_form_cannot_overwrite_newer_score(): void
    {
        $data = $this->payload('post-email', 'offline', 13);
        $this->save('post-email', 'offline', $data);
        try {
            $data['score'] = 8;
            $this->save('post-email', 'offline', $data);
            $this->fail('Stale form must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }
        $this->assertSame(1, AssessmentScoreChange::count());
        $this->assertEquals(13, Transaction::first()->training_result->email_test_score);
    }

    public function test_invalid_mark_rolls_back_baseline_mapping_and_history(): void
    {
        $data = $this->payload('post-email', 'offline', 16);
        try {
            $this->save('post-email', 'offline', $data);
            $this->fail('Out of range mark must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('score', $exception->errors());
        }
        $this->assertSame(0, Assessment::count());
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertSame(0, AssessmentScoreChange::count());
        $this->assertEquals(0, Transaction::first()->training_result->email_test_score);
    }

    public function test_score_without_reason_is_rejected(): void
    {
        foreach (['reason'] as $field) {
            $data = $this->payload('post-email', 'offline', 13);
            unset($data[$field]);
            try {
                $this->save('post-email', 'offline', $data);
                $this->fail('Missing '.$field.' must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
        $this->assertSame(0, AssessmentScoreChange::count());
    }

    public function test_view_permission_does_not_allow_marking(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Viewer', 'roles' => ['Facilitator']]);
        DB::table('facilitator_trainings')->insert(['program_id' => 12, 'user_id' => 9, 'training_permissions' => '["view-email-score"]']);
        $this->expectException(HttpException::class);
        app(AssessmentMarkingService::class)->save(Transaction::first(), $this->definition('post-email'), 'offline', $this->payload('post-email', 'offline', 13), $actor);
    }

    public function test_certification_marks_exact_submission_and_retains_history(): void
    {
        $id = DB::table('results')->insertGetId(['program_id' => 12, 'user_id' => 34, 'module_id' => 7,
            'certification_test_details' => '{"1":"Answer"}', 'certification_test_score' => 5]);
        $reference = 'results:'.$id;
        $attempt = $this->save('post-module-7', $reference, $this->payload('post-module-7', $reference, 20));
        $this->assertEquals(20, DB::table('results')->where('id', $id)->value('certification_test_score'));
        $this->assertSame('5.00', $attempt->scoreChanges()->first()->previous_score);
        $this->assertNull($attempt->started_at);
        $this->assertNull($attempt->submitted_at);
        $records = app(LegacyAssessmentCatalog::class)->records(Transaction::first(), $this->definition('post-module-7'));
        $this->assertCount(1, $records);
        $this->assertCount(1, $records[0]['history']);
        $this->assertEquals(42, Transaction::first()->training_result->total_score);
    }

    public function test_result_reference_from_another_participant_is_rejected(): void
    {
        $id = DB::table('results')->insertGetId(['program_id' => 12, 'user_id' => 35, 'module_id' => 7]);
        $this->expectException(ModelNotFoundException::class);
        app(AssessmentMarkingService::class)->prepare(Transaction::first(), $this->definition('post-module-7'), 'results:'.$id);
    }

    public function test_class_scores_cannot_be_manually_overridden(): void
    {
        DB::table('questions')->insert([['module_id' => 6, 'title' => 'One'], ['module_id' => 6, 'title' => 'Two']]);
        DB::table('score_settings')->update(['class_test' => 30]);
        $id = DB::table('results')->insertGetId(['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_details' => '{"1":"A"}', 'class_test_score' => 0]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->save('post-module-6', 'results:'.$id, $this->payload('post-module-6', 'results:'.$id, 1));
    }

    public function test_pretest_marking_does_not_change_program_total(): void
    {
        $before = Transaction::first()->training_result;
        $id = DB::table('mocks')->insertGetId(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'certification_test_details' => '{"1":"Pre answer"}', 'certification_test_score' => 2]);
        $this->save('pre-module-7', 'mocks:'.$id, $this->payload('pre-module-7', 'mocks:'.$id, 15));
        $this->assertEquals($before, Transaction::first()->training_result);
        $this->assertEquals(15, DB::table('mocks')->where('id', $id)->value('certification_test_score'));
    }

    public function test_legacy_combined_save_endpoint_is_closed(): void
    {
        $before = Transaction::first()->training_result;
        $response = app(ResultController::class)->update(Transaction::first()->id, Request::create('/', 'PATCH', ['emailscore' => 13]));
        $this->assertSame(409, $response->getStatusCode());
        $this->assertEquals($before, Transaction::first()->training_result);
    }

    public function test_failed_legacy_projection_rolls_back_score_and_audit(): void
    {
        $data = $this->payload('post-email', 'offline', 13);
        // Simulate a failed summary write after the audit entry has been created.
        \Illuminate\Support\Facades\Schema::table('program_user', fn ($table) => $table->dropColumn('updated_at'));
        try {
            $this->save('post-email', 'offline', $data);
            $this->fail('The projection must fail.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('updated_at', $exception->getMessage());
        }
        $this->assertSame(0, AssessmentScoreChange::count());
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertEquals(0, Transaction::first()->training_result->email_test_score);
    }

    public function test_recording_date_fallback_remains_the_first_score_date_after_revisions(): void
    {
        $first = $this->save('post-email', 'offline', $this->payload('post-email', 'offline', 13));
        $date = now()->toDateString();
        $this->travel(2)->days();
        $this->save('post-email', 'offline', $this->payload('post-email', 'offline', 12));
        $form = app(AssessmentMarkingService::class)->prepare(Transaction::first(), $this->definition('post-email'), 'offline');
        $this->assertSame($date, $form['completed_on']);
        $this->assertTrue($form['completed_on_is_fallback']);
        $this->assertNull($first->fresh()->completed_on);
        $records = app(LegacyAssessmentCatalog::class)->records(Transaction::first(), $this->definition('post-email'));
        $record = $records->first(fn ($item) => $item['history']->isNotEmpty());
        $this->assertSame($date, $record['completed_on']->toDateString());
        $this->assertTrue($record['completed_on_is_fallback']);
        $this->assertSame(2, $record['history']->count());
    }

    public function test_existing_completion_date_is_preserved_and_cannot_be_overridden_from_score_entry(): void
    {
        $attempt = $this->save('post-email', 'offline', $this->payload('post-email', 'offline', 13));
        $knownDate = now()->subDays(4)->toDateString();
        $attempt->update(['completed_on' => $knownDate]);
        $data = $this->payload('post-email', 'offline', 12);
        $data['completed_on'] = now()->subDay()->toDateString();
        $this->save('post-email', 'offline', $data);
        $form = app(AssessmentMarkingService::class)->prepare(Transaction::first(), $this->definition('post-email'), 'offline');
        $this->assertSame($knownDate, $attempt->fresh()->completed_on->toDateString());
        $this->assertSame($knownDate, $form['completed_on']);
        $this->assertFalse($form['completed_on_is_fallback']);
    }

    public function test_unchanged_save_does_not_duplicate_history(): void
    {
        $this->save('post-email', 'offline', $this->payload('post-email', 'offline', 13));
        $this->save('post-email', 'offline', $this->payload('post-email', 'offline', 13));
        $this->assertSame(1, AssessmentScoreChange::count());
    }

    public function test_identical_answers_after_resit_still_create_a_separate_attempt(): void
    {
        $id = DB::table('results')->insertGetId(['program_id' => 12, 'user_id' => 34, 'module_id' => 7,
            'certification_test_details' => '{"1":"Answer"}', 'certification_test_score' => 5]);
        $first = $this->save('post-module-7', 'results:'.$id, $this->payload('post-module-7', 'results:'.$id, 15));
        $stale = $this->payload('post-module-7', 'results:'.$id, 20);
        DB::table('result_threads')->insert(['result_id' => $id, 'program_id' => 12, 'user_id' => 34, 'module_id' => 7,
            'certification_test_details' => '{"1":"Answer"}', 'certification_test_score' => 15]);
        try {
            $this->save('post-module-7', 'results:'.$id, $stale);
            $this->fail('An old form must not mark a new resit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }
        $second = $this->save('post-module-7', 'results:'.$id, $this->payload('post-module-7', 'results:'.$id, 20));
        $this->assertNotEquals($first->id, $second->id);
        $this->assertSame(2, AssessmentAttempt::count());
    }

    public function test_marking_form_renders_without_an_existing_certification_test(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor, 'admin');
        $request = Request::create('/admin/assessment-records/12/34/post-email');
        app()->instance('request', $request);
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $view = app(\App\Http\Controllers\AssessmentRecordController::class)->marking($request, 12, 34);
        $html = $view->render();
        $this->assertStringContainsString('Update Test Scores', $html);
        $this->assertStringContainsString('The score date is recorded automatically when saved.', $html);
        $this->assertStringNotContainsString('type="date"', $html);
        $this->assertStringContainsString('name="entries[post-email][token]"', $html);
        $this->assertSame(0, DB::table('results')->count());
    }

    public function test_different_facilitators_are_traced_and_stale_changes_cannot_overwrite_a_newer_marker(): void
    {
        $facilitator = new Admin;
        $facilitator->forceFill(['id' => 9, 'name' => 'First facilitator', 'roles' => ['Facilitator']]);
        $grader = new Admin;
        $grader->forceFill(['id' => 10, 'name' => 'Second grader', 'roles' => ['Grader']]);
        foreach ([9, 10] as $id) {
            DB::table('facilitator_trainings')->insert(['user_id' => $id, 'program_id' => 12, 'training_permissions' => '["view-email-score","update-email-score"]']);
        }
        $marking = app(AssessmentMarkingService::class);
        $definition = $this->definition('post-email');
        $data = $this->payload('post-email', 'offline', 13);
        $data['actor_id'] = 999;
        $data['actor_name'] = 'Forged marker';
        $attempt = $marking->save(Transaction::first(), $definition, 'offline', $data, $facilitator);
        $firstTime = $attempt->scoreChanges()->first()->changed_at;
        $stale = $this->payload('post-email', 'offline', 15);
        $this->travel(3)->minutes();
        $marking->save(Transaction::first(), $definition, 'offline', $this->payload('post-email', 'offline', 12), $grader);
        try {
            $marking->save(Transaction::first(), $definition, 'offline', $stale, $facilitator);
            $this->fail('A stale facilitator form must not overwrite the grader.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }
        $changes = $attempt->scoreChanges()->get();
        $this->assertCount(2, $changes);
        $this->assertSame([9, 10], $changes->pluck('actor_id')->all());
        $this->assertSame(['First facilitator', 'Second grader'], $changes->pluck('actor_name')->all());
        $this->assertSame(['Facilitator', 'Grader'], $changes->pluck('actor_role')->all());
        $this->assertSame('13.00', $changes->last()->previous_score);
        $this->assertSame('12.00', $changes->last()->new_score);
        $this->assertTrue($changes->last()->changed_at->gt($firstTime));
        $this->assertSame(Admin::class, $changes->last()->context['actor_model']);
        $form = $marking->prepare(Transaction::first(), $definition, 'offline');
        $this->assertSame('Second grader', $form['last_change']['actor_name']);
        $this->assertSame('Grader', $form['last_change']['actor_role']);
        $this->actingAs($this->actor(), 'admin');
        $request = Request::create('/admin/assessment-marking/12/34');
        app()->instance('request', $request);
        $html = app(\App\Http\Controllers\AssessmentRecordController::class)->marking($request, 12, 34)->render();
        $this->assertStringContainsString('Last updated by', $html);
        $this->assertStringContainsString('Second grader', $html);
    }

    public function test_staff_impersonation_records_both_effective_marker_and_actual_operator(): void
    {
        \Illuminate\Support\Facades\Schema::create('admins', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('roles');
        });
        DB::table('admins')->insert(['id' => 1, 'name' => 'Actual operator', 'roles' => '["Admin"]']);
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-email-score","update-email-score"]']);
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Impersonated facilitator', 'roles' => ['Facilitator']]);
        $this->withSession(['impersonation' => ['type' => 'staff', 'original_admin_id' => 1, 'target_id' => 9]]);
        $data = $this->payload('post-email', 'offline', 13);
        $data['performed_by'] = ['id' => 999, 'name' => 'Forged operator'];
        $attempt = app(AssessmentMarkingService::class)->save(Transaction::first(), $this->definition('post-email'), 'offline', $data, $actor);
        $change = $attempt->scoreChanges()->first();
        $this->assertSame(9, $change->actor_id);
        $this->assertSame('Impersonated facilitator', $change->actor_name);
        $this->assertSame(1, $change->context['performed_by']['id']);
        $this->assertSame('Actual operator', $change->context['performed_by']['name']);
        $form = app(AssessmentMarkingService::class)->prepare(Transaction::first(), $this->definition('post-email'), 'offline');
        $this->assertSame(1, $form['last_change']['performed_by']['id']);
    }
}
