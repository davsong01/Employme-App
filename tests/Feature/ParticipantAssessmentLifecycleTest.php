<?php

namespace Tests\Feature;

use App\Http\Controllers\ParticipantAssessmentController;
use App\Mail\GenericEmail;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentScoreChange;
use App\Models\Program;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\AssessmentNotificationService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use App\Services\Assessments\ParticipantAssessmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AssessmentDatabaseTestCase;

class ParticipantAssessmentLifecycleTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'http://localhost');
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        (require database_path('migrations/2026_12_04_000003_add_source_key_to_assessment_attempts.php'))->up();
        (require database_path('migrations/2026_12_04_000004_add_participant_assessment_lifecycle.php'))->up();
        Schema::table('modules', function (Blueprint $table) {
            $table->integer('time')->default(5);
            $table->boolean('status')->default(true);
            $table->boolean('allow_test_retake')->default(true);
        });
        Schema::table('questions', function (Blueprint $table) {
            foreach (['optionA', 'optionB', 'optionC', 'optionD', 'correct'] as $field) {
                $table->string($field)->nullable();
            }
        });
        Schema::table('results', fn (Blueprint $table) => $table->string('duplicate_key')->nullable()->unique());
        DB::table('programs')->update(['hasmock' => false]);
        DB::table('score_settings')->update(['class_test' => 30]);
        DB::table('questions')->insert([
            ['id' => 61, 'module_id' => 6, 'title' => 'Original question', 'optionA' => 'First', 'optionB' => 'Second', 'optionC' => 'Third', 'optionD' => 'Fourth', 'correct' => 'B'],
            ['id' => 71, 'module_id' => 7, 'title' => 'Explain your answer', 'optionA' => null, 'optionB' => null, 'optionC' => null, 'optionD' => null, 'correct' => null],
        ]);
        Mail::fake();
    }

    private function actor(int $id = 34): User
    {
        $actor = new User;
        $actor->forceFill(['id' => $id, 'name' => 'Participant', 'email' => 'participant@example.com', 'roles' => 'Student']);

        return $actor;
    }

    private function service(): ParticipantAssessmentService
    {
        return app(ParticipantAssessmentService::class);
    }

    private function start(int $module = 6, string $phase = 'post'): AssessmentAttempt
    {
        return $this->service()->start(12, $module, $this->actor(), $phase);
    }

    public function test_preview_is_read_only_and_start_resume_preserve_time_and_notification(): void
    {
        $this->service()->preview(12, 6, $this->actor(), 'post');
        $this->assertSame(0, AssessmentAttempt::count());
        $first = $this->start();
        $this->travel(1)->minutes();
        $resumed = $this->start();
        $this->assertSame($first->id, $resumed->id);
        $this->assertEquals($first->started_at, $resumed->started_at);
        $this->assertEquals($first->deadline_at, $resumed->deadline_at);
        $this->assertSame(1, DB::table('assessment_notifications')->count());
        Mail::assertNothingSent();
    }

    public function test_saved_answers_survive_resume_and_stale_tab_is_rejected(): void
    {
        $attempt = $this->start();
        $saved = $this->service()->saveAnswers($attempt, [61 => 'B'], 0);
        $this->assertSame([61 => 'B'], $this->start()->answers);
        $this->assertSame(1, $saved->answer_revision);
        $this->expectException(ValidationException::class);
        $this->service()->saveAnswers($attempt, [61 => 'A'], 0);
    }

    public function test_submit_is_idempotent_and_marks_against_original_question_snapshot(): void
    {
        $attempt = $this->start();
        DB::table('questions')->where('id', 61)->update(['title' => 'Edited question', 'correct' => 'A']);
        $submitted = $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        $this->assertSame('marked', $submitted->status);
        $this->assertSame('1.00', $submitted->score);
        $this->assertSame('Original question', $submitted->assessment_snapshot['questions'][0]['title']);
        $this->assertSame('participant', $submitted->submission_method);
        $this->travel(1)->minutes();
        $again = $this->service()->saveAnswers($attempt, [61 => 'A'], 0, true);
        $this->assertEquals($submitted->submitted_at, $again->submitted_at);
        $this->assertSame([61 => 'B'], $again->answers);
        $this->assertSame(1, DB::table('results')->count());
        $this->assertSame(2, DB::table('assessment_notifications')->count());
        $this->assertEquals(52, Transaction::first()->training_result->total_score);
        $this->assertSame(1, AssessmentScoreChange::count());
    }

    public function test_expired_submission_ignores_late_answers_and_uses_saved_draft(): void
    {
        $attempt = $this->start();
        $this->service()->saveAnswers($attempt, [61 => 'A'], 0);
        $this->travel(6)->minutes();
        $submitted = $this->service()->saveAnswers($attempt, [61 => 'B'], 1, true);
        $this->assertSame('deadline', $submitted->submission_method);
        $this->assertSame([61 => 'A'], $submitted->answers);
        $this->assertSame('0.00', $submitted->score);
    }

    public function test_background_expiry_submits_even_without_browser_and_can_be_repeated(): void
    {
        $attempt = $this->start();
        $this->travel(6)->minutes();
        $this->artisan('assessments:process')->assertSuccessful();
        $this->artisan('assessments:process')->assertSuccessful();
        $this->assertSame('deadline', $attempt->fresh()->submission_method);
        $this->assertSame(1, DB::table('results')->count());
        Mail::assertSent(GenericEmail::class, 2);
    }

    public function test_certification_is_saved_for_manual_marking_with_timestamps(): void
    {
        $attempt = $this->start(7);
        $submitted = $this->service()->saveAnswers($attempt, [71 => 'My written response'], 0, true);
        $this->assertSame('awaiting_marking', $submitted->status);
        $this->assertNull($submitted->score);
        $this->assertNotNull($submitted->started_at);
        $this->assertNotNull($submitted->submitted_at);
        $catalog = new LegacyAssessmentCatalog;
        $definition = $catalog->definitions(Program::find(12))['post-module-7'];
        $records = $catalog->records(Transaction::first(), $definition);
        $this->assertCount(1, $records);
        $this->assertEquals($submitted->started_at, $records[0]['started_at']);
        $this->assertSame('awaiting marking', $records[0]['status']);
        $source = 'results:'.DB::table('results')->value('id');
        $form = app(AssessmentMarkingService::class)->prepare(Transaction::first(), $definition, $source);
        $this->assertSame(0, $form['revision']);
    }

    public function test_unknown_questions_and_invalid_options_are_rejected(): void
    {
        $attempt = $this->start();
        foreach ([[71 => 'B'], [61 => 'Z']] as $answers) {
            try {
                $this->service()->saveAnswers($attempt, $answers, 0);
                $this->fail('Invalid answer must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('answers', $exception->errors());
            }
        }
        $this->assertSame(0, $attempt->fresh()->answer_revision);
        $this->assertSame(0, DB::table('results')->count());
    }

    public function test_written_word_limit_is_enforced_on_server(): void
    {
        $attempt = $this->start(7);
        $this->expectException(ValidationException::class);
        $this->service()->saveAnswers($attempt, [71 => str_repeat('word ', 501)], 0);
    }

    public function test_other_participant_cannot_access_attempt(): void
    {
        $attempt = $this->start();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->service()->owned($attempt->id, $this->actor(35));
    }

    public function test_inactive_module_and_mismatched_program_are_denied(): void
    {
        DB::table('modules')->where('id', 6)->update(['status' => false]);
        $this->expectException(HttpException::class);
        $this->start();
    }

    public function test_pretests_are_checked_by_required_module_not_row_count(): void
    {
        DB::table('programs')->update(['hasmock' => true]);
        DB::table('mocks')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7]);
        $this->expectException(HttpException::class);
        $this->start();
    }

    public function test_pretest_submission_does_not_change_program_total(): void
    {
        DB::table('programs')->update(['hasmock' => true]);
        $before = Transaction::first()->training_result;
        $attempt = $this->start(6, 'pre');
        $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        $this->assertSame(1, DB::table('mocks')->count());
        $this->assertSame(0, DB::table('results')->count());
        $this->assertEquals($before, Transaction::first()->training_result);
        $this->start(); // Required pre-test now satisfies the post-test gate.
        $this->assertSame(2, AssessmentAttempt::count());
    }

    public function test_written_pretest_uses_existing_mock_columns_and_retains_answer(): void
    {
        DB::table('programs')->update(['hasmock' => true]);
        $before = Transaction::first()->training_result;
        $attempt = $this->start(7, 'pre');
        $submitted = $this->service()->saveAnswers($attempt, [71 => 'Written pre-test answer'], 0, true);
        $this->assertSame('awaiting_marking', $submitted->status);
        $this->assertSame([71 => 'Written pre-test answer'], $submitted->answers);
        $this->assertSame('{"71":"Written pre-test answer"}', DB::table('mocks')->value('certification_test_details'));
        $this->assertEquals($before, Transaction::first()->training_result);
    }

    public function test_read_only_retake_instructions_do_not_delete_previous_scores(): void
    {
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 0, 'class_test_details' => '{"61":"A"}']);
        $this->service()->preview(12, 6, $this->actor(), 'post', true);
        $this->assertSame(1, DB::table('results')->count());
        $this->assertSame(0, DB::table('result_threads')->count());
        $this->assertSame(0, AssessmentAttempt::count());
    }

    public function test_self_repeat_preserves_previous_attempt_and_archives_legacy_row(): void
    {
        $first = $this->start();
        $this->service()->saveAnswers($first, [61 => 'A'], 0, true);
        $second = $this->service()->start(12, 6, $this->actor(), 'post', true);
        $this->assertNotEquals($first->id, $second->id);
        $this->assertSame(1, DB::table('result_threads')->count());
        $this->service()->saveAnswers($second, [61 => 'B'], 0, true);
        $this->assertSame([61 => 'A'], $first->fresh()->answers);
        $this->assertSame('1.00', $second->fresh()->score);
        $this->assertSame(2, AssessmentAttempt::count());
    }

    public function test_start_and_submission_email_delivery_is_repeat_safe(): void
    {
        $attempt = $this->start();
        $notifications = app(AssessmentNotificationService::class);
        $notifications->deliver();
        $notifications->deliver();
        Mail::assertSent(GenericEmail::class, 1);
        $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        $notifications->deliver();
        Mail::assertSent(GenericEmail::class, 2);
    }

    public function test_email_failure_does_not_undo_submission_and_remains_retryable(): void
    {
        Schema::create('settings', fn (Blueprint $table) => $table->string('email_provider'));
        DB::table('settings')->insert(['email_provider' => 'elastic']);
        Http::fake(['api.elasticemail.com/*' => Http::sequence()->push(['success' => false], 503)->push(['success' => false], 503)->push(['success' => true], 200)->push(['success' => true], 200)]);
        $attempt = $this->start();
        $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        $this->assertSame(0, app(AssessmentNotificationService::class)->deliver());
        $this->assertNotNull($attempt->fresh()->submitted_at);
        $this->assertSame(2, DB::table('assessment_notifications')->whereNull('sent_at')->count());
        $this->travel(2)->minutes();
        $this->assertSame(2, app(AssessmentNotificationService::class)->deliver());
    }

    public function test_submission_failure_rolls_back_result_attempt_and_submission_email(): void
    {
        $attempt = $this->start();
        Schema::table('program_user', fn (Blueprint $table) => $table->dropColumn('updated_at'));
        try {
            $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
            $this->fail('Summary update must fail.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('updated_at', $exception->getMessage());
        }
        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertSame(0, DB::table('results')->count());
        $this->assertSame(0, DB::table('assessment_notifications')->where('event', 'submitted')->count());
        $this->assertSame(0, AssessmentScoreChange::count());
    }

    public function test_rendered_assessment_excludes_answer_key_and_receipt_excludes_questions(): void
    {
        $actor = $this->actor();
        $this->actingAs($actor);
        $attempt = $this->start();
        $view = app(ParticipantAssessmentController::class)->show($attempt->id, $this->service());
        $this->assertArrayNotHasKey('correct', $view->getData()['questions'][0]);
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        // Use the regular child view with a minimal layout for isolated rendering.
        $source = file_get_contents(resource_path('views/dashboard/assessments/write.blade.php'));
        $html = \Illuminate\Support\Facades\Blade::render(str_replace("'dashboard.student.trainingsindex'", "'assessment_tests::layout'", $source), array_merge($view->getData(), ['errors' => new \Illuminate\Support\ViewErrorBag]));
        $this->assertStringNotContainsString('"correct":', $html);
        $this->assertStringContainsString('Save answers now', $html);
    }

    public function test_class_history_renders_saved_option_text_and_answer_key_after_bank_edits(): void
    {
        $this->actingAs($this->actor());
        $attempt = $this->start();
        $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        DB::table('questions')->where('id', 61)->update(['title' => 'Changed question', 'optionB' => 'Changed option', 'correct' => 'A']);
        $request = \Illuminate\Http\Request::create('/assessment-records/12/34/post-module-6');
        app()->instance('request', $request);
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $view = app(\App\Http\Controllers\AssessmentRecordController::class)->show($request, 12, 34, 'post-module-6', new LegacyAssessmentCatalog);
        $html = $view->with(['layout' => 'assessment_tests::layout', 'errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $this->assertStringContainsString('data-answer-review="correct"', $html);
        $this->assertStringContainsString('Original question', $html);
        $this->assertStringContainsString('Second', $html);
        $this->assertStringNotContainsString('Changed option', $html);
        $this->assertStringNotContainsString('Record reference:', $html);
        $this->assertStringContainsString('1/1', $html);
        $this->assertSame(1, DB::table('results')->value('class_test_score'));
    }

    public function test_resit_deadline_is_capped_by_authorized_window(): void
    {
        $expiry = now()->addMinutes(2)->startOfSecond();
        DB::table('program_user')->update(['training_result' => json_encode([
            'certification_test_resit_status' => 1, 'certification_test_resit_expiry' => $expiry->toDateTimeString(),
        ])]);
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7,
            'certification_test_details' => '{"71":"Previous"}', 'certification_test_score' => 5, 'redo_test' => 1]);
        $attempt = $this->start(7);
        $this->assertEquals($expiry, $attempt->deadline_at);
        $submitted = $this->service()->saveAnswers($attempt, [71 => 'New response'], 0, true);
        $this->assertSame([71 => 'New response'], $submitted->answers);
        $this->assertSame('New response', json_decode(DB::table('results')->value('certification_test_details'), true)[71]);
        $this->assertEquals(2, Transaction::first()->training_result->certification_test_resit_status);
    }

    public function test_existing_legacy_result_requires_repeat_authorization(): void
    {
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6, 'class_test_score' => 1]);
        $this->expectException(HttpException::class);
        $this->start();
    }

    public function test_payment_restriction_is_enforced_before_attempt_creation(): void
    {
        Schema::table('programs', fn (Blueprint $table) => $table->string('allow_payment_restrictions_for_post_class_tests')->nullable());
        Schema::table('program_user', fn (Blueprint $table) => $table->integer('balance')->default(100));
        DB::table('programs')->update(['allow_payment_restrictions_for_post_class_tests' => 'yes']);
        try {
            $this->start();
            $this->fail('Unpaid participant must not start this restricted test.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertSame(0, DB::table('assessment_notifications')->count());
    }

    public function test_untimed_assessment_has_no_deadline_and_does_not_expire(): void
    {
        DB::table('modules')->where('id', 6)->update(['time' => 0]);
        $attempt = $this->start();
        $this->assertNull($attempt->deadline_at);
        $this->travel(1)->days();
        $this->service()->expire($attempt->id);
        $this->assertNull($attempt->fresh()->submitted_at);
    }

    public function test_module_from_another_program_is_not_accessible(): void
    {
        DB::table('modules')->where('id', 6)->update(['program_id' => 99]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->start();
    }

    public function test_saving_at_exact_deadline_submits_only_previously_saved_answers(): void
    {
        $attempt = $this->start();
        $this->travelTo($attempt->deadline_at);
        $saved = $this->service()->saveAnswers($attempt, [61 => 'B'], 0);
        $this->assertNotNull($saved->submitted_at);
        $this->assertSame('0.00', $saved->score);
        $this->assertEmpty($saved->answers);
    }

    public function test_http_start_save_and_submit_routes_use_the_authenticated_attempt(): void
    {
        $this->withoutMiddleware();
        config()->set('app.url', 'http://localhost');
        $this->actingAs($this->actor());
        $response = $this->post('/assessment-start/6/post?p_id=12');
        $response->assertStatus(302);
        $attempt = AssessmentAttempt::firstOrFail();
        $response->assertRedirect(route('participant.attempt.show', ['attempt' => $attempt->id]));
        $this->postJson('/assessment-attempts/'.$attempt->id.'/answers', ['revision' => 0, 'answers' => ['61' => 'B']])
            ->assertOk()->assertJson(['submitted' => false, 'revision' => 1]);
        $this->postJson('/assessment-attempts/'.$attempt->id.'/submit', ['revision' => 1, 'answers' => ['61' => 'B']])
            ->assertOk()->assertJson(['submitted' => true]);
        $this->assertNotNull($attempt->fresh()->submitted_at);
        Mail::assertSent(GenericEmail::class, 2);
    }

    public function test_added_questions_do_not_change_an_open_attempt_score_denominator(): void
    {
        $attempt = $this->start();
        DB::table('questions')->insert(['module_id' => 6, 'title' => 'Added later', 'correct' => 'A']);
        $submitted = $this->service()->saveAnswers($attempt, [61 => 'B'], 0, true);
        $this->assertSame('1.00', $submitted->score);
        $this->assertEquals(30, Transaction::first()->training_result->class_test_score);
    }

    public function test_start_failure_does_not_record_a_start_email(): void
    {
        DB::table('questions')->where('module_id', 6)->delete();
        try {
            $this->start();
            $this->fail('Empty module must not start.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertSame(0, DB::table('assessment_notifications')->count());
    }

    public function test_legacy_untracked_submit_endpoint_cannot_bypass_deadlines(): void
    {
        $this->withoutMiddleware();
        config()->set('app.url', 'http://localhost');
        $this->actingAs($this->actor());
        $this->post('/tests?p_id=12', ['mod_id' => 6, '61' => 'B'])->assertStatus(409);
        $this->assertSame(0, DB::table('results')->count());
    }

    public function test_class_repeat_with_identical_answers_has_distinct_attempt_and_history(): void
    {
        $first = $this->start();
        $this->service()->saveAnswers($first, [61 => 'A'], 0, true);
        $second = $this->service()->start(12, 6, $this->actor(), 'post', true);
        $this->service()->saveAnswers($second, [61 => 'A'], 0, true);
        $this->assertNotSame($first->fresh()->source_key, $second->fresh()->source_key);
        $catalog = new LegacyAssessmentCatalog;
        $records = $catalog->records(Transaction::first(), $catalog->definitions(Program::find(12))['post-module-6']);
        $this->assertCount(2, $records);
        $this->assertSame(2, $records->filter(fn ($record) => $record['started_at'] !== null)->count());
    }
}
