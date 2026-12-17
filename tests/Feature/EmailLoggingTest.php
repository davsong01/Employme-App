<?php

namespace Tests\Feature;

use App\Mail\GenericEmail;
use App\Models\EmailLog;
use App\Services\Emails\EmailService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailLoggingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_ENV['ENT'] = $_SERVER['ENT'] = 'production';
        $migration = require database_path('migrations/2026_12_17_000002_create_email_logs_table.php');
        $migration->up();
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('email_provider');
        });
    }

    protected function tearDown(): void
    {
        $_ENV['ENT'] = $_SERVER['ENT'] = 'local';
        Schema::dropIfExists('settings');
        Schema::dropIfExists('email_logs');
        parent::tearDown();
    }

    private function send(array $data = []): bool
    {
        return app(EmailService::class)->sendEmail(array_merge([
            'recipient' => 'participant@example.com',
            'subject' => 'Test email',
        ], $data));
    }

    private function useElastic(): void
    {
        \DB::table('settings')->insert(['email_provider' => 'elastic']);
    }

    public function test_default_mail_is_logged_with_attachment_metadata(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'email-log-');
        file_put_contents($file, 'attachment contents');

        try {
            $this->assertTrue($this->send([
                'priority' => 'high',
                'attachments' => [['filepath' => $file, 'filename' => 'test.txt']],
            ]));

            $log = EmailLog::sole();
            $this->assertSame('sent', $log->status);
            $this->assertSame('default', $log->provider);
            $this->assertSame('high', $log->priority);
            $this->assertSame('participant@example.com', $log->recipient);
            $this->assertSame($log->recipient, $log->delivery_recipient);
            $this->assertSame('Test email', $log->subject);
            $this->assertNotNull($log->sent_at);
            $this->assertNull($log->errors);
            $this->assertSame('test.txt', $log->attachments[0]['filename']);
            $this->assertArrayNotHasKey('data', $log->attachments[0]);
            Mail::assertSent(GenericEmail::class);
        } finally {
            unlink($file);
        }
    }

    public function test_elastic_success_logs_provider_id_and_rendered_content(): void
    {
        $this->useElastic();
        Http::fake(['api.elasticemail.com/*' => Http::response([
            'success' => true,
            'data' => ['transactionid' => 'provider-123'],
        ])]);

        $this->assertTrue($this->send([
            'type' => 'assessment_lifecycle',
            'payload' => ['event' => 'started', 'title' => 'Skills test'],
        ]));

        $log = EmailLog::sole();
        $this->assertSame('elastic', $log->provider);
        $this->assertSame('provider-123', $log->provider_id);
        $this->assertSame('sent', $log->status);
        $this->assertSame('Test started: Skills test', $log->subject);
        $this->assertStringContainsString('Skills test', $log->content);
        Http::assertSent(fn ($request) => $request['isTransactional'] === true);
    }

    public function test_elastic_rejection_is_logged_and_temporary_files_are_removed(): void
    {
        $this->useElastic();
        Http::fake(['api.elasticemail.com/*' => Http::response(['success' => false, 'error' => 'Account quota exceeded'])]);
        $file = tempnam(sys_get_temp_dir(), 'email-log-');
        file_put_contents($file, 'test');

        try {
            $this->assertFalse($this->send(['attachments' => [[
                'filepath' => $file, 'delete_after_send' => true,
            ]]]));
            $log = EmailLog::sole();
            $this->assertSame('failed', $log->status);
            $this->assertSame('Account quota exceeded', $log->errors['message']);
            $this->assertNull($log->sent_at);
            $this->assertFileDoesNotExist($file);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function test_mail_transport_exception_is_logged(): void
    {
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->assertFalse($this->send());
        $log = EmailLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame('SMTP unavailable', $log->errors['message']);
        $this->assertNull($log->sent_at);
    }

    public function test_invalid_recipient_and_missing_attachment_are_logged(): void
    {
        $this->assertFalse($this->send(['recipient' => 'invalid']));
        $this->assertFalse($this->send(['attachments' => ['/missing/email-log-attachment.pdf']]));
        $this->assertSame(2, EmailLog::where('status', 'failed')->count());
        $this->assertSame('The recipient email address is invalid.', EmailLog::first()->errors['message']);
        Mail::assertNothingSent();
    }

    public function test_local_simulation_does_not_claim_a_message_was_sent(): void
    {
        $_ENV['ENT'] = $_SERVER['ENT'] = 'local';
        $this->useElastic();
        $this->assertTrue($this->send());
        $log = EmailLog::sole();
        $this->assertSame('simulated', $log->status);
        $this->assertNull($log->sent_at);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_logging_outage_does_not_prevent_delivery(): void
    {
        Schema::drop('email_logs');
        $this->assertTrue($this->send());
        Mail::assertSent(GenericEmail::class);
    }
    public function test_saved_edits_are_used_for_resend_and_create_a_separate_log(): void
    {
        Mail::fake();
        $log = EmailLog::create([
            'recipient' => 'participant@example.com', 'subject' => 'Original subject',
            'content' => '<p>Original</p>', 'type' => 'assessment_lifecycle',
            'status' => 'sent', 'sent_at' => now(), 'attachments' => [],
        ]);
        $controller = app(\App\Http\Controllers\Admin\EmailLogController::class);
        $request = \Illuminate\Http\Request::create('/', 'PATCH', [
            'subject' => 'Updated subject', 'content' => '<p>Updated content</p>',
        ]);
        $controller->update($request, $log);
        $controller->resend($log->fresh(), app(EmailService::class));
        Mail::assertSent(GenericEmail::class, fn ($mail) => $mail->emailSubject === 'Updated subject'
            && $mail->htmlContent === '<p>Updated content</p>' && $mail->hasTo('participant@example.com'));
        $this->assertSame(2, EmailLog::count());
        $this->assertSame('sent', $log->fresh()->status);
        $resend = EmailLog::latest('id')->first();
        $this->assertSame('sent', $resend->status);
        $this->assertSame('<p>Updated content</p>', $resend->content);
    }

    public function test_resend_is_blocked_when_original_attachment_is_unavailable(): void
    {
        Mail::fake();
        $log = EmailLog::create([
            'recipient' => 'participant@example.com', 'subject' => 'Receipt', 'content' => '<p>Receipt</p>',
            'attachments' => [['filename' => 'E-receipt.pdf', 'mime' => 'application/pdf']],
        ]);
        $controller = app(\App\Http\Controllers\Admin\EmailLogController::class);
        $response = $controller->resend($log, app(EmailService::class));
        $this->assertStringContainsString('attachment', $response->getSession()->get('danger'));
        $this->assertSame(1, EmailLog::count());
        Mail::assertNothingSent();
    }

}
