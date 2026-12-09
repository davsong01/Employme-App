<?php

namespace App\Services\Emails;

use App\Mail\GenericEmail;
use App\Models\Settings;
use App\Services\Emails\EmailContentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class EmailService
{
    /** Send all mail through one content, provider, and delivery path. */
    public function sendEmail(array $data): bool
    {
        set_time_limit(360);

        $transaction = $data['transaction'] ?? null;
        $recipient = $data['recipient'] ?? $data['email'] ?? (($transaction)?->email);
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            \Log::warning('Email delivery skipped because the recipient address is invalid.');
            return false;
        }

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
        $attachments = $this->normalizeAttachments($data['attachments'] ?? []);
        $provider = $this->emailProvider();

        if ($pdf) {
            if ($provider === 'default') {
                $attachments[] = [
                    'data' => $pdf->output(),
                    'filename' => 'E-receipt.pdf',
                    'mime' => 'application/pdf',
                ];
            } else {
                $file = storage_path('app/email-receipts/' . uniqid('', true) . '.pdf');
                if (! is_dir(dirname($file))) {
                    mkdir(dirname($file), 0755, true);
                }
                file_put_contents($file, $pdf->output());
                $attachments[] = [
                    'path' => $file,
                    'filename' => basename($file),
                    'delete_after_send' => true,
                ];
            }
        }

        if ($provider !== 'default') {
            $delivered = $this->sendThroughElastic($recipient, $email['subject'], $email['content'], $attachments, ($data['type'] ?? null) === 'assessment_lifecycle');
            foreach ($attachments as $attachment) {
                if (! empty($attachment['delete_after_send'])) {
                    $this->deleteTemporaryAttachment($attachment['path']);
                }
            }

            return $delivered;
        }

        if (env('ENT') === 'local' && ($data['type'] ?? null) === 'bulk') {
            \Log::info(['email' => ['to' => $recipient, 'subject' => $email['subject'], 'content' => $email['content']]]);
            return true;
        }

        try {

            if (env('ENT') === 'local') {
                \Log::info(['email' => ['to' => $recipient, 'subject' => $email['subject'], 'content' => $email['content']]]);
            }

            $mail = new GenericEmail($email['content'], $email['subject'], $attachments);
            Mail::to($this->recipientForEnvironment($recipient))->send($mail);
            return true;
        } catch (\Throwable $exception) {
            report($exception);
            return false;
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

    private function sendThroughElastic(string $recipient, string $subject, string $content, array $attachments, bool $isTransactional): bool
    {
        if (env('ENT') === 'local') {
            \Log::info(['email' => ['to' => $recipient, 'subject' => $subject, 'content' => $content]]);
            return true;
        }

        try {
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
                    'file_' . ($index + 1),
                    file_get_contents($attachment['path']),
                    $attachment['filename'],
                    ['Content-Type' => $attachment['mime']]
                );
            }

            $response = $request->post('https://api.elasticemail.com/v2/email/send', $fields);
            if (! $response->successful() || $response->json('success') !== true) {
                throw new RuntimeException('Email provider rejected the message.');
            }

            return true;
        } catch (\Throwable $exception) {
            \Log::warning('Email delivery failed through Elastic Email.', [
                'exception_type' => get_class($exception),
            ]);
            return false;
        }
    }

    /** All non-bulk message bodies and subjects are generated here. */
    private function emailContent(array $data): array
    {
        $type = $data['type'] ?? '';

        return match ($type) {
            'bulk' => EmailContentService::bulkContent($data),
            'payment.from.toup', 'balance' => EmailContentService::paymentContent($data),
            'initial' => EmailContentService::initialPaymentContent($data),
            'notify_facilitator' => EmailContentService::facilitatorNotificationContent($data),
            'pop' => EmailContentService::proofOfPaymentContent($data),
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
