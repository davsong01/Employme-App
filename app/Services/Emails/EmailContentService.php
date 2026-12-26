<?php 

namespace App\Services\Emails;

use Carbon\Carbon;

class EmailContentService
{
    public static function formatEmailDate($value): string
    {
        if (! ($value instanceof \DateTimeInterface) && (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}(?:$|[T ])/', $value))) {
            return 'Not recorded';
        }
        try {
            $date = Carbon::parse($value, config('app.timezone'));
            if (is_string($value) && $date->format('Y-m-d') !== substr($value, 0, 10)) {
                return 'Not recorded';
            }

            return $date->timezone(config('app.timezone'))->format('d M Y, h:i A');
        } catch (\Carbon\Exceptions\InvalidFormatException $exception) {
            return 'Not recorded';
        }
    }

    public static function assessmentLifecycleContent(array $payload): array
    {
        $event = $payload['event'] ?? '';
        $title = e($payload['title'] ?? 'assessment');
        $program = e($payload['program'] ?? 'your program');
        $name = e($payload['name'] ?? 'Participant');
        $reference = e($payload['reference'] ?? '');
        $subject = $event === 'resit_revoked'
            ? 'Resit authorization cancelled: ' . ($payload['title'] ?? 'assessment')
            : ($event === 'resit_authorized'
            ? 'Resit authorized: ' . ($payload['title'] ?? 'assessment')
            : (($event === 'started' ? 'Test started: ' : 'Test submission confirmed: ') . ($payload['title'] ?? 'assessment')));

        if ($event === 'resit_revoked') {
            $timestamp = e(self::formatEmailDate($payload['timestamp'] ?? null));
            $content = "<p>Dear {$name},</p><p>Your resit authorization for <strong>{$title}</strong> in {$program} was cancelled on <strong>{$timestamp}</strong>.</p>";
            if (! empty($payload['reason'])) {
                $content .= '<p><strong>Reason:</strong> ' . e($payload['reason']) . '</p>';
            }
            $content .= '<p>Any saved answers and previous submissions remain in your assessment history.</p>';

            return compact('subject', 'content');
        }

        if ($event === 'resit_authorized') {
            $deadline = self::formatEmailDate($payload['deadline'] ?? null);
            $content = "<p>Dear {$name},</p><p>Your resit has been authorized for <strong>{$title}</strong> in {$program}.</p>";
            $content .= '<p>Please complete the assessment on or before: <strong>' . e($deadline) . '</strong>.</p>';
            $content .= "<p>Your previous attempts and marks remain in History.</p>";
            return compact('subject', 'content');
        }

        $phase = e($payload['phase'] ?? 'post');
        $timestamp = e(self::formatEmailDate($payload['timestamp'] ?? null));
        $url = e($payload['url'] ?? config('app.url'));
        $content = "<p>Dear {$name},</p><p>Your <strong>{$phase}-test</strong>, {$title}, for {$program} ";
        $content .= ($event === 'started' ? 'started' : 'was submitted successfully') . " on <strong>{$timestamp}</strong>.</p>";

        if ($event === 'started') {
            $content .= '<p>Your answers save as you work. Check the save indicator before leaving the assessment.</p>';
            $content .= '<p><a href="' . $url . '">Continue your test</a></p>';
            if (! empty($payload['deadline'])) {
                $content .= '<p>Complete the assessment by <strong>' . e(self::formatEmailDate($payload['deadline'])) . '</strong>.</p>';
            }
        } else {
            $methodMessage = ($payload['method'] ?? '') === 'deadline' ? ' The server submitted your saved answers when your time expired.' : '';
            $content .= '<p>Your submission has been saved.' . e($methodMessage) . '</p>';
            $content .= '<p>Attempt reference: ' . $reference . '</p><p><a href="' . $url . '">View your submission</a></p>';
        }

        return compact('subject', 'content');
    }

    public static function paymentContent(array $data): array
    {
        $name = e($data['name'] ?? 'Participant');
        $training = e($data['programName'] ?? '');
        $symbol = e($data['currency_symbol'] ?? '₦');
        $amount = number_format((float) ($data['amount'] ?? 0));
        $abbreviation = ! empty($data['programAbbr']) ? ' (' . e($data['programAbbr']) . ')' : '';
        $method = $data['t_type'] ?? $data['bank'] ?? null;
        $methodText = $method ? ' via ' . e($method) : '';
        $isBalance = ($data['type'] ?? '') === 'balance';
        $subject = $isBalance ? 'Balance payment received' : 'E - Receipt';
        $content = "<p>Dear {$name},</p><p>Your " . ($isBalance ? 'balance payment' : 'payment') . " of {$symbol}{$amount} for {$training}{$abbreviation}{$methodText} has been received.</p>";
        if ($isBalance) {
            $content .= '<p>You can now access all sections of your portal. Your receipt is attached.</p>';
        }
        $content .= '<p><a href="' . e(config('app.url') . '/login') . '">Log in to your portal</a></p>';

        return compact('subject', 'content');
    }

