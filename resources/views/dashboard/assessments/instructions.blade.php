@extends('dashboard.student.trainingsindex')
@section('title', $phase === 'pre' ? 'Pre-test Instructions' : 'Post-test Instructions')
@section('content')
@php($isPreTest = $phase === 'pre')
<style>
.assessment-start {max-width:960px;margin:0 auto;color:#17243a}.assessment-start .phase-banner{padding:22px 24px;border-radius:16px;background:{{ $isPreTest ? '#eff6ff' : '#f2f4ff' }};border:1px solid {{ $isPreTest ? '#bfdbfe' : '#c7d2fe' }}}.assessment-start .phase-label{font-size:.75rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{{ $isPreTest ? '#1d4ed8' : '#4338ca' }}}.assessment-start .phase-banner h1{margin:6px 0 8px;font-size:1.55rem;font-weight:800}.assessment-start .phase-banner p{margin:0;color:#475569;line-height:1.6}.assessment-start .start-card{border:1px solid #e2e8f0;border-radius:16px;box-shadow:0 8px 24px rgba(15,23,42,.06)}.assessment-start .start-action{min-height:48px;padding:11px 20px;font-weight:750;border-radius:11px}
</style>
<div class="container-fluid py-4 assessment-start">
    <div class="phase-banner mb-4">
        <div class="phase-label">{{ $isPreTest ? 'Pre-test · before training' : 'Post-test · after training' }}</div>
        <h1>{{ $isPreTest ? 'You are about to take a pre-test' : 'You are about to take a post-test' }}</h1>
        <p>{{ $isPreTest ? 'This is a before-class assessment to check your starting knowledge. It is separate from the post-tests you take after training.' : 'This is an after-class assessment for your training program. It is separate from the pre-tests you take before training.' }}</p>
    </div>
    <div class="card start-card"><div class="card-body p-4 p-lg-5">
        <h2 class="h4 mb-1">{{ $module->title }}</h2>
        <p class="text-muted">{{ $program->p_name }} · {{ $module->type }}</p>
        <div class="d-flex flex-wrap gap-2 mb-4"><span class="badge bg-light text-dark border p-2">{{ $module->questions()->count() }} questions</span><span class="badge bg-light text-dark border p-2">{{ (int) $module->time > 0 ? $module->time.' minutes' : 'No time limit' }}</span></div>
        <h3 class="h6 fw-bold">Before you begin</h3>
        <ul class="mb-4">
            <li>Your start time and question set are recorded when you select Start assessment.</li>
            <li>Answers save as you work. Check the save indicator before leaving the page.</li>
            <li>Refreshing or reopening the test resumes the same attempt and deadline.</li>
            <li>If time expires, the server submits the answers saved before the deadline. Unanswered questions remain blank.</li>
            @if($module->type !== 'Class Test')<li>Written answers may contain up to 500 words each.</li>@endif
        </ul>
        @if($repeat)<p class="alert alert-info">This is a repeat attempt. Your previous attempts remain in history.</p>@endif
        <form method="POST" action="{{ route('participant.attempt.start', ['phase' => $phase, 'module' => $module->id, 'p_id' => $program->id]) }}">
            @csrf
            <input type="hidden" name="repeat" value="{{ $repeat ? 1 : 0 }}">
            <button class="btn btn-primary start-action" type="submit">Start {{ $isPreTest ? 'pre-test' : 'post-test' }}</button>
        </form>
    </div></div>
</div>
@endsection
