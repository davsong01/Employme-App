<?php

namespace Tests\Feature;

use App\Http\Controllers\AssessmentGradebookController;
use App\Models\Admin;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentOutcome;
use App\Models\AssessmentResitGrant;
use App\Models\Program;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Assessments\AssessmentGradebookService;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\AssessmentOutcomeService;
use App\Services\Assessments\AssessmentResitService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use App\Services\Assessments\ParticipantAssessmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AssessmentDatabaseTestCase;

class AssessmentResitsGradebookTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'http://localhost');
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        foreach (['000003_add_source_key_to_assessment_attempts', '000004_add_participant_assessment_lifecycle', '000005_add_resit_grants_and_outcomes'] as $file) {
            (require database_path('migrations/2026_12_04_'.$file.'.php'))->up();
        }
        Schema::table('modules', function (Blueprint $table) {
            $table->integer('time')->default(5);
            $table->boolean('status')->default(true);
            $table->boolean('allow_test_retake')->default(true);
        });
        Schema::table('questions', fn (Blueprint $table) => $table->string('correct')->nullable());
        Schema::table('results', fn (Blueprint $table) => $table->string('duplicate_key')->nullable()->unique());
        Schema::table('users', fn (Blueprint $table) => $table->string('email')->nullable());
        DB::table('programs')->update(['hasmock' => false]);
        DB::table('questions')->insert([['id' => 61, 'module_id' => 6, 'title' => 'Class', 'correct' => 'B'], ['id' => 71, 'module_id' => 7, 'title' => 'Certification', 'correct' => null]]);
        DB::table('score_settings')->update(['class_test' => 30]);
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'certification_test_details' => '{"71":"Old answer"}', 'certification_test_score' => 5]);
        Mail::fake();
    }

    private function actor(): Admin
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'name' => 'Administrator', 'roles' => ['Admin']]);

        return $actor;
    }

    private function student(): User
    {
        $actor = new User;
        $actor->forceFill(['id' => 34, 'name' => 'Participant', 'email' => 'participant@example.com', 'roles' => 'Student']);

        return $actor;
    }

    private function definition(string $key = 'post-module-7'): array
    {
        return app(LegacyAssessmentCatalog::class)->definitions(Program::find(12))[$key];
    }

    private function grant(string $key = 'post-module-7'): AssessmentResitGrant
    {
        return app(AssessmentResitService::class)->authorize(Transaction::first(), $this->definition($key), ['reason' => 'Approved repeat assessment', 'expires_at' => now()->addHour()->toDateTimeString()], $this->actor());
    }

    private function repeat(): AssessmentAttempt
    {
        return app(ParticipantAssessmentService::class)->start(12, 7, $this->student(), 'post');
    }

    private function submit(AssessmentAttempt $attempt): AssessmentAttempt
    {
        return app(ParticipantAssessmentService::class)->saveAnswers($attempt, [71 => 'Resit answer'], 0, true);
    }

    private function mark(string $key, string $reference, int $score): AssessmentAttempt
    {
        $service = app(AssessmentMarkingService::class);
        $definition = $this->definition($key);
        $form = $service->prepare(Transaction::first(), $definition, $reference);

        return $service->save(Transaction::first(), $definition, $reference, ['token' => $form['token'], 'score' => $score,
            'feedback' => 'Reviewed', 'reason' => 'Marked assessment', 'completed_on' => now()->toDateString()], $this->actor());
    }

    private function policy(string $policy, ?int $attemptId = null): AssessmentOutcome
    {
        $definition = $this->definition();
        $outcome = AssessmentOutcome::where('assessment_id', $definition['assessment_id'] ?? 0)->where('user_id', 34)->first();

        return app(AssessmentOutcomeService::class)->configure(Transaction::first(), $definition, ['policy' => $policy, 'attempt_id' => $attemptId, 'revision' => $outcome?->revision ?? 0, 'reason' => 'Reviewed score selection'], $this->actor());
    }

    public function test_authorization_preserves_legacy_results_and_records_approver_reason_expiry(): void
    {
        $before = DB::table('results')->first();
        $grant = $this->grant();
        $this->assertEquals($before, DB::table('results')->first());
        $this->assertSame(0, DB::table('result_threads')->count());
        $this->assertSame('Administrator', $grant->authorizer_name);
        $this->assertSame('Approved repeat assessment', $grant->reason);
        $this->assertSame('authorized', $grant->state);
        $this->assertSame('5.00', AssessmentOutcome::first()->selectedAttempt->score);
    }

    public function test_new_resit_uses_specific_grant_and_keeps_previous_score_while_unmarked(): void
    {
        $grant = $this->grant();
        $attempt = $this->repeat();
        $this->assertSame($grant->id, $attempt->resit_grant_id);
        $submitted = $this->submit($attempt);
        $this->assertNotNull($grant->fresh()->consumed_at);
        $this->assertSame('awaiting_marking', $submitted->status);
        $this->assertEquals(5, Transaction::first()->training_result->certification_test_score);
        $marked = $this->mark('post-module-7', 'attempt:'.$attempt->id, 20);
        $this->assertSame('20.00', $marked->score);
        $this->assertEquals(20, Transaction::first()->training_result->certification_test_score);
        $this->assertSame($attempt->id, AssessmentOutcome::first()->selected_attempt_id);
    }

    public function test_highest_rule_counts_older_score_without_overwriting_new_submission(): void
    {
        $this->grant();
        $this->policy('highest');
        $attempt = $this->repeat();
        $this->submit($attempt);
        $this->mark('post-module-7', 'attempt:'.$attempt->id, 3);
        $this->assertEquals(3, DB::table('results')->value('certification_test_score'));
        $this->assertEquals(5, Transaction::first()->training_result->certification_test_score);
        $this->assertNotEquals($attempt->id, AssessmentOutcome::first()->selected_attempt_id);
    }

    public function test_approved_rule_holds_selected_attempt_and_audits_changes(): void
    {
        $this->grant();
        $oldId = AssessmentOutcome::first()->selected_attempt_id;
        $this->policy('approved', $oldId);
        $attempt = $this->repeat();
        $this->submit($attempt);
        $this->mark('post-module-7', 'attempt:'.$attempt->id, 20);
        $this->assertEquals(5, Transaction::first()->training_result->certification_test_score);
        $chosen = $this->policy('approved', $attempt->id);
        $this->assertEquals(20, Transaction::first()->training_result->certification_test_score);
        $this->assertSame($attempt->id, $chosen->selected_attempt_id);
        $change = $chosen->changes()->reorder('revision', 'desc')->first();
        $this->assertSame($oldId, $change->previous_attempt_id);
        $this->assertSame('Administrator', $change->actor_name);
        $this->assertEquals(42, $change->context['new_total']);
    }

    public function test_offline_resit_creates_separate_attempt_and_retains_first_score(): void
    {
        $grant = $this->grant('post-role_play');
        $this->assertSame(1, DB::table('results')->count());
        $this->assertEquals(22, Transaction::first()->training_result->roleplay_test_score);
        $graded = $this->mark('post-role_play', 'offline', 15);
        $this->assertSame($grant->attempt_id, $graded->id);
        $this->assertNotNull($grant->fresh()->consumed_at);
        $this->assertEquals(15, Transaction::first()->training_result->roleplay_test_score);
        $history = app(LegacyAssessmentCatalog::class)->records(Transaction::first(), $this->definition('post-role_play'));
        $this->assertEqualsCanonicalizing(['22.00', '15.00'], $history->pluck('score')->all());
    }

    public function test_revocation_voids_open_attempt_and_never_deletes_answers(): void
    {
        $grant = $this->grant();
        $attempt = $this->repeat();
        app(ParticipantAssessmentService::class)->saveAnswers($attempt, [71 => 'Saved before revocation'], 0);
        app(AssessmentResitService::class)->revoke(Transaction::first(), $this->definition(), $grant->id, 'Authorization withdrawn', $this->actor());
        $this->assertSame('voided', $attempt->fresh()->status);
        $this->assertSame([71 => 'Saved before revocation'], $attempt->fresh()->answers);
        $this->assertSame(1, DB::table('results')->count());
        $this->assertSame('Administrator', $grant->fresh()->revoker_name);
    }

    public function test_expired_authorization_cannot_start_and_appears_in_expired_queue(): void
    {
        $grant = $this->grant();
        $this->travel(2)->hours();
        $this->assertSame('expired', $grant->fresh()->state);
        $query = app(AssessmentGradebookService::class)->query($this->actor(), ['queue' => 'resit_expired']);
        $this->assertSame(1, $query->count());
        $this->expectException(HttpException::class);
        $this->repeat();
    }

    public function test_offline_resit_cannot_be_marked_after_window_expires(): void
    {
        $this->grant('post-role_play');
        $this->travel(2)->hours();
        $this->expectException(HttpException::class);
        $this->mark('post-role_play', 'offline', 15);
    }

    public function test_viewer_cannot_authorize_or_change_score_selection(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Viewer', 'roles' => ['Facilitator']]);
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-certification-score"]']);
        $this->expectException(HttpException::class);
        app(AssessmentResitService::class)->authorize(Transaction::first(), $this->definition(), ['reason' => 'Not permitted', 'expires_at' => now()->addHour()], $actor);
    }

    public function test_pending_zero_is_not_misclassified_as_marked_in_gradebook(): void
    {
        $this->grant();
        $attempt = $this->repeat();
        $this->submit($attempt);
        $book = app(AssessmentGradebookService::class);
        $this->assertSame(1, $book->query($this->actor(), ['queue' => 'awaiting_marking'])->count());
        $entry = $book->state(Transaction::first())['entries']->firstWhere('key', 'post-module-7');
        $this->assertSame('awaiting_marking', $entry['status']);
        $this->assertSame('5.00', $entry['score']);
        $this->mark('post-module-7', 'attempt:'.$attempt->id, 0);
        $this->assertSame(0, $book->query($this->actor(), ['queue' => 'awaiting_marking'])->count());
        $this->assertSame('0.00', $book->state(Transaction::first())['entries']->firstWhere('key', 'post-module-7')['score']);
    }

    public function test_gradebook_includes_enrolled_programs_without_any_results(): void
    {
        DB::table('programs')->insert(['id' => 99, 'p_name' => 'New program']);
        DB::table('program_user')->insert(['user_id' => 34, 'program_id' => 99]);
        $book = app(AssessmentGradebookService::class);
        $this->assertSame(2, $book->query($this->actor())->count());
        $this->assertSame(2, $book->programs($this->actor())->count());
    }

    public function test_gradebook_is_scoped_to_facilitator_assignment_and_visible_categories(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Facilitator', 'roles' => ['Facilitator']]);
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-class-score"]']);
        DB::table('programs')->insert(['id' => 99, 'p_name' => 'Other program']);
        DB::table('program_user')->insert(['user_id' => 34, 'program_id' => 99]);
        $book = new AssessmentGradebookService;
        $this->assertSame(1, $book->query($actor)->count());
        $this->actingAs($actor, 'admin');
        $request = Request::create('/admin/postclassresults');
        app()->instance('request', $request);
        $view = app(AssessmentGradebookController::class)->index($request, $book);
        $row = $view->getData()['users']->first();
        $this->assertFalse($row->can_view_total);
        $this->assertSame(['class_test'], $row->visible_entries->pluck('category')->all());
    }

    public function test_queue_groups_preserve_different_category_permissions_across_programs(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Facilitator', 'roles' => ['Facilitator']]);
        DB::table('programs')->insert(['id' => 99, 'p_name' => 'Other program']);
        DB::table('program_user')->insert(['user_id' => 34, 'program_id' => 99]);
        DB::table('facilitator_trainings')->insert([
            ['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-class-score"]'],
            ['user_id' => 9, 'program_id' => 99, 'training_permissions' => '["view-certification-score"]'],
        ]);
        DB::table('results')->update(['certification_test_score' => 0]);
        DB::table('results')->insert(['program_id' => 99, 'user_id' => 34, 'module_id' => 100, 'certification_test_details' => '{"1":"Answer"}', 'certification_test_score' => 0]);
        $book = new AssessmentGradebookService;
        // The pending certification in program 12 is outside this actor's scope.
        $this->assertSame([99], $book->query($actor, ['queue' => 'awaiting_marking'])->pluck('program_id')->all());
        $this->assertSame(0, $book->query($actor, ['queue' => 'awaiting_marking', 'program_id' => 12])->count());
        DB::table('facilitator_trainings')->where('program_id', 12)->update(['training_permissions' => '["view-certification-score"]']);
        $book = new AssessmentGradebookService;
        $this->assertSame([99, 12], $book->query($actor, ['queue' => 'awaiting_marking'])->pluck('program_id')->all());
    }

    public function test_selection_cannot_approve_another_participants_attempt(): void
    {
        $this->grant();
        $assessmentId = AssessmentOutcome::first()->assessment_id;
        $other = AssessmentAttempt::create(['assessment_id' => $assessmentId, 'user_id' => 35, 'attempt_number' => 1, 'status' => 'marked', 'score' => 30, 'assessment_snapshot' => ['max_score' => 30]]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->policy('approved', $other->id);
    }

    public function test_old_destructive_resit_endpoint_is_retired(): void
    {
        $before = DB::table('results')->first();
        try {
            app(\App\Http\Controllers\Admin\ResultController::class)->destroyClassTests(Request::create('/', 'DELETE'), Transaction::first()->id);
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertEquals($before, DB::table('results')->first());
    }

    public function test_duplicate_grants_and_expired_dates_are_rejected(): void
    {
        $this->grant();
        try {
            $this->grant();
            $this->fail('Duplicate authorization must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame(1, AssessmentResitGrant::count());
        try {
            app(AssessmentResitService::class)->authorize(Transaction::first(), $this->definition(), ['reason' => 'Invalid window', 'expires_at' => now()->subHour()], $this->actor());
            $this->fail('Past expiry must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expires_at', $exception->errors());
        }
    }

    public function test_selection_revision_prevents_stale_approval(): void
    {
        $this->grant();
        $oldRevision = AssessmentOutcome::first()->revision;
        $this->policy('highest');
        $this->expectException(ValidationException::class);
        app(AssessmentOutcomeService::class)->configure(Transaction::first(), $this->definition(), ['policy' => 'approved', 'attempt_id' => null, 'revision' => $oldRevision, 'reason' => 'Stale selection'], $this->actor());
    }

    public function test_awaiting_approval_has_no_counted_score_and_cannot_be_certified(): void
    {
        $this->grant();
        $this->policy('approved');
        $summary = Transaction::first()->training_result;
        $this->assertEquals(0, $summary->certification_test_score);
        $this->assertFalse($summary->assessment_complete);
        $summary->total_score = 100;
        $status = certificationStatusNew($summary, Program::find(12), $this->student());
        $this->assertSame('NOT CERTIFIED', $status->certification_status);
    }

    public function test_highest_class_score_uses_snapshot_proportions_and_preserves_history(): void
    {
        $participant = app(ParticipantAssessmentService::class);
        $first = $participant->start(12, 6, $this->student(), 'post');
        $participant->saveAnswers($first, [61 => 'B'], 0, true);
        $definition = $this->definition('post-module-6');
        $outcome = AssessmentOutcome::where('assessment_id', $definition['assessment_id'])->first();
        app(AssessmentOutcomeService::class)->configure(Transaction::first(), $definition, ['policy' => 'highest', 'revision' => $outcome->revision, 'reason' => 'Highest proportion counts'], $this->actor());
        DB::table('questions')->insert(['id' => 62, 'module_id' => 6, 'title' => 'New question', 'correct' => 'A']);
        $second = $participant->start(12, 6, $this->student(), 'post', true);
        $participant->saveAnswers($second, [61 => 'B', 62 => 'B'], 0, true);
        $this->assertSame($first->id, AssessmentOutcome::where('assessment_id', $definition['assessment_id'])->first()->selected_attempt_id);
        $this->assertEquals(30, Transaction::first()->training_result->class_test_score);
        $this->assertSame(0, DB::table('result_threads')->count());
        $this->assertSame(1, DB::table('results')->where('module_id', 6)->count());
    }

    public function test_gradebook_state_uses_batched_data_without_per_participant_queries(): void
    {
        $this->grant();
        $book = new AssessmentGradebookService;
        $rows = $book->query($this->actor())->get();
        $book->prime($rows);
        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ($rows as $row) {
            $book->state($row);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame([], $queries);
    }

    public function test_gradebook_and_resit_panels_render_with_isolated_layout(): void
    {
        $this->grant();
        $actor = $this->actor();
        $this->actingAs($actor, 'admin');
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $request = Request::create('/admin/assessment-gradebook');
        app()->instance('request', $request);
        $view = app(AssessmentGradebookController::class)->index($request, new AssessmentGradebookService);
        $source = file_get_contents(resource_path('views/dashboard/assessments/gradebook.blade.php'));
        $html = \Illuminate\Support\Facades\Blade::render(str_replace("'dashboard.admin.index'", "'assessment_tests::layout'", $source), $view->getData());
        $this->assertStringContainsString('Assessment gradebook', $html);
        $this->assertStringContainsString('View/Update', $html);
        $this->assertStringContainsString('>History</a>', $html);
        $this->assertStringContainsString('Active resits', $html);
        $view = app(\App\Http\Controllers\AssessmentRecordController::class)->show($request, 12, 34, 'post-module-7', new LegacyAssessmentCatalog);
        $html = $view->with(['layout' => 'assessment_tests::layout', 'errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $this->assertStringContainsString('Authorize resit', $html);
        $this->assertStringNotContainsString('Score counted for this assessment', $html);
        $this->assertStringNotContainsString('Save score selection', $html);
    }

    public function test_certificate_access_and_email_edit_links_use_the_participant_program_enrolment(): void
    {
        Schema::table('program_user', fn (Blueprint $t) => $t->boolean('show_certificate')->default(false));
        DB::table('program_user')->where('program_id', 12)->update(['show_certificate' => 1]);
        DB::table('programs')->insert(['id' => 99, 'p_name' => 'Second program']);
        DB::table('program_user')->insert(['program_id' => 99, 'user_id' => 34, 'show_certificate' => 0]);
        DB::table('users')->where('id', 34)->update(['email' => 'participant@example.invalid']);
        $this->actingAs($this->actor(), 'admin');
        app()->instance('request', $request = Request::create('/admin/assessment-gradebook'));
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $view = app(AssessmentGradebookController::class)->index($request, new AssessmentGradebookService);
        $source = file_get_contents(resource_path('views/dashboard/assessments/gradebook.blade.php'));
        $html = \Illuminate\Support\Facades\Blade::render(str_replace("'dashboard.admin.index'", "'assessment_tests::layout'", $source), $view->getData());
        $this->assertSame(2, substr_count($html, 'Certificate Access:'));
        foreach ($view->getData()['users'] as $row) {
            preg_match('/<tr id="result-row-'.$row->id.'">(.*?)<\/tr>/s', $html, $match);
            $this->assertStringContainsString($row->program_id === 12 ? 'Enabled' : 'Disabled', $match[1]);
            $this->assertStringContainsString('href="'.route('users.edit', 34).'"', $match[1]);
        }
    }

    public function test_history_keeps_all_submissions_without_score_entry_forms(): void
    {
        $this->grant();
        $this->submit($this->repeat());
        $this->actingAs($this->actor(), 'admin');
        view()->addNamespace('assessment_tests', __DIR__.'/../Fixtures/assessments');
        $request = Request::create('/admin/assessment-records/12/34/post-module-7');
        app()->instance('request', $request);
        $view = app(\App\Http\Controllers\AssessmentRecordController::class)->show($request, 12, 34, 'post-module-7', new LegacyAssessmentCatalog);
        $html = $view->with(['layout' => 'assessment_tests::layout', 'errors' => new \Illuminate\Support\ViewErrorBag])->render();
        $this->assertSame(2, substr_count($html, '<article'));
        $this->assertStringContainsString('Submitted answers', $html);
        $this->assertStringContainsString('Score changes', $html);
        $this->assertStringNotContainsString('name="score"', $html);
        $this->assertStringNotContainsString('Save score and history', $html);
    }

    public function test_resit_authorization_email_is_durable_and_not_resent(): void
    {
        DB::table('users')->where('id', 34)->update(['email' => 'participant@example.com']);
        $grant = $this->grant();
        $this->assertSame(1, DB::table('assessment_resit_notifications')->where('resit_grant_id', $grant->id)->count());
        $notifications = app(\App\Services\Assessments\AssessmentNotificationService::class);
        $this->assertSame(1, $notifications->deliverResits());
        $this->assertSame(0, $notifications->deliverResits());
        Mail::assertSent(\App\Mail\GenericEmail::class, fn ($mail) => str_contains($mail->htmlContent, 'resit has been authorized'));
    }

    public function test_revoked_resit_does_not_send_a_late_invitation(): void
    {
        DB::table('users')->where('id', 34)->update(['email' => 'participant@example.com']);
        $grant = $this->grant();
        app(AssessmentResitService::class)->revoke(Transaction::first(), $this->definition(), $grant->id, 'No longer needed', $this->actor());
        $this->assertSame(0, app(\App\Services\Assessments\AssessmentNotificationService::class)->deliverResits());
        Mail::assertNothingSent();
    }

    public function test_staff_without_export_permission_cannot_export_hidden_scores(): void
    {
        $actor = new Admin;
        $actor->forceFill(['id' => 9, 'name' => 'Viewer', 'roles' => ['Facilitator']]);
        DB::table('facilitator_trainings')->insert(['user_id' => 9, 'program_id' => 12, 'training_permissions' => '["view-class-score"]']);
        $this->actingAs($actor, 'admin');
        $request = Request::create('/admin/assessment-gradebook?export=1');
        app()->instance('request', $request);
        $this->expectException(HttpException::class);
        app(AssessmentGradebookController::class)->index($request, new AssessmentGradebookService);
    }

    public function test_http_grant_selection_and_revocation_routes_are_scoped_and_audited(): void
    {
        $this->withoutMiddleware();
        $this->actingAs($this->actor(), 'admin');
        $base = '/admin/assessment-records/12/34/post-module-7';
        $this->post($base.'/resits', ['reason' => 'Approved by staff', 'expires_at' => now()->addHour()->format('Y-m-d H:i:s')])->assertRedirect();
        $grant = AssessmentResitGrant::firstOrFail();
        $this->post($base.'/score-selection', ['policy' => 'highest', 'revision' => AssessmentOutcome::first()->revision, 'reason' => 'Use strongest performance'])->assertRedirect();
        $this->post($base.'/resits/'.$grant->id.'/revoke', ['reason' => 'Participant withdrew request'])->assertRedirect();
        $this->assertNotNull($grant->fresh()->revoked_at);
        $this->assertSame('highest', AssessmentOutcome::first()->policy);
        $this->assertEquals(5, DB::table('results')->value('certification_test_score'));
    }

    public function test_legacy_resit_flags_are_visible_without_being_rewritten(): void
    {
        DB::table('program_user')->update(['training_result' => json_encode(['certification_test_resit_status' => 1, 'certification_test_resit_expiry' => now()->addHour()->toDateTimeString()])]);
        $before = DB::table('program_user')->value('training_result');
        $book = new AssessmentGradebookService;
        $this->assertSame(1, $book->query($this->actor(), ['queue' => 'resit_active'])->count());
        $entry = $book->state(Transaction::first())['entries']->firstWhere('key', 'post-module-7');
        $this->assertSame('legacy_authorized', $entry['resit_state']);
        $this->assertSame(0, AssessmentResitGrant::count());
        $this->assertSame($before, DB::table('program_user')->value('training_result'));
        $this->travel(2)->hours();
        $this->assertSame(1, $book->query($this->actor(), ['queue' => 'resit_expired'])->count());
    }

    public function test_old_attempt_correction_does_not_overwrite_new_result_row(): void
    {
        $this->grant();
        $oldId = AssessmentOutcome::first()->selected_attempt_id;
        $attempt = $this->repeat();
        $this->submit($attempt);
        $this->mark('post-module-7', 'attempt:'.$attempt->id, 20);
        $this->mark('post-module-7', 'attempt:'.$oldId, 8);
        $this->assertEquals(20, DB::table('results')->value('certification_test_score'));
        $this->assertSame('8.00', AssessmentAttempt::find($oldId)->score);
        $this->assertEquals(20, Transaction::first()->training_result->certification_test_score);
    }

    public function test_offline_grant_is_expired_at_its_exact_deadline(): void
    {
        $grant = $this->grant('post-role_play');
        $this->travelTo($grant->expires_at);
        $this->assertSame('expired', $grant->fresh()->state);
        $this->expectException(HttpException::class);
        $this->mark('post-role_play', 'offline', 10);
    }

    public function test_revoked_online_attempt_cannot_be_resumed(): void
    {
        $grant = $this->grant();
        $attempt = $this->repeat();
        app(AssessmentResitService::class)->revoke(Transaction::first(), $this->definition(), $grant->id, 'Revoked by staff', $this->actor());
        $this->expectException(HttpException::class);
        app(ParticipantAssessmentService::class)->owned($attempt->id, $this->student());
    }

    public function test_export_streams_the_filtered_gradebook(): void
    {
        $this->actingAs($this->actor(), 'admin');
        $request = Request::create('/admin/assessment-gradebook?export=1&program_id=12');
        app()->instance('request', $request);
        $response = app(AssessmentGradebookController::class)->index($request, new AssessmentGradebookService);
        ob_start();
        try {
            $response->sendContent();
            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $this->assertStringStartsWith('PK', $content);
        $this->assertStringContainsString('Assessment gradebook.xlsx', $response->headers->get('Content-Disposition'));
    }

    public function test_highest_proportion_cannot_reduce_weighted_class_component(): void
    {
        DB::table('modules')->insert(['id' => 8, 'program_id' => 12, 'title' => 'Second class module', 'type' => 0]);
        for ($id = 81; $id <= 90; $id++) {
            DB::table('questions')->insert(['id' => $id, 'module_id' => 8, 'title' => 'Other question', 'correct' => 'B']);
        }
        DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 8, 'class_test_details' => '{}', 'class_test_score' => 0]);
        $participant = app(ParticipantAssessmentService::class);
        $first = $participant->start(12, 6, $this->student(), 'post');
        $participant->saveAnswers($first, [61 => 'B'], 0, true);
        for ($id = 101; $id <= 109; $id++) {
            DB::table('questions')->insert(['id' => $id, 'module_id' => 6, 'title' => 'Added later', 'correct' => 'B']);
        }
        $second = $participant->start(12, 6, $this->student(), 'post', true);
        $answers = [61 => 'B'];
        for ($id = 101; $id <= 107; $id++) {
            $answers[$id] = 'B';
        }
        $participant->saveAnswers($second, $answers, 0, true);
        $latest = Transaction::first()->training_result->class_test_score;
        $definition = $this->definition('post-module-6');
        $outcome = AssessmentOutcome::where('assessment_id', $definition['assessment_id'])->first();
        app(AssessmentOutcomeService::class)->configure(Transaction::first(), $definition, ['policy' => 'highest', 'revision' => $outcome->revision, 'reason' => 'Count strongest proportion'], $this->actor());
        $this->assertGreaterThanOrEqual($latest, Transaction::first()->training_result->class_test_score);
        $this->assertSame($first->id, $outcome->fresh()->selected_attempt_id);
    }
}
