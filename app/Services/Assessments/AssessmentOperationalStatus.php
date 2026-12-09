<?php

namespace App\Services\Assessments;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only runtime checks. Does not run the processor, grade, repair data or send mail. */
class AssessmentOperationalStatus
{
    public function run(): array
    {
        $missing = [];
        foreach ([
            'assessments' => ['program_id', 'phase', 'category'],
            'assessment_attempts' => ['status', 'deadline_at', 'active_key', 'source_key', 'resit_grant_id', 'legacy_result_id', 'legacy_result_table'],
            'assessment_score_changes' => ['assessment_attempt_id'],
            'assessment_outcomes' => ['assessment_id', 'selected_attempt_id'],
            'assessment_outcome_changes' => ['assessment_outcome_id'],
            'assessment_resit_grants' => ['assessment_id', 'attempt_id', 'consumed_at', 'revoked_at'],
            'assessment_notifications' => ['sent_at', 'available_at', 'reserved_until', 'last_error', 'created_at'],
            'assessment_resit_notifications' => ['sent_at', 'available_at', 'reserved_until', 'last_error', 'created_at'],
        ] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missing[] = $table;

                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missing[] = $table.'.'.$column;
                }
            }
        }
        $issues = [];
        if ($missing) {
            $issues[] = 'Assessment processing schema is incomplete.';
        }
        if (strlen((string) config('services.assessment_cron.token', '')) < 32) {
            $issues[] = 'The assessment cron URL token is missing or shorter than 32 characters.';
        }
        $lastRun = app(AssessmentProcessMonitor::class)->latest();
        $recent = false;
        if ($lastRun && isset($lastRun['finished_at'])) {
            try {
                $time = Carbon::parse($lastRun['finished_at']);
                $recent = $time->betweenIncluded(now()->subMinutes(3), now());
            } catch (\Throwable $exception) {
                // Malformed telemetry must not make a processor look healthy.
            }
        }
        if (! $recent) {
            $issues[] = 'No recent completed processor run is recorded. Verify the configured assessment cron URL.';
        }
        if ($lastRun && ($lastRun['status'] ?? null) !== 'completed') {
            $issues[] = 'The last recorded processor run reported a failure.';
        }
        $cacheStore = config('cache.default');
        $cacheDriver = config('cache.stores.'.$cacheStore.'.driver');
        if (in_array($cacheDriver, ['array', 'null'], true)) {
            $issues[] = 'The configured cache does not persist processor telemetry between requests.';
        }
        $attempts = null;
        $notifications = [];
        if (! $missing) {
            $active = DB::table('assessment_attempts')->where('status', 'in_progress');
            $attempts = [
                'in_progress' => (clone $active)->count(),
                'past_deadline' => (clone $active)->whereNotNull('deadline_at')->where('deadline_at', '<=', now())->count(),
                'past_deadline_over_3_minutes' => (clone $active)->whereNotNull('deadline_at')->where('deadline_at', '<=', now()->subMinutes(3))->count(),
            ];
            if ($attempts['past_deadline_over_3_minutes']) {
                $issues[] = 'Expired attempts have waited more than three minutes for submission.';
            }
            foreach (['assessment_notifications', 'assessment_resit_notifications'] as $table) {
                $pending = DB::table($table)->whereNull('sent_at')->whereNotNull('available_at');
                $notifications[$table] = [
                    'pending' => (clone $pending)->count(),
                    'due' => (clone $pending)->where('available_at', '<=', now())->where(fn ($q) => $q->whereNull('reserved_until')->orWhere('reserved_until', '<=', now()))->count(),
                    'retrying' => (clone $pending)->whereNotNull('last_error')->count(),
                    'pending_over_5_minutes' => (clone $pending)->where('created_at', '<=', now()->subMinutes(5))->count(),
                ];
                if ($notifications[$table]['retrying'] || $notifications[$table]['pending_over_5_minutes']) {
                    $issues[] = $table.' has delayed or retrying messages.';
                }
            }
        }
        $mail = $this->mailConfiguration();
        $issues = array_merge($issues, $mail['issues']);

        return [
            'status' => $missing ? 'blocked' : ($issues ? 'needs_attention' : 'healthy'),
            'read_only' => true, 'checked_at' => now()->toIso8601String(), 'timezone' => config('app.timezone'),
            'missing_processing_schema' => $missing,
            'processor' => ['last_completed_run' => $lastRun, 'recent_completion' => $recent, 'cache_driver' => $cacheDriver],
            'attempts' => $attempts, 'notifications' => $notifications, 'mail' => $mail, 'issues' => $issues,
            'limits' => [
                'A manual processor run also updates telemetry; a recent run does not prove that the cron URL is still configured.',
                'Clearing the application cache removes processor telemetry. It does not remove saved attempts or notification records.',
                'Mail checks validate configuration only. Provider acceptance and inbox delivery must be checked with a controlled account.',
                'This operational check does not replace the assessment data readiness audit.',
            ],
        ];
    }

    private function mailConfiguration(): array
    {
        $provider = Schema::hasColumn('settings', 'email_provider') ? DB::table('settings')->value('email_provider') : 'default';
        $provider = $provider ?: 'default';
        $issues = [];
        $transport = null;
        if ($provider === 'elastic') {
            if (! filled(config('services.assessment_elastic.key'))) {
                $issues[] = 'Assessment Elastic Email API key is missing.';
            }
            if (! filter_var(config('services.assessment_elastic.from'), FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'Assessment Elastic Email sender address is invalid.';
            }
        } elseif ($provider === 'default') {
            $mailer = config('mail.default');
            $options = config('mail.mailers.'.$mailer, []);
            $transport = $options['transport'] ?? null;
            if (! $transport) {
                $issues[] = 'The default mail transport is not configured.';
            } elseif (in_array($transport, ['array', 'log'], true)) {
                $issues[] = 'The default mail transport records messages without delivering them.';
            } elseif ($transport === 'smtp') {
                if (! filled($options['url'] ?? null) && (! filled($options['host'] ?? null) || (int) ($options['port'] ?? 0) < 1)) {
                    $issues[] = 'SMTP host and port (or a transport URL) must be configured.';
                }
                if (filled($options['username'] ?? null) && ! filled($options['password'] ?? null)) {
                    $issues[] = 'SMTP authentication has a username but no password.';
                }
            } else {
                $issues[] = 'Verify the configured mail transport and all fallback transports with a controlled delivery.';
            }
            if (! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'The default mail sender address is invalid.';
            }
        } else {
            $provider = 'unsupported';
            $issues[] = 'The selected email provider is unsupported for assessment notifications.';
        }

        return ['provider' => $provider, 'transport' => $transport, 'configuration_check_passed' => ! $issues, 'delivery_verified' => false, 'issues' => $issues];
    }
}
