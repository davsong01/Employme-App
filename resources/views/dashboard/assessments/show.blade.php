@extends($layout)
@section('title', 'Assessment History')
@section('content')
<div class="container-fluid py-3">
    <a class="btn btn-outline-secondary mb-3" href="{{ route($routePrefix.'assessment.records.index', ['program' => $program->id, 'participant' => $enrolment->user_id, 'p_id' => $program->id]) }}">Back to assessments</a>
    <div class="card mb-4"><div class="card-body">
        <h1 class="h4">{{ $definition['title'] }} — Details / History</h1>
        <p>{{ $enrolment->user?->name ?? 'Participant #'.$enrolment->user_id }} · {{ $program->p_name }}</p>
        <span class="badge bg-secondary">{{ ucfirst($definition['phase']) }}-test</span>
        <span class="badge bg-light text-dark border">{{ ucfirst($definition['delivery']) }}</span>
        @if($layout === 'dashboard.student.trainingsindex')
        <div class="alert {{ $definition['phase'] === 'pre' ? 'alert-primary' : 'alert-success' }} mt-3 mb-0">
            <strong>{{ $definition['phase'] === 'pre' ? 'Pre-test · before training' : 'Post-test · after training' }}</strong>
            <div>{{ $definition['phase'] === 'pre' ? 'This is a before-class assessment. Post-tests are taken separately after your training.' : 'This is an after-class assessment. Pre-tests are separate and are taken before your training.' }}</div>
        </div>
        @endif
    </div></div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($legacyDataIssues)<div class="alert alert-warning"><strong>Records need review.</strong><ul class="mb-0">@foreach($legacyDataIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>History is retained; score and resit changes are unavailable until these records are reviewed.</div>@endif
    @include('dashboard.assessments.resits-outcome')
    @forelse($records as $record)
    <article class="card mb-4" id="record-{{ $loop->index }}"><div class="card-body">
        <h2 class="h5">{{ ucfirst($record['status']) }}</h2>
        <dl class="row">
            <dt class="col-sm-3">Started</dt><dd class="col-sm-9"><x-assessment-time :value="$record['started_at']" /></dd>
            @if(!empty($record['deadline_at']))<dt class="col-sm-3">Deadline</dt><dd class="col-sm-9"><x-assessment-time :value="$record['deadline_at']" /></dd>@endif
            <dt class="col-sm-3">Submitted</dt><dd class="col-sm-9"><x-assessment-time :value="$record['submitted_at']" /></dd>
            @if($definition['delivery'] === 'offline')
            <dt class="col-sm-3">{{ ($record['completed_on_is_fallback'] ?? false) ? 'Score first recorded (date fallback)' : 'Completed on' }}</dt><dd class="col-sm-9"><x-assessment-time :value="$record['completed_on']" :date-only="true" /></dd>
            @endif
            {{-- <dt class="col-sm-3">Record created</dt><dd class="col-sm-9"><x-assessment-time :value="$record['recorded_at']" /></dd> --}}
            @php($maximumScore = $record['max_score'] ?? $definition['max_score'])
            <dt class="col-sm-3">Recorded score</dt><dd class="col-sm-9">@if($record['score'] !== null){{ is_numeric($record['score']) ? rtrim(rtrim(number_format((float) $record['score'], 2, '.', ''), '0'), '.') : $record['score'] }}@if($maximumScore > 0)/{{ rtrim(rtrim(number_format((float) $maximumScore, 2, '.', ''), '0'), '.') }}@endif @else Not recorded @endif</dd>
        </dl>
        @if($record['feedback'])<h3 class="h6">Feedback</h3><p style="white-space: pre-wrap">{{ strip_tags($record['feedback']) }}</p>@endif
        @if($definition['category'] === 'class_test' && !empty($record['answer_review']))
        <h3 class="h6">Submitted answers</h3>
        @foreach($record['answer_review'] as $answer)
            @include('dashboard.assessments.answer-review', ['answer' => $answer, 'showCorrectAnswer' => $layout !== 'dashboard.student.trainingsindex'])
        @endforeach
        @elseif($record['answers'])
        <h3 class="h6">Submitted answers</h3>
        @foreach($record['answers'] as $questionId => $answer)
            @if(is_numeric($questionId))
            <div class="border rounded p-3 mb-3">
                <p class="fw-bold">{{ strip_tags($record['question_labels'][$questionId] ?? $questions->get($questionId, 'Question #'.$questionId.' — original text unavailable')) }}</p>
                <div style="white-space: pre-wrap; overflow-wrap: anywhere">{{ strip_tags(is_scalar($answer) ? (string) $answer : json_encode($answer)) }}</div>
            </div>
            @endif
        @endforeach
        @endif
        @if($layout !== 'dashboard.student.trainingsindex')
            @include('dashboard.assessments.score-history', ['history' => $record['history'], 'maximumScore' => $maximumScore])
        @endif
    </div></article>
    @empty
    <div class="card"><div class="card-body">No submissions or scores have been recorded for this assessment.</div></div>
    @endforelse
</div>
@endsection
