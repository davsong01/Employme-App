<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AssessmentAttempt;
use App\Models\Transaction;
use App\Services\Assessments\AssessmentDataGuard;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\AssessmentDatabaseTestCase;

class AssessmentDataGuardTest extends AssessmentDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_04_000003_add_source_key_to_assessment_attempts.php'))->up();
        (require database_path('migrations/2026_12_04_000004_add_participant_assessment_lifecycle.php'))->up();
        (require database_path('migrations/2026_12_04_000005_add_resit_grants_and_outcomes.php'))->up();
    }

    public function test_duplicate_enrolments_are_reported_without_changing_either_row(): void
    {
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34, 'training_result' => '{"email_test_score":10}']);
        $issues = app(AssessmentDataGuard::class)->issues(Transaction::first());
        $this->assertCount(1, $issues);
        $this->assertSame(2, DB::table('program_user')->count());
        $this->assertEquals(0, Transaction::first()->training_result->email_test_score);
    }

    public function test_duplicate_result_groups_block_marking_and_preserve_history(): void
    {
        foreach ([5, 10] as $score) {
            DB::table('results')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 7, 'certification_test_score' => $score, 'certification_test_details' => '{"1":"Answer"}']);
        }
        $catalog = app(LegacyAssessmentCatalog::class);
        $definition = $catalog->definitions(\App\Models\Program::find(12))['post-module-7'];
        $reference = 'results:'.DB::table('results')->value('id');
        $marking = app(AssessmentMarkingService::class);
        $form = $marking->prepare(Transaction::first(), $definition, $reference);
        $actor = new Admin;
        $actor->forceFill(['id' => 1, 'name' => 'Administrator', 'roles' => ['Admin']]);
        try {
            $marking->save(Transaction::first(), $definition, $reference, ['score' => 20, 'token' => $form['token'], 'reason' => 'Review'], $actor);
            $this->fail('Ambiguous result groups must not be marked.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('legacy_data', $exception->errors());
        }
        $this->assertSame([5, 10], DB::table('results')->orderBy('id')->pluck('certification_test_score')->all());
        $this->assertSame(0, AssessmentAttempt::count());
        $this->assertCount(2, $catalog->records(Transaction::first(), $definition));
    }

    public function test_pretest_duplicates_are_scoped_separately_from_posttests(): void
    {
        for ($i = 0; $i < 2; $i++) {
            DB::table('mocks')->insert(['program_id' => 12, 'user_id' => 34, 'module_id' => 6]);
        }
        $guard = app(AssessmentDataGuard::class);
        $this->assertCount(1, $guard->issues(Transaction::first(), 'pre'));
        $this->assertSame([], $guard->issues(Transaction::first(), 'post'));
    }
}
