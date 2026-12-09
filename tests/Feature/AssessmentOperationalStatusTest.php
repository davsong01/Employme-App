<?php

namespace Tests\Feature;

use App\Services\Assessments\AssessmentNotificationService;
use App\Services\Assessments\AssessmentOperationalStatus;
use App\Services\Assessments\AssessmentProcessMonitor;
use App\Services\Assessments\ParticipantAssessmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\AssessmentDatabaseTestCase;

class AssessmentOperationalStatusTest extends AssessmentDatabaseTestCase
{
    private string $cachePath;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['000003_add_source_key_to_assessment_attempts', '000004_add_participant_assessment_lifecycle', '000005_add_resit_grants_and_outcomes'] as $migration) {
            (require database_path('migrations/2026_12_04_'.$migration.'.php'))->up();
        }
        $this->cachePath = sys_get_temp_dir().'/assessment-operations-test-'.bin2hex(random_bytes(8));
        config(['cache.default' => 'operations_test', 'cache.stores.operations_test' => ['driver' => 'file', 'path' => $this->cachePath]]);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => 'relay.internal', 'port' => 25], 'mail.from.address' => 'training@employme.ng']);
        Cache::forget('assessments.processor.last_completed');
    }

    protected function tearDown(): void
    {
        if (isset($this->cachePath)) {
            \Illuminate\Support\Facades\File::deleteDirectory($this->cachePath);
        }
        parent::tearDown();
    }

    private function completed(): void
    {
        app(AssessmentProcessMonitor::class)->record(['status' => 'completed', 'expired_found' => 0, 'expired_failed' => 0, 'emails_accepted' => 0]);
    }

    private function attempt(): int
    {
        return DB::table('assessment_attempts')->insertGetId([
            'assessment_id' => 1, 'user_id' => 34, 'attempt_number' => 1, 'status' => 'in_progress',
            'deadline_at' => now()->subMinutes(4), 'assessment_snapshot' => '{}',
        ]);
    }

    public function test_status_is_read_only_and_independent_of_deferred_duplicate_review(): void
    {
        $this->completed();
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34]);
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|alter|drop|create)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $report = app(AssessmentOperationalStatus::class)->run();
        $this->assertSame('healthy', $report['status']);
        $this->assertTrue($report['read_only']);
        $this->assertFalse($report['mail']['delivery_verified']);
        $this->assertSame([], $writes);
        $this->assertSame(2, DB::table('program_user')->count());
        Mail::assertNothingSent();
        Http::assertNothingSent();
        $this->artisan('assessments:status', ['--json' => true])->assertSuccessful();
    }

    public function test_missing_stale_and_failed_processor_runs_need_attention(): void
    {
        $status = app(AssessmentOperationalStatus::class);
        $this->assertSame('needs_attention', $status->run()['status']);
        $this->completed();
        $this->assertTrue($status->run()['processor']['recent_completion']);
        $this->travel(4)->minutes();
        $this->assertFalse($status->run()['processor']['recent_completion']);
        app(AssessmentProcessMonitor::class)->record(['status' => 'failed', 'reason' => 'processing_exception']);
        $report = $status->run();
        $this->assertTrue($report['processor']['recent_completion']);
        $this->assertContains('The last recorded processor run reported a failure.', $report['issues']);
        $this->artisan('assessments:status', ['--json' => true])->assertFailed();
    }

    public function test_overdue_attempts_and_retrying_notifications_are_counted_without_processing(): void
    {
        $this->completed();
        $id = $this->attempt();
        DB::table('assessment_notifications')->insert([
            'assessment_attempt_id' => $id, 'event' => 'started', 'recipient' => 'private@example.invalid',
            'payload' => '{"name":"Private participant"}', 'available_at' => now()->addMinute(),
            'last_error' => 'private provider error', 'created_at' => now()->subMinutes(6),
        ]);
        $report = app(AssessmentOperationalStatus::class)->run();
        $this->assertSame('needs_attention', $report['status']);
        $this->assertSame(1, $report['attempts']['past_deadline_over_3_minutes']);
        $this->assertSame(1, $report['notifications']['assessment_notifications']['retrying']);
        $this->assertSame(0, $report['notifications']['assessment_notifications']['due']);
        $this->assertSame(1, $report['notifications']['assessment_notifications']['pending_over_5_minutes']);
        $this->assertStringNotContainsString('private', json_encode($report));
        $this->assertNull(DB::table('assessment_attempts')->value('submitted_at'));
        $this->assertNull(DB::table('assessment_notifications')->value('sent_at'));
    }

    public function test_missing_schema_is_blocked_and_does_not_query_incomplete_tables(): void
    {
        Schema::table('assessment_attempts', fn (Blueprint $t) => $t->dropIndex(['deadline_at']));
        Schema::table('assessment_attempts', fn (Blueprint $t) => $t->dropColumn('deadline_at'));
        $report = app(AssessmentOperationalStatus::class)->run();
        $this->assertSame('blocked', $report['status']);
        $this->assertContains('assessment_attempts.deadline_at', $report['missing_processing_schema']);
        $this->assertNull($report['attempts']);
    }

    public function test_email_and_volatile_cache_problems_are_visible_without_disclosing_credentials(): void
    {
        $this->completed();
        config(['cache.default' => 'array', 'mail.default' => 'array']);
        $this->assertSame('needs_attention', app(AssessmentOperationalStatus::class)->run()['status']);
        Schema::create('settings', fn (Blueprint $t) => $t->string('email_provider'));
        DB::table('settings')->insert(['email_provider' => 'elastic']);
        config(['services.assessment_elastic.key' => null]);
        $this->assertFalse(app(AssessmentOperationalStatus::class)->run()['mail']['configuration_check_passed']);
        config(['services.assessment_elastic.key' => 'secret-do-not-output', 'services.assessment_elastic.from' => 'training@employme.ng']);
        $report = app(AssessmentOperationalStatus::class)->run();
        $this->assertTrue($report['mail']['configuration_check_passed']);
        $this->assertStringNotContainsString('secret-do-not-output', json_encode($report));
    }

    public function test_successful_processor_run_records_a_completion(): void
    {
        $this->artisan('assessments:process')->assertSuccessful();
        $run = app(AssessmentProcessMonitor::class)->latest();
        $this->assertSame('completed', $run['status']);
        $this->assertSame(0, $run['expired_failed']);
        $this->assertSame(0, $run['emails_accepted']);
    }

    public function test_processor_failure_is_recorded_with_a_nonzero_exit(): void
    {
        $this->attempt();
        $this->mock(ParticipantAssessmentService::class, function ($mock) {
            $mock->shouldReceive('ready')->andReturn(true);
            $mock->shouldReceive('expire')->once()->andThrow(new \RuntimeException('private failure'));
        });
        $this->artisan('assessments:process')->assertFailed();
        $run = app(AssessmentProcessMonitor::class)->latest();
        $this->assertSame('failed', $run['status']);
        $this->assertSame(1, $run['expired_found']);
        $this->assertSame(1, $run['expired_failed']);
        $this->assertStringNotContainsString('private failure', json_encode($run));
    }

    public function test_unexpected_delivery_failure_is_recorded_without_exposing_provider_details(): void
    {
        $this->mock(AssessmentNotificationService::class, function ($mock) {
            $mock->shouldReceive('deliver')->once()->andThrow(new \RuntimeException('private API credentials'));
        });
        $this->artisan('assessments:process')->assertFailed();
        $run = app(AssessmentProcessMonitor::class)->latest();
        $this->assertSame('failed', $run['status']);
        $this->assertSame('processing_exception', $run['reason']);
        $this->assertStringNotContainsString('private API', json_encode($run));
    }

    public function test_missing_lifecycle_schema_does_not_report_successful_processing(): void
    {
        Schema::drop('assessment_notifications');
        $this->artisan('assessments:process')->assertFailed();
        $this->assertSame('processing_schema_incomplete', app(AssessmentProcessMonitor::class)->latest()['reason']);
    }
}
