<?php

namespace App\Services\Assessments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Cache-backed operational telemetry; never part of an assessment transaction. */
class AssessmentProcessMonitor
{
    private const KEY = 'assessments.processor.last_completed';

    public function record(array $result): void
    {
        try {
            Cache::put(self::KEY, array_merge($result, ['finished_at' => now()->toIso8601String()]), now()->addDays(7));
        } catch (\Throwable $exception) {
            Log::warning('Assessment processor telemetry unavailable', ['exception_type' => get_class($exception)]);
        }
    }

    public function latest(): ?array
    {
        try {
            return Cache::get(self::KEY);
        } catch (\Throwable $exception) {
            return null;
        }
    }
}
