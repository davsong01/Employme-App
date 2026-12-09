<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AssessmentScoreChange;
use Tests\TestCase;

class AssessmentScoreHistoryDisplayTest extends TestCase
{
    private function change(array $overrides = []): AssessmentScoreChange
    {
        $change = new AssessmentScoreChange;
        $change->forceFill(array_replace([
            'id' => 1, 'revision' => 1, 'previous_score' => 8, 'new_score' => 9,
            'previous_feedback' => null, 'new_feedback' => null, 'actor_id' => 1,
            'actor_name' => 'Admin', 'actor_role' => 'Admin',
            'reason' => 'Score or feedback saved through View/Update.', 'changed_at' => '2026-12-07 14:06:04',
            'context' => ['reason_source' => 'system', 'actor_model' => Admin::class, 'previous_total' => 75, 'new_total' => 76, 'passmark' => 75],
        ], $overrides));

        return $change;
    }

    private function renderHistory(array $changes): string
    {
        return view('dashboard.assessments.score-history', ['history' => collect($changes), 'maximumScore' => 15])->render();
    }

    public function test_timeline_emphasizes_the_change_and_hides_empty_feedback_and_system_boilerplate(): void
    {
        $html = $this->renderHistory([$this->change()]);
        $this->assertStringContainsString('Score changes', $html);
        $this->assertStringContainsString('1 update', $html);
        $this->assertStringContainsString('Previous score', $html);
        $this->assertStringContainsString('New score', $html);
        $this->assertStringContainsString('+1 point', $html);
        $this->assertStringContainsString('Administrator', $html);
        $this->assertStringContainsString('07 Dec 2026, 14:06:04', $html);
        $this->assertStringNotContainsString('WAT', $html);
        $this->assertStringContainsString('75 → 76', $html);
        $this->assertStringContainsString('Staff #1', $html);
        $this->assertStringNotContainsString('Previous feedback: None', $html);
        $this->assertStringNotContainsString('New feedback: None', $html);
        $this->assertStringNotContainsString('Score or feedback saved through View/Update.', $html);
    }

    public function test_feedback_and_original_operator_remain_visible_without_losing_audit_identity(): void
    {
        $html = $this->renderHistory([$this->change([
            'previous_feedback' => 'Earlier feedback', 'new_feedback' => 'Revised feedback',
            'context' => ['performed_by' => ['id' => 7, 'name' => 'Actual operator']],
        ])]);
        $this->assertStringContainsString('Revised feedback', $html);
        $this->assertStringContainsString('Previous feedback', $html);
        $this->assertStringContainsString('Earlier feedback', $html);
        $this->assertStringContainsString('Actual operator', $html);
        $this->assertStringContainsString('Staff #7', $html);
    }

    public function test_feedback_removal_and_human_notes_are_preserved(): void
    {
        $html = $this->renderHistory([$this->change([
            'previous_feedback' => 'Previous note', 'reason' => 'Corrected after review', 'context' => ['reason_source' => 'staff'],
        ])]);
        $this->assertStringContainsString('Feedback removed.', $html);
        $this->assertStringContainsString('Previous note', $html);
        $this->assertStringContainsString('Corrected after review', $html);
    }

    public function test_newest_revision_comes_first_and_score_reductions_are_clear(): void
    {
        $html = $this->renderHistory([$this->change(), $this->change(['id' => 2, 'revision' => 2, 'previous_score' => 9, 'new_score' => 7])]);
        $this->assertLessThan(strpos($html, 'data-score-revision="1"'), strpos($html, 'data-score-revision="2"'));
        $this->assertStringContainsString('-2 points', $html);
        $this->assertStringContainsString('score-change-delta-negative', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    public function test_feedback_only_changes_and_empty_history_have_clear_labels(): void
    {
        $html = $this->renderHistory([$this->change(['previous_score' => 9, 'new_feedback' => 'Feedback added'])]);
        $this->assertStringContainsString('Feedback updated', $html);
        $this->assertStringNotContainsString('+0 points', $html);
        $this->assertStringContainsString('No score changes recorded.', $this->renderHistory([]));
    }
}
