<div class="modal-header"><h2 class="modal-title h5" id="assessmentMarkingTitle">Update Test Scores</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body">
    <h3 class="h4 text-success mb-4">Update Scores for: {{ $enrolment->user->name }}</h3>
    <div class="alert alert-danger" data-marking-errors role="alert" hidden></div>
    @if($issues)
        <div class="alert alert-warning">These records need review before scores can be changed. Existing history has been retained.</div>
    @else
    @if(count($entries))
    <form method="POST" data-assessment-action="marking" data-record="{{ $enrolment->id }}" action="{{ route($routePrefix.'assessment.marking.save', ['program' => $program->id, 'participant' => $enrolment->user_id]) }}">
        @csrf
        <div class="row g-4">
            <div class="col-md-6">
                <h4 class="h6 text-danger">Training details</h4>
                <label class="form-label" for="marking-training">Training</label><input id="marking-training" class="form-control mb-3" value="{{ $program->p_name }}" disabled>
                <label class="form-label" for="marking-passmark">Pass Mark Set</label><input id="marking-passmark" class="form-control" value="{{ $program->scoresettings?->passmark }}" disabled>
            </div>
            <div class="col-md-6">
                @foreach($entries as $entry)
                    @if($entry['definition']['delivery'] === 'offline')
                        @if($entry['form']) @include('dashboard.assessments.marking-input') @else <p class="text-muted">{{ $entry['definition']['title'] }}: {{ $entry['notice'] }}</p> @endif
                    @endif
                @endforeach
            </div>
        </div>
        @foreach($entries as $entry)
            @if($entry['definition']['category'] === 'certification')
            <section class="mt-4">
                <h4 class="h5 text-danger">Certificate Test Submission</h4>
                <p>Please go through this user's attempt and grade the user with the grade box below.</p>
                @if($entry['record'])
                    @foreach($entry['record']['answers'] as $questionId => $answer)
                        @if(is_numeric($questionId))
                        <div class="border rounded p-3 mb-3">
                            <p class="fw-bold text-primary">{{ $entry['definition']['title'] }}, Question {{ $loop->iteration }}</p>
                            <p class="fw-bold">{{ strip_tags($entry['record']['question_labels'][$questionId] ?? $entry['questions']->get($questionId, 'Question #'.$questionId)) }}</p>
                            <div style="white-space:pre-wrap;overflow-wrap:anywhere;background:#f0f8ff;border-left:4px solid #007bff;padding:10px"><strong class="text-success">Participant's Answer:</strong><br>{{ strip_tags(is_scalar($answer) ? (string) $answer : json_encode($answer)) }}</div>
                        </div>
                        @endif
                    @endforeach
                @endif
                @if($entry['form']) @include('dashboard.assessments.marking-input') @else <p class="text-muted">{{ $entry['notice'] }}</p> @endif
            </section>
            @endif
        @endforeach
        <div class="border-top pt-3 mt-3">
            <button class="btn btn-primary w-100" type="submit">Submit</button>
        </div>
    </form>
    @endif
    @endif
</div>
