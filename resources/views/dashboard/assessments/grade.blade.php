<section class="card mb-4"><div class="card-body">
    <h2 class="h5">{{ $definition['delivery'] === 'offline' ? 'Enter / revise score' : 'Mark / revise submission' }}</h2>
    <p class="small text-muted">{{ $form['reference'] }} · Revision {{ $form['revision'] }} · Whole marks, maximum {{ $form['max_score'] }}.
        @if($form['score'] !== null) Current recorded score: {{ $form['score'] }}. @endif</p>
    <form method="POST" action="{{ route($routePrefix.'assessment.records.grade', ['program' => $program->id, 'participant' => $enrolment->user_id, 'assessmentKey' => $definition['key'], 'p_id' => $program->id]) }}">
        @csrf
        <input type="hidden" name="source_reference" value="{{ $form['reference'] }}">
        <input type="hidden" name="token" value="{{ $form['token'] }}">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="score-{{ $index }}">Score</label>
                <input class="form-control" id="score-{{ $index }}" name="score" type="number" min="0" max="{{ $form['max_score'] }}" step="1" value="{{ old('source_reference') === $form['reference'] ? old('score', $form['score']) : $form['score'] }}" required></div>
            <div class="col-12"><label class="form-label" for="feedback-{{ $index }}">Feedback</label>
                <textarea class="form-control" id="feedback-{{ $index }}" name="feedback" rows="3" maxlength="20000">{{ old('source_reference') === $form['reference'] ? old('feedback', $form['feedback']) : $form['feedback'] }}</textarea></div>
            <div class="col-12"><label class="form-label" for="reason-{{ $index }}">Reason for this score entry or revision</label>
                <textarea class="form-control" id="reason-{{ $index }}" name="reason" rows="2" maxlength="2000" required>{{ old('source_reference') === $form['reference'] ? old('reason') : '' }}</textarea></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Save score and history</button></div>
        </div>
    </form>
</div></section>
