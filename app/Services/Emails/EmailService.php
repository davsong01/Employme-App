<?php

namespace App\Services\Emails;

use App\Mail\GenericEmail;
use App\Models\EmailLog;
use App\Models\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class EmailService
{
    /** Send all mail through one content, provider, and delivery path. */
    public function sendEmail(array $data, bool $recordLog = true): bool
    {
        set_time_limit(360);

        $transaction = $data['transaction'] ?? null;
        $recipient = $data['recipient'] ?? $data['email'] ?? ($transaction?->email);
        $log = new EmailLog([
            'recipient' => $recipient,
            'subject' => $data['subject'] ?? null,
            'type' => $data['type'] ?? null,
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'pending',
            'attachments' => [],
        ]);
        $attachments = [];
        $this->persistLog($log, $recordLog);

        try {
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The recipient email address is invalid.');
            }

            $provider = $this->emailProvider();
            $log->provider = $provider;
            $log->delivery_recipient = $provider === 'default'
                ? $this->recipientForEnvironment($recipient)
                : $recipient;

            $pdf = $data['pdf'] ?? null;
            unset($data['pdf']);

            if ($pdf === null && ! empty($transaction?->invoice_id)) {
                $pdf = Pdf::loadView('emails.printreceipt', compact('transaction'));
            }

            if (($data['type'] ?? null) === 'pop' && empty($data['attachments']) && ! empty($data['pop'])) {
                $data['attachments'] = [[
                    'filepath' => $data['pop'],
                    'filename' => $data['realfilename'] ?? basename($data['pop']),
                ]];
            }

            $email = $this->emailContent($data);
            $log->subject = $email['subject'];
            $log->content = $email['content'];
            $attachments = $this->normalizeAttachments($data['attachments'] ?? []);

            if ($pdf) {
                if ($provider === 'default') {
                    $attachments[] = [
                        'data' => $pdf->output(),
                        'filename' => 'E-receipt.pdf',
                        'mime' => 'application/pdf',
                    ];
                } else {
                    $file = storage_path('app/email-receipts/'.uniqid('', true).'.pdf');
                    if (! is_dir(dirname($file))) {
                        mkdir(dirname($file), 0755, true);
                    }
                    $attachments[] = [
                        'path' => $file,
                        'filename' => basename($file),
                        'mime' => 'application/pdf',
                        'delete_after_send' => true,
                    ];
                    file_put_contents($file, $pdf->output());
                }
            }

            // Keep attachment metadata, never binary PDF/file contents.
            $log->attachments = array_map(function (array $attachment): array {
                unset($attachment['data']);

                return $attachment;
            }, $attachments);
            $this->persistLog($log, $recordLog);

            if ($provider !== 'default') {
                if (env('ENT') === 'local') {
                    \Log::info(['email' => ['to' => $recipient, ...$email]]);
                    $log->status = 'simulated';

                    return true;
                }
                $log->provider_id = $this->sendThroughElastic($recipient, $email['subject'], $email['content'], $attachments, ($data['type'] ?? null) === 'assessment_lifecycle');
            } else {
                if (env('ENT') === 'local') {
                    \Log::info(['email' => ['to' => $recipient, ...$email]]);
                    if (($data['type'] ?? null) === 'bulk') {
                        $log->status = 'simulated';

                        return true;
                    }
                }

                $mail = new GenericEmail($email['content'], $email['subject'], $attachments);
                $message = Mail::to($log->delivery_recipient)->send($mail);
                $log->provider_id = $message?->getMessageId();
            }

            $log->status = 'sent';
            $log->sent_at = now();

            return true;
        } catch (\Throwable $exception) {
            $log->status = 'failed';
            $log->errors = [
                'type' => get_class($exception),
                'message' => $exception->getMessage(),
            ];
            report($exception);

            return false;
        } finally {
            $this->persistLog($log, $recordLog);
            foreach ($attachments as $attachment) {
                if (! empty($attachment['delete_after_send'])) {
                    $this->deleteTemporaryAttachment($attachment['path']);
                }
            }
        }
    }

    /** A logging outage must not interrupt email delivery or trigger a retry. */
    private function persistLog(EmailLog $log, bool $recordLog): void
    {
        if (! $recordLog) {
            return;
        }
        try {
            $log->save();
        } catch (\Throwable $exception) {
            \Log::warning('Could not persist the email delivery log.', [
                'exception_type' => get_class($exception),
            ]);
        }
    }

    private function emailProvider(): string
    {
        return Schema::hasTable('settings') ? (Settings::value('email_provider') ?? 'default') : 'default';
    }

    private function recipientForEnvironment(string $recipient): string
    {
        return env('ENT') === 'local'
            ? env('MAIL_LOCAL_RECIPIENT', 'davsong16@gmail.com')
            : $recipient;
    }

    private function normalizeAttachments(array $attachments): array
    {
        if (isset($attachments['filepath'])) {
            $attachments = [$attachments];
        }

        $normalized = [];
        foreach ($attachments as $attachment) {
            if (is_string($attachment) && $attachment !== '') {
                $attachment = ['filepath' => $attachment];
            }

            if (! is_array($attachment)) {
                continue;
            }

            $path = $attachment['path'] ?? $attachment['filepath'] ?? null;
            if (! $path) {
                continue;
            }
            if (! is_file($path)) {
                $path = public_path($path);
            }
            if (! is_file($path)) {
                throw new RuntimeException('An email attachment could not be found.');
            }

            $mime = $attachment['mime'] ?? null;
            $normalized[] = [
                'path' => $path,
                'filename' => $attachment['filename'] ?? basename($path),
                'mime' => $mime ?: (mime_content_type($path) ?: 'application/octet-stream'),
                'delete_after_send' => $attachment['delete_after_send'] ?? false,
            ];
        }

        return $normalized;
    }

    private function sendThroughElastic(string $recipient, string $subject, string $content, array $attachments, bool $isTransactional): ?string
    {
        $fields = [
            'from' => config('services.assessment_elastic.from', 'training.employme@gmail.com'),
            'fromName' => config('app.name'),
            'apikey' => config('services.assessment_elastic.key'),
            'subject' => $subject,
            'to' => $recipient,
            'bodyHtml' => $content,
            'isTransactional' => $isTransactional,
        ];

        $request = Http::timeout(30);
        foreach ($attachments as $index => $attachment) {
            $request = $request->attach(
                'file_'.($index + 1),
                file_get_contents($attachment['path']),
                $attachment['filename'],
                ['Content-Type' => $attachment['mime']]
            );
        }

        $response = $request->post('https://api.elasticemail.com/v2/email/send', $fields);
        if (! $response->successful() || $response->json('success') !== true) {
            $error = $response->json('error') ?: 'Email provider rejected the message.';
            throw new RuntimeException(is_string($error) ? $error : json_encode($error));
        }

        return $response->json('data.transactionid') ?? $response->json('data.messageid');
    }

    /** All non-bulk message bodies and subjects are generated here. */
    private function emailContent(array $data): array
    {
        $type = $data['type'] ?? '';

        return match ($type) {
            'email_log_resend' => ['subject' => $data['subject'], 'content' => $data['content']],
            'bulk' => EmailContentService::bulkContent($data),
            'payment.from.toup', 'balance' => EmailContentService::paymentContent($data),
            'initial' => EmailContentService::initialPaymentContent($data),
            'notify_facilitator' => EmailContentService::facilitatorNotificationContent($data),
            'pop' => EmailContentService::proofOfPaymentContent($data),
            'certificate_payment_proof' => EmailContentService::certificatePaymentProofContent($data),
            'certificate_payment_proof_rejected' => EmailContentService::certificatePaymentProofRejectedContent($data),
            'certificate_payment_proof_approved' => EmailContentService::certificatePaymentProofApprovedContent($data),
            'manual.wallet.topup' => EmailContentService::manualWalletTopupContent($data),
            'password_recovery' => EmailContentService::passwordRecoveryContent($data),
            'system_error_digest' => EmailContentService::systemErrorDigestContent($data),
            'assessment_lifecycle' => EmailContentService::assessmentLifecycleContent($data['payload'] ?? []),
            default => ['subject' => $data['subject'] ?? '', 'content' => ''],
        };
    }

    private function deleteTemporaryAttachment(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
