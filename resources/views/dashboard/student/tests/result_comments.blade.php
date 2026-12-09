@extends('dashboard.student.trainingsindex')
@section('title', 'Assessment feedback')
@section('content')
<div class="container-fluid py-4" style="max-width:1000px">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4 p-lg-5">
            <div class="text-uppercase small fw-bold text-primary mb-2">{{ $program->p_name }}</div>
            <h1 class="h3 mb-4">Assessment feedback</h1>

            <div class="d-grid gap-3">
                @forelse($feedbackGroups as $feedback)
                    <section class="p-4 rounded-3 border bg-light">
                        <h2 class="h5 mb-3">{{ $feedback['title'] }}</h2>
                        @if(trim(strip_tags((string) $feedback['facilitator_feedback'])) !== '')
                            <div class="mb-3">
                                <h3 class="h6 text-primary mb-2">Facilitator Feedback</h3>
                                <div style="white-space:pre-wrap">{{ trim(strip_tags((string) $feedback['facilitator_feedback'])) }}</div>
                            </div>
                        @endif
                        @if(trim(strip_tags((string) $feedback['grader_feedback'])) !== '')
                            <div>
                                <h3 class="h6 text-primary mb-2">Grader Feedback</h3>
                                <div style="white-space:pre-wrap">{{ trim(strip_tags((string) $feedback['grader_feedback'])) }}</div>
                            </div>
                        @endif
                    </section>
                @empty
                    <p class="text-muted mb-0">No written feedback is available for this program.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