    public static function initialPaymentContent(array $data): array
    {
        $name = e($data['name'] ?? 'Participant');
        $training = e($data['programName'] ?? '');
        $abbr = e($data['programAbbr'] ?? '');
        $email = e($data['email'] ?? '');
        $symbol = e($data['currency_symbol'] ?? '₦');
        $amount = number_format((float) ($data['amount'] ?? 0));
        $message = e($data['message'] ?? 'payment');
        $method = e($data['t_type'] ?? '');
        $subject = 'E - Receipt';
        $content = "<p>Dear {$name},</p><p>Your {$message} of {$symbol}{$amount} for {$training} ({$abbr}) via {$method} has been received.</p>";
        $content .= '<p><strong>Note:</strong> Your E-receipt and any available booking or feedback forms are attached. Print and bring them to the training center where applicable.</p>';
        $content .= '<p>Your portal lets you view and download study materials and payment history.</p>';
        $content .= "<p>Username: {$email}<br>Password: 12345 <small>(Use your existing password if you are a returning participant.)</small></p>";
        $content .= '<p><a href="' . e(config('app.url') . '/login') . '">Log in to your portal</a></p>';

        return compact('subject', 'content');
    }

    public static function facilitatorNotificationContent(array $data): array
    {
        $subject = 'Notification to facilitate';
        $content = '<p>Dear ' . e($data['name'] ?? 'Facilitator') . ',</p>';
        $content .= '<p>You have been selected as a facilitator for <strong>' . e($data['program_name'] ?? '') . '</strong>.</p>';
        $content .= '<p><strong>Participant:</strong> ' . e($data['student_name'] ?? '') . '<br><strong>Email:</strong> ' . e($data['student_email'] ?? '') . '<br><strong>Phone:</strong> ' . e($data['student_phone'] ?? $data['studenphone'] ?? '') . '<br><strong>Training:</strong> ' . e($data['program_name'] ?? '') . '<br><strong>Date:</strong> ' . e($data['date'] ?? '') . '</p>';
        $content .= '<p><a href="' . e(config('app.url')) . '">Log in to manage your students</a></p>';

        return compact('subject', 'content');
    }

    public static function proofOfPaymentContent(array $data): array
    {
        $record = $data['record'] ?? null;
        $name = e(data_get($record, 'name', 'N/A'));
        $subject = $name . ' Has Uploaded Proof of Payment';
        $content = '<p>Dear Admin,</p><p>A proof of payment has been uploaded.</p>';
        $content .= '<p><strong>Name:</strong> ' . $name . '<br><strong>Email:</strong> ' . e(data_get($record, 'email')) . '<br><strong>Phone:</strong> ' . e(data_get($record, 'phone')) . '<br><strong>Bank:</strong> ' . e(data_get($record, 'bank')) . '<br><strong>Amount:</strong> ' . number_format((float) data_get($record, 'amount', 0)) . '<br><strong>Training:</strong> ' . e(data_get($record, 'training')) . '<br><strong>Date:</strong> ' . e(data_get($record, 'date')) . '</p>';
        if (! empty($data['location'])) $content .= '<p><strong>Location:</strong> ' . e($data['location']) . '</p>';
        if (! empty($data['training_mode'])) $content .= '<p><strong>Training mode:</strong> ' . e($data['training_mode']) . '</p>';
        $content .= '<p><a href="' . e(config('app.url') . '/login') . '">Log in to confirm participant</a></p>';

        return compact('subject', 'content');
    }

    public static function certificatePaymentProofContent(array $data): array
    {
        $participant = $data['participant'] ?? null;
        $program = $data['program'] ?? null;
        $proof = $data['proof'] ?? null;
        $name = e(data_get($participant, 'name', 'Participant'));
        $programName = e(data_get($program, 'p_name', 'Program'));
        $email = e(data_get($participant, 'email', ''));
        $subject = 'Certificate payment proof submitted — ' . html_entity_decode($programName);
        $content = '<p>Dear Admin,</p><p>A participant has submitted proof of payment for a monetized certificate.</p>';
        $content .= '<p><strong>Participant:</strong> ' . $name . '<br><strong>Email:</strong> ' . $email . '<br><strong>Program:</strong> ' . $programName . '<br><strong>Certificate fee:</strong> ' . number_format((float) data_get($proof, 'amount', 0), 2) . '<br><strong>Submitted:</strong> ' . e(data_get($proof, 'created_at')?->format('d M Y, h:i A') ?? now()->format('d M Y, h:i A')) . '</p>';
        $certificate = $data['certificate'] ?? null;
        $certificateExists = $certificate !== null;
        $certificateNumber = data_get($certificate, 'certificate_number') ?: 'Not assigned';
        $participantAccess = !empty($data['participant_certificate_access']) ? 'Enabled' : 'Disabled';
        $trainingStatus = $data['training_certificate_status'] ?? 'Unknown';
        $content .= '<p><strong>Certificate record:</strong> ' . ($certificateExists ? 'Exists' : 'Not generated') . '<br><strong>Certificate number:</strong> ' . e($certificateNumber) . '<br><strong>Participant certificate access:</strong> ' . e($participantAccess) . '<br><strong>Training certificate status:</strong> ' . e($trainingStatus) . '</p>';
        $content .= '<p><a href="' . e($data['review_url'] ?? config('app.url')) . '">Review certificate payment proof</a></p>';

        return compact('subject', 'content');
    }

