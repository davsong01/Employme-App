<?php

namespace Tests\Feature;

use App\Services\Assessments\AssessmentAnswerReview;
use Tests\TestCase;

class AssessmentAnswerReviewTest extends TestCase
{
    private function question(string $correct = 'B'): array
    {
        return ['id' => 61, 'title' => '<p>Choose the correct option.</p>', 'optionA' => 'First option', 'optionB' => 'Second option', 'optionC' => 'Third option', 'optionD' => 'Fourth option', 'correct' => $correct];
    }

    private function record(array $answers, ?array $snapshot = null, string $status = 'marked'): array
    {
        return ['status' => $status, 'answers' => $answers, 'question_details' => $snapshot];
    }

    public function test_correct_choice_renders_its_letter_text_and_green_correct_state(): void
    {
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'B'], [61 => $this->question()]), collect());
        $this->assertSame('correct', $rows[0]['state']);
        $this->assertSame('B', $rows[0]['selected_option']);
        $this->assertSame('Second option', $rows[0]['selected_text']);
        $html = view('dashboard.assessments.answer-review', ['answer' => $rows[0]])->render();
        $this->assertStringContainsString('data-answer-review="correct"', $html);
        $this->assertStringContainsString('Second option', $html);
        $this->assertStringContainsString('color:#157347', $html);
    }

    public function test_incorrect_choice_shows_selected_text_in_red_and_correct_option_in_green(): void
    {
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'A'], [61 => $this->question()]), collect());
        $this->assertSame('incorrect', $rows[0]['state']);
        $this->assertSame('First option', $rows[0]['selected_text']);
        $this->assertSame('B', $rows[0]['correct_option']);
        $this->assertSame('Second option', $rows[0]['correct_text']);
        $html = view('dashboard.assessments.answer-review', ['answer' => $rows[0]])->render();
        $this->assertStringContainsString('Incorrect', $html);
        $this->assertStringContainsString('color:#b42318', $html);
        $this->assertStringContainsString('Correct answer', $html);
        $this->assertStringContainsString('First option', $html);
        $this->assertStringContainsString('Second option', $html);
    }

    public function test_saved_question_snapshot_wins_when_the_question_bank_changes(): void
    {
        $changed = $this->question('A');
        $changed['optionB'] = 'Changed option text';
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'B'], [61 => $this->question()]), collect([61 => $changed]));
        $this->assertSame('correct', $rows[0]['state']);
        $this->assertSame('Second option', $rows[0]['selected_text']);
        $this->assertTrue($rows[0]['uses_snapshot']);
    }

    public function test_records_without_snapshots_use_current_options_and_ignore_non_question_metadata(): void
    {
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'A', 'p_id' => '12', 'module_id' => '6']), collect([61 => $this->question()]));
        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]['uses_snapshot']);
        $this->assertSame('incorrect', $rows[0]['state']);
        $this->assertSame('First option', $rows[0]['selected_text']);
    }

    public function test_omitted_snapshot_questions_are_shown_as_unanswered(): void
    {
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([], [61 => $this->question()]), collect());
        $this->assertCount(1, $rows);
        $this->assertSame('unanswered', $rows[0]['state']);
        $this->assertSame('No answer selected', $rows[0]['selected_text']);
        $this->assertSame('Second option', $rows[0]['correct_text']);
    }

    public function test_new_questions_are_not_invented_as_unanswered_for_earlier_submissions(): void
    {
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'B']), collect([61 => $this->question(), 62 => array_merge($this->question(), ['id' => 62])]));
        $this->assertCount(1, $rows);
    }

    public function test_active_and_revoked_attempts_do_not_reveal_answer_keys(): void
    {
        foreach (['in progress', 'awaiting assessment', 'voided'] as $status) {
            $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'A'], [61 => $this->question()], $status), collect());
            $this->assertSame('in_progress', $rows[0]['state']);
            $this->assertNull($rows[0]['correct_option']);
            $this->assertNull($rows[0]['correct_text']);
            $html = view('dashboard.assessments.answer-review', ['answer' => $rows[0]])->render();
            $this->assertStringNotContainsString('Correct answer', $html);
            $this->assertStringNotContainsString('Second option', $html);
        }
    }

    public function test_missing_answer_keys_do_not_claim_correctness_or_fall_back_over_a_snapshot(): void
    {
        $snapshot = $this->question();
        unset($snapshot['correct']);
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'A'], [61 => $snapshot]), collect([61 => $this->question()]));
        $this->assertSame('unverified', $rows[0]['state']);
        $this->assertNull($rows[0]['correct_option']);
        $missing = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'A']), collect());
        $this->assertSame('unverified', $missing[0]['state']);
        $this->assertSame('Option text unavailable', $missing[0]['selected_text']);
    }

    public function test_option_markup_is_sanitized_and_escaped(): void
    {
        $question = $this->question();
        $question['optionB'] = '<strong>Second &amp; safe</strong><img src=x onerror=alert(1)>';
        $rows = app(AssessmentAnswerReview::class)->forRecord($this->record([61 => 'B'], [61 => $question]), collect());
        $html = view('dashboard.assessments.answer-review', ['answer' => $rows[0]])->render();
        $this->assertStringContainsString('Second &amp; safe', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('onerror', $html);
    }
}
