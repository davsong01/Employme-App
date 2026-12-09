<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Services\Assessments\AssessmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssessmentRecordsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        Schema::create('program_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('user_id');
        });
        (require database_path('migrations/2026_12_04_000001_create_assessment_records.php'))->up();
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34]);
    }

    private function assessment(string $delivery = 'online'): Assessment
    {
        return Assessment::create(['program_id' => 12, 'title' => 'Exercise', 'category' => 'email',
            'phase' => 'post', 'delivery' => $delivery, 'max_score' => 15, 'published' => true]);
    }

    private function gradeData(int $score): array
    {
        return ['score' => $score, 'actor_id' => 99, 'actor_name' => 'Facilitator',
            'actor_role' => 'Facilitator', 'reason' => 'Reviewed evidence', 'completed_on' => now()->toDateString()];
    }

    public function test_resume_and_duplicate_submission_preserve_original_record(): void
    {
        $service = new AssessmentService;
        $assessment = $this->assessment();
        $attempt = $service->open($assessment->id, 34);
        $this->travel(2)->minutes();
        $resumed = $service->open($assessment->id, 34);
        $this->assertEquals($attempt->started_at, $resumed->started_at);
        $this->assertSame($attempt->id, $resumed->id);
        $first = $service->submit($attempt->id, 34, ['q1' => 'original']);
        $this->travel(2)->minutes();
        $repeat = $service->submit($attempt->id, 34, ['q1' => 'replacement']);
        $this->assertEquals($first->submitted_at, $repeat->submitted_at);
        $this->assertSame(['q1' => 'original'], $repeat->answers);
        $this->assertSame(1, AssessmentAttempt::count());
    }

    public function test_offline_zero_and_score_revision_are_audited_without_a_module(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment('offline')->id, 34);
        $this->assertNull($attempt->started_at);
        $first = $service->grade($attempt->id, $this->gradeData(0), 0);
        $this->assertSame('0.00', $first->score);
        $service->grade($attempt->id, $this->gradeData(13), 1);
        $history = $attempt->scoreChanges()->get();
        $this->assertCount(2, $history);
        $this->assertNull($history[0]->previous_score);
        $this->assertSame('0.00', $history[1]->previous_score);
        $this->assertSame('13.00', $history[1]->new_score);
        $this->assertSame(99, $history[1]->actor_id);
        $this->assertNull($attempt->fresh()->submitted_at);
    }

    public function test_stale_marker_cannot_overwrite_a_newer_grade(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment('offline')->id, 34);
        $service->grade($attempt->id, $this->gradeData(10), 0);
        try {
            $service->grade($attempt->id, $this->gradeData(12), 0);
            $this->fail('A stale revision must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }
        $this->assertSame('10.00', $attempt->fresh()->score);
        $this->assertSame(1, $attempt->scoreChanges()->count());
    }

    public function test_history_cannot_be_edited_through_the_model(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment('offline')->id, 34);
        $service->grade($attempt->id, $this->gradeData(10), 0);
        $this->expectException(\LogicException::class);
        $attempt->scoreChanges()->first()->update(['new_score' => 15]);
    }

    public function test_out_of_range_score_does_not_create_audit_or_change_attempt(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment('offline')->id, 34);
        try {
            $service->grade($attempt->id, $this->gradeData(16), 0);
            $this->fail('Invalid mark must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('score', $exception->errors());
        }
        $this->assertNull($attempt->fresh()->score);
        $this->assertSame(0, $attempt->scoreChanges()->count());
    }

    public function test_repeat_requires_authorization_and_keeps_previous_attempt(): void
    {
        $service = new AssessmentService;
        $assessment = $this->assessment();
        $first = $service->open($assessment->id, 34);
        $service->submit($first->id, 34, ['q1' => 'first']);
        try {
            $service->open($assessment->id, 34);
            $this->fail('Repeat must require authorization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attempt', $exception->errors());
        }
        $second = $service->open($assessment->id, 34, true);
        $this->assertNotEquals($first->id, $second->id);
        $this->assertEquals(2, $second->attempt_number);
        $this->assertSame(['q1' => 'first'], $first->fresh()->answers);
    }

    public function test_other_participant_cannot_submit_an_attempt(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment()->id, 34);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $service->submit($attempt->id, 35, ['q1' => 'wrong participant']);
    }

    public function test_feedback_only_revision_is_also_preserved(): void
    {
        $service = new AssessmentService;
        $attempt = $service->open($this->assessment('offline')->id, 34);
        $service->grade($attempt->id, $this->gradeData(10), 0);
        $data = $this->gradeData(10);
        $data['feedback'] = 'Additional explanation';
        $service->grade($attempt->id, $data, 1);
        $history = $attempt->scoreChanges()->get();
        $this->assertCount(2, $history);
        $this->assertNull($history[1]->previous_feedback);
        $this->assertSame('Additional explanation', $history[1]->new_feedback);
    }
}