    public static function certificatePaymentProofRejectedContent(array $data): array
    {
        $programName = e(data_get($data, 'program.p_name', 'your program'));
        $adminNote = trim((string) ($data['admin_note'] ?? ''));
        $subject = 'Certificate payment proof needs to be uploaded again';
        $content = '<p>Hello ' . e(data_get($data, 'participant.name', 'Participant')) . ',</p>';
        $content .= '<p>Your certificate payment proof for <strong>' . $programName . '</strong> was not approved. Please upload a new proof so the payment can be reviewed again.</p>';
        if ($adminNote !== '') {
            $content .= '<p><strong>Admin note:</strong> ' . nl2br(e($adminNote)) . '</p>';
        }
        $content .= '<p><a href="' . e($data['resubmit_url'] ?? config('app.url')) . '">Upload another proof of payment</a></p>';
        $content .= '<p>Your program access is unchanged while you submit a replacement proof.</p>';

        return compact('subject', 'content');
    }

    public static function certificatePaymentProofApprovedContent(array $data): array
    {
        $participantName = e(data_get($data, 'participant.name', 'Participant'));
        $programName = e(data_get($data, 'program.p_name', 'your program'));
        $subject = 'Certificate payment approved';
        $content = '<p>Hello ' . $participantName . ',</p>';
        $content .= '<p>Your certificate payment proof for <strong>' . $programName . '</strong> has been approved.</p>';
        $content .= '<p>Your certificate payment is confirmed and certificate access has been enabled.</p>';
        if (! empty($data['membership_application_url'])) {
            $content .= '<p>Your program also includes a WAACSP membership application. <a href="' . e($data['membership_application_url']) . '">Continue to your WAACSP membership application</a>.</p>';
        }
        $content .= '<p>Thank you.</p>';

        return compact('subject', 'content');
    }

    public static function manualWalletTopupContent(array $data): array
    {
        $subject = 'Account top up proof of manual payment uploaded';
        $currency = e(\App\Models\Settings::value('DEFAULT_CURRENCY') ?? '₦');
        $content = '<p>Dear Admin,</p><p>A proof of manual account top up has been uploaded.</p>';
        $content .= '<p><strong>Name:</strong> ' . e($data['name'] ?? '') . '<br><strong>Email:</strong> ' . e($data['participant_email'] ?? '') . '<br><strong>Amount:</strong> ' . $currency . number_format((float) ($data['amount'] ?? 0)) . '<br><strong>Date uploaded:</strong> ' . now()->format('d M Y, h:i A') . '</p>';
        $content .= '<p><a href="' . e(config('app.url') . '/payment-history') . '">Log in to confirm payment</a></p>';

        return compact('subject', 'content');
    }

    public static function passwordRecoveryContent(array $data): array
    {
        $subject = 'You have requested a Password Recovery Link';
        $content = '<p>Hello ' . e($data['name'] ?? 'Participant') . ',</p><p>Please use the link below to reset your password. If you did not request this, contact support.</p>';
        $content .= '<p><a href="' . e($data['reset_link'] ?? '') . '">Reset password</a></p><p>Warm regards,<br>' . e(config('app.name')) . '</p>';

        return compact('subject', 'content');
    }

    public static function systemErrorDigestContent(array $data): array
    {
        $subject = 'Employme Portal - Recurring System Errors Detected';
        $content = '<p>The following recurring errors were detected in the <strong>Employme Portal</strong>:</p><ol>';
        foreach (($data['errors'] ?? []) as $error) {
            $content .= '<li>Error: <strong>' . e(data_get($error, 'message', '')) . '</strong> — Occurrences: ' . e(data_get($error, 'total', '')) . '</li>';
        }
        $content .= '</ol><p>Please investigate these issues.</p>';

        return compact('subject', 'content');
    }

    public static function bulkContent(array $data): array
    {
        return ['subject' => $data['subject'] ?? '', 'content' => $data['content'] ?? ''];
    }
}
