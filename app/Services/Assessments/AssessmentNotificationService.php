<?php

namespace App\Services\Assessments;

use App\Models\AssessmentAttempt;
use App\Services\Emails\EmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Durable outbox: assessment transactions never depend on an email provider being available. */
class AssessmentNotificationService
{
    public function enabled(int $programId, string $event): bool
    {
        $global = Schema::hasTable('settings') ? \App\Models\Settings::first()?->assessment_email_settings : null;
        $program = \App\Models\Program::withTrashed()->find($programId)?->assessment_email_settings;

        return (bool) ($global[$event] ?? true) && (bool) ($program[$event] ?? true);
    }

    public function record(AssessmentAttempt $attempt, string $event): void
    {
        $snapshot = $attempt->assessment_snapshot;
        if (! $this->enabled((int) $snapshot['program_id'], $event)) {
            return;
        }
        DB::table('assessment_notifications')->insertOrIgnore([
            'assessment_attempt_id' => $attempt->id, 'event' => $event,
            'recipient' => $snapshot['recipient'] ?? null,
            'payload' => json_encode([
                'name' => $snapshot['participant_name'], 'title' => $snapshot['title'], 'program' => $snapshot['program_name'],
                'phase' => $snapshot['phase'], 'reference' => $attempt->id, 'event' => $event,
                'timestamp' => ($event === 'started' ? $attempt->started_at : $attempt->submitted_at)?->toIso8601String(),
                'deadline' => $attempt->deadline_at?->toIso8601String(), 'method' => $attempt->submission_method,
                'url' => url('/assessment-attempts/'.$attempt->id),
            ]),
            'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function deliver(int $limit = 50, ?int $attemptId = null): int
    {
        return $this->deliverTable('assessment_notifications', $limit, $attemptId);
    }

    private function deliverTable(string $table, int $limit, ?int $attemptId = null): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }
        $ids = DB::table($table)->whereNull('sent_at')->where('available_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('reserved_until')->orWhere('reserved_until', '<=', now()))
            ->when($attemptId, fn ($query) => $query->where('assessment_attempt_id', $attemptId))->orderBy('id')->limit($limit)->pluck('id');
        $sent = 0;
        foreach ($ids as $id) {
            $notification = DB::transaction(function () use ($id, $table) {
                $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();
                if (! $row || $row->sent_at || ($row->available_at && now()->lt($row->available_at)) || ($row->reserved_until && now()->lt($row->reserved_until))) {
                    return null;
                }
                DB::table($table)->where('id', $id)->update([
                    'reserved_until' => now()->addMinutes(5), 'delivery_attempts' => $row->delivery_attempts + 1,
                ]);

                return $row;
            });
            if (! $notification) {
                continue;
            }
            try {
                $attempt = AssessmentAttempt::find($notification->assessment_attempt_id);
                if ($attempt && ! $this->enabled((int) $attempt->assessment_snapshot['program_id'], $notification->event)) {
                    DB::table($table)->where('id', $id)->delete();
                    continue;
                }
                $payload = json_decode($notification->payload, true) ?: [];
                if (! filter_var($notification->recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Invalid recipient address.');
                }
                $delivered = app(EmailService::class)->sendEmail([
                    'type' => 'assessment_lifecycle',
                    'recipient' => $notification->recipient,
                    'payload' => $payload,
                ]);
                if (! $delivered) {
                    throw new RuntimeException('Email delivery failed.');
                }
                DB::table($table)->where('id', $id)->update(['sent_at' => now(), 'reserved_until' => null, 'last_error' => null, 'updated_at' => now()]);
                $sent++;
            } catch (\Throwable $exception) {
                DB::table($table)->where('id', $id)->update([
                    'reserved_until' => null, 'available_at' => now()->addSeconds(min(3600, 60 * (2 ** min(6, $notification->delivery_attempts)))),
                    'last_error' => 'Delivery failed; scheduled for retry.', 'updated_at' => now(),
                ]);
                Log::warning('Assessment notification delivery failed', ['notification_id' => $id, 'exception_type' => get_class($exception)]);
            }
        }

        return $sent;
    }
}
