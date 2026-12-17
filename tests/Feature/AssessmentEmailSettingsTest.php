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
        foreach (['started', 'submitted', 'resit_authorized', 'resit_revoked'] as $event) {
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
    public function test_resit_email_delivery_respects_program_and_global_switches(): void
    {
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->timestamps(); });
        (require database_path('migrations/2026_12_17_000001_add_assessment_email_settings.php'))->up();
        $settings = Settings::create([]);
        $program = Program::findOrFail(12);
        $program->timestamps = false;
        $enrolment = new \App\Models\Transaction(['program_id' => 12]);
        $enrolment->setRelation('user', new \App\Models\User(['email' => 'participant@example.com', 'name' => 'Participant']));
        $enrolment->setRelation('program', $program);
        $grant = new \App\Models\AssessmentResitGrant;
        $grant->id = 1;
        $definition = ['title' => 'Certification', 'phase' => 'post'];
        $emails = \Mockery::mock(\App\Services\Emails\EmailService::class);
        $emails->shouldReceive('sendEmail')->twice()->andReturn(true);
        $this->app->instance(\App\Services\Emails\EmailService::class, $emails);
        $controller = app(\App\Http\Controllers\AssessmentRecordController::class);
        foreach (['resit_authorized' => 'sendResitAuthorizationEmail', 'resit_revoked' => 'sendResitCancellationEmail'] as $event => $method) {
            $send = new \ReflectionMethod($controller, $method);
            $send->setAccessible(true);
            $args = $event === 'resit_revoked' ? [$enrolment, $definition, $grant, 'Cancelled'] : [$enrolment, $definition, $grant];
            $program->update(['assessment_email_settings' => [$event => false]]);
            $send->invokeArgs($controller, $args);
            $program->update(['assessment_email_settings' => [$event => true]]);
            $settings->update(['assessment_email_settings' => [$event => false]]);
            $send->invokeArgs($controller, $args);
            $settings->update(['assessment_email_settings' => [$event => true]]);
            $send->invokeArgs($controller, $args);
        }
    }

}
