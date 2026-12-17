@extends('dashboard.student.trainingsindex')
@section('title', $attempt->assessment_snapshot['phase'] === 'pre' ? 'Pre-test in progress' : 'Post-test in progress')
@section('css')
<style>
    .assessment-write { --assessment-ink:#14213d; --assessment-muted:#68758b; --assessment-line:#e4eaf2; --assessment-accent:#3159d9; color:var(--assessment-ink); max-width:1120px; margin:0 auto; }
    .assessment-sticky { position:sticky; top:68px; z-index:1020; background:rgba(255,255,255,.96); border:1px solid var(--assessment-line); border-radius:18px; box-shadow:0 12px 30px rgba(20,33,61,.1); backdrop-filter:blur(12px); }
    .assessment-sticky-inner { display:grid; grid-template-columns:minmax(0,1fr); align-items:center; gap:16px; padding:17px 190px 17px 22px; }
    .assessment-kicker { color:var(--assessment-accent); font-size:.76rem; font-weight:750; letter-spacing:.09em; text-transform:uppercase; }
    .assessment-title { margin:.15rem 0 .3rem; color:var(--assessment-ink); font-size:clamp(1.15rem,2vw,1.55rem); font-weight:750; line-height:1.25; }
    .assessment-meta { display:flex; flex-wrap:wrap; gap:6px 16px; color:var(--assessment-muted); font-size:.84rem; }
    .assessment-meta span { display:inline-flex; align-items:center; gap:6px; }
    .assessment-timebox { position:fixed; top:78px; right:24px; z-index:1045; min-width:160px; padding:10px 16px; text-align:center; border:1px solid #d9e3ff; border-radius:14px; background:rgba(242,245,255,.98); box-shadow:0 8px 24px rgba(20,33,61,.14); }
    .assessment-time-label { display:block; color:#52617b; font-size:.7rem; font-weight:750; letter-spacing:.08em; text-transform:uppercase; }
    #attempt-timer { color:#203b96; font-size:1.45rem; font-variant-numeric:tabular-nums; font-weight:800; letter-spacing:.04em; }
    .assessment-timebox.is-warning { border-color:#ffd68a; background:#fff8e8; }
    .assessment-timebox.is-warning #attempt-timer { color:#a85a00; }
    .assessment-timebox.is-urgent { border-color:#ffc0c0; background:#fff0f0; }
    .assessment-timebox.is-urgent #attempt-timer { color:#b42318; }
    .assessment-save-line { display:flex; flex-wrap:wrap; align-items:center; gap:8px 14px; margin-top:9px; color:var(--assessment-muted); font-size:.82rem; }
    .assessment-save-indicator { display:inline-flex; align-items:center; gap:7px; }
    .assessment-save-indicator:before { width:8px; height:8px; content:""; border-radius:50%; background:#98a2b3; }
    .assessment-save-indicator.is-saved:before { background:#16a36a; }
    .assessment-save-indicator.is-saving:before { background:#e5a100; }
    .assessment-save-indicator.is-error:before { background:#cf3636; }
    .assessment-progress { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:20px 0 12px; }
    .assessment-progress-title { margin:0; font-size:.92rem; font-weight:750; }
    .assessment-progress-count { color:var(--assessment-muted); font-size:.82rem; }
    .assessment-question-nav { display:flex; flex-wrap:wrap; gap:8px; padding:13px; border:1px solid var(--assessment-line); border-radius:15px; background:#fff; }
    .assessment-question-link { display:inline-flex; width:38px; height:38px; align-items:center; justify-content:center; border:1px solid #dbe2ec; border-radius:11px; background:#fff; color:#475467; font-size:.84rem; font-weight:700; text-decoration:none; transition:all .16s ease; }
    .assessment-question-link:hover,.assessment-question-link:focus-visible { border-color:var(--assessment-accent); color:var(--assessment-accent); outline:3px solid rgba(49,89,217,.12); }
    .assessment-question-link.is-answered { border-color:#a9e0c5; background:#eaf8f0; color:#087443; }
    .assessment-question-card { scroll-margin-top:205px; margin-top:15px; overflow:hidden; border:1px solid var(--assessment-line); border-radius:17px; background:#fff; box-shadow:0 6px 18px rgba(20,33,61,.045); }
    .assessment-question-heading { display:flex; align-items:flex-start; gap:13px; padding:20px 22px 0; }
    .assessment-question-number { display:inline-flex; width:37px; height:37px; flex:0 0 37px; align-items:center; justify-content:center; border-radius:12px; background:#edf2ff; color:var(--assessment-accent); font-weight:800; }
    .assessment-question-heading h2 { margin:2px 0 0; color:var(--assessment-ink); font-size:1rem; font-weight:750; }
    .assessment-question-body { padding:13px 22px 22px 72px; }
    .assessment-question-text { margin:0 0 18px; color:#26344d; font-size:.98rem; line-height:1.7; white-space:pre-wrap; }
    .assessment-choice { display:flex; align-items:flex-start; gap:11px; margin:9px 0; padding:13px 15px; border:1px solid #e1e7f0; border-radius:13px; background:#fff; cursor:pointer; transition:border-color .15s ease,background .15s ease,box-shadow .15s ease; }
    .assessment-choice:hover { border-color:#b7c7fa; background:#f8faff; }
    .assessment-choice:has(input:checked) { border-color:#748fe9; background:#f1f4ff; box-shadow:0 0 0 3px rgba(49,89,217,.08); }
    .assessment-choice input { width:17px; height:17px; flex:0 0 17px; margin:2px 0 0; accent-color:var(--assessment-accent); }
    .assessment-choice-letter { color:#344563; font-weight:800; }
    .assessment-choice-text { color:#344054; line-height:1.55; }
    .assessment-answer-label { margin-bottom:8px; color:#344054; font-size:.87rem; font-weight:700; }
    .assessment-answer-box { min-height:190px; padding:14px 16px; border-color:#dce3ee; border-radius:13px; line-height:1.65; }
    .assessment-answer-box:focus { border-color:#8299ed; box-shadow:0 0 0 .2rem rgba(49,89,217,.12); }
    .assessment-answer-counts { display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-top:12px; padding:12px 14px; border:1px solid #cbd8f5; border-radius:12px; background:#f3f6ff; }
    .assessment-count-badge { display:inline-flex; flex-wrap:wrap; align-items:baseline; gap:5px; padding:7px 12px; border:1px solid #d6dff3; border-radius:9px; background:#fff; color:#435474; font-size:.88rem; font-variant-numeric:tabular-nums; }
    .assessment-count-badge strong { color:#203b96; font-size:1.15rem; font-weight:800; }
    .assessment-count-badge.is-near-limit { border-color:#e4b454; background:#fff8e8; color:#805000; }
    .assessment-count-badge.is-near-limit strong { color:#805000; }
    .assessment-count-badge.is-over-limit { border-color:#e49a94; background:#fff0f0; color:#b42318; }
    .assessment-count-badge.is-over-limit strong { color:#b42318; }
    .assessment-count-warning { flex-basis:100%; color:#b42318; font-size:.88rem; font-weight:700; }
    .assessment-actions { position:sticky; bottom:12px; z-index:1010; display:flex; justify-content:flex-end; gap:10px; margin:20px 0 8px; padding:12px; border:1px solid var(--assessment-line); border-radius:16px; background:rgba(255,255,255,.96); box-shadow:0 10px 26px rgba(20,33,61,.11); backdrop-filter:blur(10px); }
    .assessment-actions .btn { min-height:44px; padding:9px 17px; font-weight:700; }
    @media (max-width:767.98px) {
        .assessment-write { padding:0 3px; }
        .assessment-sticky { top:56px; border-radius:14px; }
        .assessment-sticky-inner { grid-template-columns:minmax(0,1fr); gap:8px; padding:12px 120px 12px 13px; }
        .assessment-timebox { top:64px; right:10px; min-width:104px; padding:8px 9px; }
        #attempt-timer { font-size:1.16rem; }
        .assessment-meta { gap:4px 9px; font-size:.75rem; }
        .assessment-save-line { margin-top:7px; font-size:.76rem; }
        .assessment-question-card { scroll-margin-top:190px; border-radius:14px; }
        .assessment-question-heading { padding:16px 15px 0; }
        .assessment-question-body { padding:12px 15px 17px; }
        .assessment-question-nav { gap:6px; padding:10px; }
        .assessment-question-link { width:35px; height:35px; }
        .assessment-actions { bottom:8px; }
        .assessment-actions .btn { flex:1; padding:8px 9px; font-size:.87rem; }
    }
    @media (prefers-reduced-motion:reduce) { .assessment-question-link,.assessment-choice { transition:none; } }
</style>
@endsection
@section('content')
<main class="container-fluid py-3 assessment-write">
    <header class="assessment-sticky mb-3">
        <div class="assessment-sticky-inner">
            <div>
                <div class="assessment-kicker">{{ $attempt->assessment_snapshot['phase'] === 'pre' ? 'PRE-TEST · BEFORE TRAINING' : 'POST-TEST · AFTER TRAINING' }} · {{ ucfirst(str_replace('_', ' ', $attempt->assessment_snapshot['category'])) }}</div>
                <h1 class="assessment-title">{{ $attempt->assessment_snapshot['title'] }}</h1>
                <div class="assessment-meta">
                    <span><i class="fa fa-book-open" aria-hidden="true"></i>{{ $program->p_name }}</span>
                    <span><i class="fa fa-hashtag" aria-hidden="true"></i>Attempt {{ $attempt->attempt_number ?? $attempt->id }}</span>
                    <span><i class="fa fa-clock" aria-hidden="true"></i>Started {{ $attempt->started_at->format('d M Y, H:i') }}</span>
                </div>
                <div class="assessment-save-line">
                    <span class="assessment-save-indicator" id="attempt-save-indicator"><span id="attempt-save-status" role="status" aria-live="polite">{{ $attempt->last_saved_at ? 'Last saved: '.$attempt->last_saved_at->format('H:i:s') : 'No answers saved yet' }}</span></span>
                    <span>{{ $questions->count() }} {{ \Illuminate\Support\Str::plural('question', $questions->count()) }}</span>
                </div>
            </div>
            <div class="assessment-timebox" id="attempt-timebox">
                <span class="assessment-time-label">Time remaining</span>
                <strong id="attempt-timer" role="timer" aria-label="Time remaining">{{ $remainingSeconds === null ? 'No limit' : gmdate('H:i:s', $remainingSeconds) }}</strong>
            </div>
        </div>
    </header>
    <div id="attempt-error" class="alert alert-danger d-none" role="alert"></div>
    @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $error)<p class="mb-1">{{ $error }}</p>@endforeach</div>@endif
    <form id="assessment-form" method="POST" action="{{ route('participant.attempt.submit', ['attempt' => $attempt->id]) }}">
        @csrf
        <input type="hidden" name="revision" id="answer-revision" value="{{ $attempt->answer_revision }}">
        <div class="assessment-progress"><h2 class="assessment-progress-title">Your questions</h2><span class="assessment-progress-count"><span id="answered-count">0</span> of {{ $questions->count() }} answered</span></div>
        <nav class="assessment-question-nav" aria-label="Jump to a question">
            @foreach($questions as $question)<a class="assessment-question-link" data-question-link="{{ $question['id'] }}" href="#question-{{ $question['id'] }}" aria-label="Go to question {{ $loop->iteration }}">{{ $loop->iteration }}</a>@endforeach
        </nav>
        @foreach($questions as $question)
        <section class="assessment-question-card" id="question-{{ $question['id'] }}" data-question-card="{{ $question['id'] }}">
            <div class="assessment-question-heading"><span class="assessment-question-number">{{ $loop->iteration }}</span><h2>Question {{ $loop->iteration }}</h2></div>
            <div class="assessment-question-body">
                <p class="assessment-question-text">{{ html_entity_decode(strip_tags(preg_replace('/<(?:br\s*\/?|\/p|\/div|\/li|\/tr)\s*>/i', "\n", $question['title'])), ENT_QUOTES, 'UTF-8') }}</p>
                @if($attempt->assessment_snapshot['category'] === 'class_test')
                    <fieldset class="border-0 p-0 m-0"><legend class="visually-hidden">Choose an answer for question {{ $loop->iteration }}</legend>
                    @foreach(['A', 'B', 'C', 'D'] as $option)
                    <label class="assessment-choice"><input type="radio" name="answers[{{ $question['id'] }}]" value="{{ $option }}" @checked(($attempt->answers[$question['id']] ?? '') === $option)><span class="assessment-choice-letter">{{ $option }}.</span><span class="assessment-choice-text">{{ strip_tags($question['option'.$option] ?? '') }}</span></label>
                    @endforeach
                    </fieldset>
                @else
                    <label class="form-label assessment-answer-label" for="answer-{{ $question['id'] }}">Your answer <span class="text-muted fw-normal">· up to 500 words and 15,000 characters</span></label>
                    <textarea class="form-control assessment-answer-box" id="answer-{{ $question['id'] }}" name="answers[{{ $question['id'] }}]" aria-describedby="answer-count-{{ $question['id'] }}" rows="7" placeholder="Write your answer here…">{{ $attempt->answers[$question['id']] ?? '' }}</textarea>
                    <div id="answer-count-{{ $question['id'] }}" class="assessment-answer-counts" aria-live="polite" aria-atomic="true" data-answer-count>
                        <span class="assessment-count-badge" data-word-badge><strong data-word-count>0</strong><span>/ 500 words</span></span>
                        <span class="assessment-count-badge" data-character-badge><strong data-character-count>0</strong><span>/ 15,000 characters</span></span>
                        <span class="assessment-count-warning" data-count-warning hidden>Limit exceeded. Shorten this answer before saving or submitting.</span>
                    </div>
                @endif
            </div>
        </section>
        @endforeach
        <div class="assessment-actions">
            <button class="btn btn-outline-primary" type="button" id="save-answers"><i class="fa fa-save me-1" aria-hidden="true"></i>Save answers</button>
            <button class="btn btn-primary" type="submit" id="submit-assessment"><i class="fa fa-paper-plane me-1" aria-hidden="true"></i>Submit assessment</button>
        </div>
    </form>
    <noscript><p class="alert alert-warning">Automatic saving requires JavaScript. Your answers will only be saved when you submit this form.</p></noscript>
</main>
<script>
(() => {
    const form = document.getElementById('assessment-form');
    const status = document.getElementById('attempt-save-status');
    const indicator = document.getElementById('attempt-save-indicator');
    const error = document.getElementById('attempt-error');
    const revision = document.getElementById('answer-revision');
    const submitButton = document.getElementById('submit-assessment');
    const saveButton = document.getElementById('save-answers');
    const timebox = document.getElementById('attempt-timebox');
    // Detach the countdown from dashboard scroll containers so it remains fixed
    // to the viewport on both desktop and mobile layouts.
    document.body.appendChild(timebox);
    const saveUrl = @json(route('participant.attempt.save', ['attempt' => $attempt->id]));
    const seconds = @json($remainingSeconds);
    const openedAt = performance.now();
    let pending = Promise.resolve();
    let debounce;
    let closing = false;
    let conflict = false;
    let nextDeadlineRetry = 0;
    const questionIds = [...form.querySelectorAll('[data-question-card]')].map(card => card.dataset.questionCard);
    const answers = () => {
        const result = {};
        for (const [name, value] of new FormData(form)) {
            const match = name.match(/^answers\[(\d+)\]$/);
            if (match && value !== '') result[match[1]] = value;
        }
        return result;
    };
    function updateAnswerCounts() {
        for (const field of form.querySelectorAll('textarea')) {
            // Match the server's word count: whitespace-separated words after stripping tags.
            const words = (field.value.replace(/<[^>]*>/g, '').match(/\S+/gu) || []).length;
            const characters = Array.from(field.value).length;
            const invalid = words > 500 || characters > 15000;
            const counter = document.getElementById(field.getAttribute('aria-describedby'));
            counter.querySelector('[data-word-count]').textContent = words.toLocaleString();
            counter.querySelector('[data-character-count]').textContent = characters.toLocaleString();
            for (const [selector, count, limit] of [['[data-word-badge]', words, 500], ['[data-character-badge]', characters, 15000]]) {
                const badge = counter.querySelector(selector);
                badge.classList.toggle('is-near-limit', count >= limit * 0.9 && count <= limit);
                badge.classList.toggle('is-over-limit', count > limit);
            }
            counter.querySelector('[data-count-warning]').hidden = !invalid;
            field.classList.toggle('is-invalid', invalid);
            field.setAttribute('aria-invalid', String(invalid));
            field.setCustomValidity(invalid ? 'Keep this answer within 500 words and 15,000 characters.' : '');
        }
    }
    function updateProgress() {
        updateAnswerCounts();
        const current = answers();
        let count = 0;
        for (const id of questionIds) {
            const answered = Object.prototype.hasOwnProperty.call(current, id) && String(current[id]).trim() !== '';
            const link = form.querySelector(`[data-question-link="${id}"]`);
            link?.classList.toggle('is-answered', answered);
            if (answered) count++;
        }
        document.getElementById('answered-count').textContent = count;
    }
    function setSaveState(label, state = '') {
        status.textContent = label;
        indicator.classList.remove('is-saved', 'is-saving', 'is-error');
        if (state) indicator.classList.add(state);
    }
    async function send(url) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
            body: JSON.stringify({answers: answers(), revision: Number(revision.value)})
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (body.errors?.revision) conflict = true;
            throw new Error(body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'Unable to save. Check your connection and try again.'));
        }
        revision.value = body.revision;
        if (body.submitted) { closing = true; window.location.assign(body.receipt_url); return; }
        setSaveState('Saved at ' + new Date(body.saved_at).toLocaleTimeString(), 'is-saved');
        error.textContent = '';
        error.classList.add('d-none');
    }
    function save() {
        if (closing || conflict || !form.checkValidity()) return pending;
        pending = pending.catch(() => {}).then(async () => {
            if (conflict) return;
            setSaveState('Saving…', 'is-saving');
            try { await send(saveUrl); }
            catch (failure) { setSaveState('Answers not saved', 'is-error'); error.textContent = failure.message; error.classList.remove('d-none'); }
        });
        return pending;
    }
    async function submit(timedOut = false) {
        if (closing || conflict) return;
        updateAnswerCounts();
        if (!timedOut && !form.reportValidity()) return;
        if (!timedOut && !window.confirm('Submit this assessment? Unanswered questions will remain blank.')) return;
        closing = true;
        clearTimeout(debounce);
        submitButton.disabled = true; saveButton.disabled = true;
        await pending;
        if (conflict) { closing = false; submitButton.disabled = false; saveButton.disabled = false; return; }
        setSaveState('Submitting…', 'is-saving');
        try { await send(form.action); }
        catch (failure) {
            error.textContent = failure.message;
            error.classList.remove('d-none');
            setSaveState(timedOut ? 'Time expired · retrying submission' : 'Submission not confirmed · try again', 'is-error');
            closing = false; submitButton.disabled = false; saveButton.disabled = false;
        }
    }
    form.addEventListener('input', () => { updateProgress(); setSaveState('Unsaved changes…', 'is-saving'); clearTimeout(debounce); debounce = setTimeout(save, 1500); });
    form.addEventListener('change', updateProgress);
    saveButton.addEventListener('click', save);
    form.addEventListener('submit', event => { event.preventDefault(); submit(); });
    updateProgress();
    if (seconds !== null) {
        const tick = () => {
            const remaining = Math.max(0, seconds - Math.floor((performance.now() - openedAt) / 1000));
            const hours = Math.floor(remaining / 3600);
            document.getElementById('attempt-timer').textContent = `${String(hours).padStart(2, '0')}:${String(Math.floor(remaining / 60) % 60).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
            timebox.classList.toggle('is-warning', remaining <= 300 && remaining > 60);
            timebox.classList.toggle('is-urgent', remaining <= 60);
            if (remaining === 0 && performance.now() >= nextDeadlineRetry) { nextDeadlineRetry = performance.now() + 10000; submit(true); }
        };
        tick(); setInterval(tick, 1000);
    }
})();
</script>
@endsection
