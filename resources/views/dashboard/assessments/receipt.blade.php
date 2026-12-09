@extends('dashboard.student.trainingsindex')
@section('title', $attempt->assessment_snapshot['phase'] === 'pre' ? 'Pre-test Submitted' : 'Post-test Submitted')
@section('content')
@php($isPreTest = $attempt->assessment_snapshot['phase'] === 'pre')
<div class="container-fluid py-4" style="max-width:1000px;margin:0 auto">
<div class="alert {{ $isPreTest ? 'alert-primary' : 'alert-success' }} border-0 rounded-4 p-4 mb-4">
    <div class="small fw-bold text-uppercase mb-2" style="letter-spacing:.08em">{{ $isPreTest ? 'PRE-TEST · BEFORE TRAINING' : 'POST-TEST · AFTER TRAINING' }}</div>
    <h1 class="h3 fw-bold mb-2">{{ $isPreTest ? 'Pre-test submitted' : 'Post-test submitted' }}</h1>
    <p class="mb-0">{{ $isPreTest ? 'Your before-class assessment has been saved. This is separate from post-tests taken after your training.' : 'Your after-class assessment has been saved as part of your training program.' }}</p>
</div>
<div class="card"><div class="card-body p-4">
    <h2 class="h5">{{ $attempt->assessment_snapshot['title'] }}</h2>
    @if(!$isPreTest && $attempt->assessment_snapshot['category'] === 'class_test' && $attempt->score !== null)
    @php($maximumScore = (float) data_get($attempt->assessment_snapshot, 'max_score', 0))
    <div class="rounded-4 border bg-light p-3 p-md-4 my-4">
        <div class="small text-muted text-uppercase fw-bold mb-1" style="letter-spacing:.07em">Automatically scored</div>
        <div class="d-flex align-items-baseline gap-2"><strong class="display-6 fw-bold text-primary">{{ rtrim(rtrim(number_format((float) $attempt->score, 2, '.', ''), '0'), '.') }}</strong>@if($maximumScore > 0)<span class="fs-4 text-muted">/ {{ rtrim(rtrim(number_format($maximumScore, 2, '.', ''), '0'), '.') }}</span>@endif</div>
    </div>
    @elseif(!$isPreTest && $attempt->assessment_snapshot['category'] === 'certification')
    <div class="alert alert-info mt-3 mb-4">Your written answers are awaiting facilitator marking. The score will appear here when marking is complete.</div>
    @endif
    <dl class="row">
        {{-- <dt class="col-sm-3">Attempt reference</dt><dd class="col-sm-9">{{ $attempt->id }}</dd> --}}
        <dt class="col-sm-3">Started</dt><dd class="col-sm-9">{{ $attempt->started_at->format('d M Y, H:i:s') }}</dd>
        <dt class="col-sm-3">Submitted</dt><dd class="col-sm-9">{{ $attempt->submitted_at->format('d M Y, H:i:s') }}</dd>
        <dt class="col-sm-3">Submission</dt><dd class="col-sm-9">{{ $attempt->submission_method === 'deadline' ? 'Time expired — saved answers submitted by the server' : 'Submitted by you' }}</dd>
    </dl>
    <a class="btn btn-primary" href="{{ route($isPreTest ? 'participants.mocks.index' : 'participants.tests.index', ['p_id' => $program->id]) }}">{{ $isPreTest ? 'Back to pre-tests' : 'Back to post-tests' }}</a>
    @if($program->hasresult && !$isPreTest)<a class="btn btn-outline-primary" href="{{ route('assessment.records.show', ['program' => $program->id, 'participant' => $attempt->user_id, 'assessmentKey' => $attempt->assessment_snapshot['phase'].'-module-'.$attempt->assessment_snapshot['module_id'], 'p_id' => $program->id]) }}">Details / History</a>@endif
</div></div></div>
@endsection
