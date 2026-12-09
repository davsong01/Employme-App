<?php

namespace App\Console\Commands;

use App\Models\AssessmentAttempt;
use App\Services\Assessments\AssessmentNotificationService;
use App\Services\Assessments\AssessmentProcessMonitor;
use App\Services\Assessments\ParticipantAssessmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessAssessmentAttempts extends Command
{
    protected $signature = 'assessments:process {--limit=100 : Maximum expired attempts to close per run}';

    protected $description = 'Submit expired assessments from saved answers and deliver pending assessment emails';

    public function handle(ParticipantAssessmentService $service, AssessmentNotificationService $notifications, AssessmentProcessMonitor $monitor): int
    {
        $started = now()->toIso8601String();
        if (! $service->ready()) {
            $this->warn('Assessment lifecycle migrations are not installed.');
            $monitor->record(['started_at' => $started, 'status' => 'failed', 'reason' => 'processing_schema_incomplete']);

            return self::FAILURE;
        }

        $lock = Cache::lock('assessment-attempt-processor', 300);
        if (! $lock->get()) {
            $this->info('Assessment processor is already running; this request was skipped.');

            return self::SUCCESS;
        }

        try {
            try {
                $ids = AssessmentAttempt::where('status', 'in_progress')->whereNotNull('deadline_at')->where('deadline_at', '<=', now())->orderBy('id')->limit(max(1, min(1000, (int) $this->option('limit'))))->pluck('id');
                $failed = 0;
                foreach ($ids as $id) {
                    try {
                        $service->expire($id);
                    } catch (\Throwable $exception) {
                        $failed++;
                        Log::error('Could not close expired assessment', ['attempt_id' => $id, 'exception_type' => get_class($exception)]);
                    }
                }
                $sent = $notifications->deliver();
                $monitor->record(['started_at' => $started, 'status' => $failed ? 'failed' : 'completed', 'expired_found' => $ids->count(), 'expired_failed' => $failed, 'emails_accepted' => $sent]);
                $this->info('Processed '.$ids->count()." expired attempts; {$failed} failed; {$sent} emails delivered.");

                return $failed ? self::FAILURE : self::SUCCESS;
            } catch (\Throwable $exception) {
                $monitor->record(['started_at' => $started, 'status' => 'failed', 'reason' => 'processing_exception']);
                Log::error('Assessment processor failed', ['exception_type' => get_class($exception)]);
                $this->error('Assessment processing failed. Inspect application logs and assessments:status.');

                return self::FAILURE;
            }
        } finally {
            $lock->release();
        }
    }
}
