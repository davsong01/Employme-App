<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class AssessmentTimeDisplayTest extends TestCase
{
    public function test_history_dates_use_the_application_timezone_for_iso_and_local_dates(): void
    {
        config(['app.timezone' => 'Africa/Lagos']);
        $html = Blade::render('<x-assessment-time :value="$value" />', ['value' => '2026-12-07T09:30:00.000000Z']);
        $this->assertStringContainsString('07 Dec 2026, 10:30:00 WAT', $html);
        $html = Blade::render('<x-assessment-time :value="$value" />', ['value' => '2026-12-07 09:30:00']);
        $this->assertStringContainsString('07 Dec 2026, 09:30:00 WAT', $html);
    }

    public function test_missing_or_invalid_dates_are_not_replaced_with_the_current_time(): void
    {
        foreach ([null, '', 'N/A', 'invalid date', 'today', '2026-02-30'] as $value) {
            $this->assertStringContainsString('Not recorded', Blade::render('<x-assessment-time :value="$value" />', ['value' => $value]));
        }
        $this->assertSame('07 Dec 2026', trim(Blade::render('<x-assessment-time value="2026-12-07" :date-only="true" />')));
    }
    public function test_email_dates_handle_legacy_placeholders_and_invalid_values(): void
    {
        config(['app.timezone' => 'Africa/Lagos']);
        foreach ([null, '', 'N/A', 'invalid date', 'today', '2026-02-30', '2026-12-17 invalid'] as $value) {
            $this->assertSame('Not recorded', \App\Services\Emails\EmailContentService::formatEmailDate($value));
        }
        $this->assertSame('07 Dec 2026, 10:30 AM', \App\Services\Emails\EmailContentService::formatEmailDate('2026-12-07T09:30:00Z'));
        foreach (['started', 'submitted', 'resit_authorized', 'resit_revoked'] as $event) {
            $email = \App\Services\Emails\EmailContentService::assessmentLifecycleContent([
                'event' => $event, 'timestamp' => 'N/A', 'deadline' => 'N/A',
            ]);
            $this->assertStringContainsString('Not recorded', $email['content']);
        }
    }

}
