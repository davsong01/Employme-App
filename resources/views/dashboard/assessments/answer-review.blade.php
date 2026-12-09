@php($correct = $answer['state'] === 'correct')
@php($incorrect = in_array($answer['state'], ['incorrect', 'unanswered'], true))
<section class="border rounded p-3 mb-3" data-answer-review="{{ $answer['state'] }}">
    <p class="fw-bold" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $answer['title'] }}</p>
    <div class="rounded p-3" style="white-space:normal;overflow-wrap:anywhere;background:{{ $correct ? '#ecfdf3' : ($incorrect ? '#fff1f2' : '#f8fafc') }};color:{{ $correct ? '#157347' : ($incorrect ? '#b42318' : '#475569') }};border:1px solid {{ $correct ? '#b7e4c7' : ($incorrect ? '#f3c1c6' : '#e2e8f0') }}">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-1"><strong>Selected answer</strong><span class="fw-bold">{{ ['correct' => 'Correct', 'incorrect' => 'Incorrect', 'unanswered' => 'Not answered', 'unverified' => 'Not verified', 'in_progress' => 'Not submitted'][$answer['state']] }}</span></div>
        <div style="white-space:pre-wrap">@if($answer['selected_option'])<strong>{{ $answer['selected_option'] }}.</strong> @endif{{ $answer['selected_text'] }}</div>
    </div>
    @if(($showCorrectAnswer ?? true) && !$correct && $answer['correct_option'])
    <div class="rounded p-3 mt-2" style="background:#ecfdf3;color:#157347;border:1px solid #b7e4c7;overflow-wrap:anywhere">
        <strong class="d-block mb-1">Correct answer</strong><div style="white-space:pre-wrap"><strong>{{ $answer['correct_option'] }}.</strong> {{ $answer['correct_text'] }}</div>
    </div>
    @elseif(($showCorrectAnswer ?? true) && $answer['state'] === 'unverified')
    <p class="small text-muted mt-2 mb-0">The answer key is unavailable for this question.</p>
    @endif
</section>
