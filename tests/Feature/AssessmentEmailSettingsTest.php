<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Settings;
use App\Services\Assessments\AssessmentNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\AssessmentDatabaseTestCase;

class AssessmentEmailSettingsTest extends AssessmentDatabaseTestCase
{
    public function test_defaults_and_global_override_for_each_event(): void
    {
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->timestamps(); });
        $migration = require database_path('migrations/2026_12_17_000001_add_assessment_email_settings.php');
        $migration->up();
        $settings = Settings::create([]);
        $program = Program::findOrFail(12);
        $program->timestamps = false;
        $service = app(AssessmentNotificationService::class);
        foreach (['started', 'submitted'] as $event) {
            $this->assertTrue($service->enabled(12, $event));
            $program->update(['assessment_email_settings' => [$event => false]]);
            $this->assertFalse($service->enabled(12, $event));
            $settings->update(['assessment_email_settings' => [$event => true]]);
            $this->assertFalse($service->enabled(12, $event));
            $program->update(['assessment_email_settings' => [$event => true]]);
            $settings->update(['assessment_email_settings' => [$event => false]]);
            $this->assertFalse($service->enabled(12, $event));
            $settings->update(['assessment_email_settings' => []]);
            $program->update(['assessment_email_settings' => []]);
        }
        $migration->down();
        $this->assertFalse(Schema::hasColumn('programs', 'assessment_email_settings'));
    }
}
