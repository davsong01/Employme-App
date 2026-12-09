<?php

namespace Tests\Feature;

use App\Services\Assessments\AssessmentReadinessAudit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\AssessmentDatabaseTestCase;

class AssessmentReadinessAuditTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['000003_add_source_key_to_assessment_attempts', '000004_add_participant_assessment_lifecycle', '000005_add_resit_grants_and_outcomes'] as $migration) {
            (require database_path('migrations/2026_12_04_'.$migration.'.php'))->up();
        }
        Schema::table('modules', fn (Blueprint $t) => $t->boolean('status')->default(true));
        Schema::table('questions', fn (Blueprint $t) => $t->string('correct')->nullable());
        DB::table('questions')->insert([
            ['module_id' => 6, 'title' => 'Question', 'correct' => 'B'],
            ['module_id' => 7, 'title' => 'Essay', 'correct' => null],
        ]);
    }

    public function test_complete_schema_and_unambiguous_data_pass_read_only_audit(): void
    {
        $before = DB::table('program_user')->get()->toJson();
        $report = app(AssessmentReadinessAudit::class)->run();
        $this->assertSame('ready', $report['status']);
        $this->assertTrue($report['read_only']);
        $this->assertSame($before, DB::table('program_user')->get()->toJson());
        $this->assertSame(0, DB::table('assessment_attempts')->count());
        $this->artisan('assessments:audit', ['--json' => true])->assertSuccessful();
    }

    public function test_incomplete_schema_and_duplicate_records_require_review_without_repairs(): void
    {
        Schema::drop('assessment_notifications');
        Schema::table('assessment_attempts', fn (Blueprint $t) => $t->dropColumn('last_saved_at'));
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34]);
        DB::table('questions')->where('module_id', 6)->update(['correct' => 'E']);
        $report = app(AssessmentReadinessAudit::class)->run();
        $this->assertSame('needs_review', $report['status']);
        $this->assertContains('assessment_notifications', $report['missing_assessment_tables']);
        $this->assertContains('assessment_attempts.last_saved_at', $report['missing_assessment_columns']);
        $this->assertSame(1, $report['duplicate_groups']['program_user']);
        $this->assertSame(1, $report['active_invalid_answer_keys']);
        $this->assertSame(2, DB::table('program_user')->count());
        $this->assertFalse(Schema::hasTable('assessment_notifications'));
        $this->artisan('assessments:audit', ['--json' => true])->assertFailed();
    }
}
