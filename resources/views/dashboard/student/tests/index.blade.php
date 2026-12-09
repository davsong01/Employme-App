@extends('dashboard.student.trainingsindex')

@section('title', 'My Tests')

@section('css')
<style>
    .cbt-page .hero {
        background: linear-gradient(135deg, #0f172a 0%, #111827 45%, #0b5ed7 100%);
        color: #fff;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 18px 40px rgba(15, 23, 42, .18);
    }

    .cbt-page .hero .eyebrow {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .35rem .7rem;
        border-radius: 999px;
        background: rgba(255, 255, 255, .12);
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .cbt-page .hero h3 {
        font-weight: 800;
        letter-spacing: -.02em;
    }

    .cbt-page .hero .meta-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .75rem;
    }

    .cbt-page .meta-card,
    .cbt-page .instruction-card,
    .cbt-page .test-card {
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        box-shadow: 0 8px 22px rgba(15, 23, 42, .06);
    }

    .cbt-page .meta-card {
        background: rgba(255, 255, 255, .08);
        color: #fff;
        backdrop-filter: blur(8px);
    }

    .cbt-page .meta-label {
        font-size: .72rem;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: rgba(255, 255, 255, .7);
        font-weight: 700;
    }

    .cbt-page .meta-value {
        font-size: 1.25rem;
        font-weight: 800;
        line-height: 1.1;
    }

    .cbt-page .instruction-card {
        background: #fff;
    }

    .cbt-page .instruction-list li {
        margin-bottom: .55rem;
    }

    .cbt-page .test-card {
        background: #fff;
        height: 100%;
        transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
    }

    .cbt-page .test-card:hover {
        transform: translateY(-2px);
        border-color: #cfe0ff;
        box-shadow: 0 14px 32px rgba(15, 23, 42, .10);
    }

    .cbt-page .test-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #dbeafe, #eff6ff);
        color: #0b5ed7;
    }

    .cbt-page .tag-row {
        display: flex;
        flex-wrap: wrap;
        gap: .35rem;
    }

    .cbt-page .tag-row .badge {
        border-radius: 999px;
        padding: .42rem .65rem;
        font-weight: 700;
        letter-spacing: .02em;
    }

    .cbt-page .resit-deadline {
        background: #fff4df;
        border: 2px solid #e99a16;
        border-left-width: 7px;
        border-radius: 12px;
        color: #633b00;
        padding: .8rem 1rem;
        margin-bottom: 1rem;
    }

    .cbt-page .resit-deadline.is-expired {
        background: #fff0f0;
        border-color: #c62828;
        color: #842029;
    }

    .cbt-page .resit-deadline-title {
        display: block;
        font-size: .78rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .cbt-page .resit-deadline-countdown {
        display: block;
        font-size: 1.05rem;
        font-weight: 800;
        margin-top: .15rem;
    }

    .cbt-page .test-footer {
        margin-top: auto;
    }

    .cbt-page .test-button {
        border-radius: 12px;
        min-height: 46px;
        font-weight: 700;
    }

    .cbt-page .empty-state {
        border: 1px dashed #cbd5e1;
        border-radius: 16px;
        background: #f8fafc;
        padding: 1.5rem;
    }

    .cbt-page .attempt-time-left {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        margin: 0 0 1rem;
        padding: .7rem .85rem;
        border: 1px solid #dbe7f8;
        border-radius: 12px;
        background: #f3f7ff;
        color: #334155;
        font-size: .88rem;
    }
    .cbt-page .attempt-time-left strong { color:#2147b2; font-variant-numeric:tabular-nums; font-size:1rem; }
    .cbt-page .attempt-time-left.is-expired { border-color:#fed7aa; background:#fff7ed; }
    .cbt-page .attempt-time-left.is-expired strong { color:#9a3412; }
</style>
@endsection

@section('content')
@php
    $moduleCount = $modules->count();
    $retakeCount = $modules->where('redo', 1)->count();
    $availableCount = $modules->filter(function ($module) {
        $expiryPassed = !empty($module->expiry) && \Carbon\Carbon::parse($module->expiry)->isPast();

        return (
            ($module->completed == 0 || $module->in_progress) ||
            ($module->redo == 1 && (empty($module->expiry) || !$expiryPassed))
        );
    })->count();
@endphp

<div class="container-fluid py-3 cbt-page">
    <div class="hero mb-4 p-4 p-lg-5">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="eyebrow mb-3">
                    <i class="fa fa-bolt"></i>
                    POST-TESTS · AFTER TRAINING
                </span>
                <h3 class="mb-3">Post-class tests</h3>
                <p class="mb-4 text-white-50">
                    Take these after your classes. They are separate from pre-tests, which are taken before training.
                </p>
                @if($program->hasmock)
                <a class="btn btn-outline-light btn-sm mb-3" href="{{ route('participants.mocks.index', ['p_id' => $program->id]) }}"><i class="fa fa-arrow-left me-1"></i>Go to pre-class tests</a>
                @endif
                <div class="meta-grid">
                    <div class="meta-card p-3">
                        <div class="meta-label">Available</div>
                        <div class="meta-value">{{ $availableCount }}</div>
                    </div>
                    <div class="meta-card p-3">
                        <div class="meta-label">Total Tests</div>
                        <div class="meta-value">{{ $moduleCount }}</div>
                    </div>
                    <div class="meta-card p-3">
                        <div class="meta-label">Retakes</div>
                        <div class="meta-value">{{ $retakeCount }}</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="instruction-card p-3 p-lg-4 bg-white text-dark">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <i class="fa fa-info-circle text-primary"></i>
                        <strong>Test Rules</strong>
                    </div>
                    <ul class="instruction-list mb-0 ps-3">
                        <li>These are post-tests. Take them after the classes; required pre-tests must be completed first.</li>
                        <li>Each test is timed and auto-submits when the timer expires.</li>
                        <li>Certification tests are open-ended.</li>
                        <li>Class tests are multiple choice.</li>
                        <li>Ensure your connection stays stable during the session.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @include('layouts.partials.alerts')

    @if($modules->isEmpty())
        <div class="empty-state text-center">
            <h5 class="mb-2">No post-class tests are available yet</h5>
            <p class="text-muted mb-0">This area is for assessments taken after your classes. New post-tests appear here when they are available.</p>
        </div>
    @else
        <div class="row g-4">
            @foreach($modules as $module)
                @php
                    $expiryPassed = !empty($module->expiry) && \Carbon\Carbon::parse($module->expiry)->isPast();
                    $canStart = (
                        ($module->completed == 0 || $module->in_progress) ||
                        ($module->redo == 1 && (empty($module->expiry) || !$expiryPassed))
                    );
                @endphp
                <div class="col-md-6 col-xl-4">
                    <div class="card test-card h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <div class="d-flex align-items-start justify-content-between mb-3">
                                <div class="test-icon">
                                    <i class="fa fa-list-alt fa-lg"></i>
                                </div>
                                <span class="badge bg-primary">POST-TEST</span>
                            </div>

                            <div class="mb-3">
                                <h5 class="mb-1 fw-bold">{{ $module->title }}</h5>
                                <div class="text-muted small">
                                    {{ $module->type }} assessment
                                </div>
                            </div>

                            <div class="tag-row mb-3">
                                <span class="badge bg-light text-dark border">Questions: {{ $module->questions->count() }}</span>
                                <span class="badge bg-light text-dark border">Time: {{ $module->time }} mins</span>
                                @if(!empty($module->expiry))
                                    <span class="badge {{ $expiryPassed ? 'bg-danger' : 'bg-warning text-dark' }}">
                                        {{ $expiryPassed ? 'Retake expired' : 'Retake active' }}
                                    </span>
                                @endif
                            </div>

                            @if($program->hasresult && ($module->completed || $module->in_progress))
                            <a class="btn btn-outline-primary btn-sm mb-3" href="{{ route('assessment.records.show', ['program' => $program->id, 'participant' => resolveAuthUser()->id, 'assessmentKey' => 'post-module-'.$module->id, 'p_id' => $program->id]) }}">Details / History</a>
                            @endif

                            @if($module->redo == 1 && !empty($module->expiry))
                                <div class="resit-deadline {{ $expiryPassed ? 'is-expired' : '' }}" @if(!$expiryPassed) data-resit-deadline-box @endif>
                                    <span class="resit-deadline-title">{{ $expiryPassed ? 'Retake window expired' : 'Retake deadline — do not miss it' }}</span>
                                    <span class="d-block fw-bold">{{ \Carbon\Carbon::parse($module->expiry)->format('d M Y, h:i A') }}</span>
                                    @unless($expiryPassed)
                                        <span class="resit-deadline-countdown" role="timer" data-resit-countdown="{{ \Carbon\Carbon::parse($module->expiry)->timestamp }}">Calculating time left…</span>
                                    @endunless
                                </div>
                            @endif

                            <div class="test-footer mt-auto">
                                @if($canStart)
                                    @if($module->in_progress)
                                    <div class="attempt-time-left {{ $module->time_left_seconds === 0 ? 'is-expired' : '' }}">
                                        <span><i class="fa fa-clock me-1" aria-hidden="true"></i>Time left</span>
                                        @if($module->time_left_seconds === null)<strong>No time limit</strong>
                                        @else<strong class="cbt-attempt-countdown" data-seconds="{{ $module->time_left_seconds }}" data-expire-url="{{ route('participant.attempt.expire', ['attempt' => $module->active_attempt_id]) }}">{{ $module->time_left_seconds > 0 ? gmdate('H:i:s', $module->time_left_seconds) : 'Submitting saved answers…' }}</strong>@endif
                                    </div>
                                    @endif
                                    <a href="{{ route('participants.tests.show', ['test' => $module->id, 'p_id' => $program->id]) }}"
                                       class="btn btn-primary test-button w-100"
>
                                        <i class="fa fa-play me-1"></i>
                                        {{ $module->in_progress ? 'Continue Post-test' : ($module->redo == 1 ? 'Start Post-test resit' : 'Start Post-test') }}
                                    </a>
                                @else
                                    <a href="{{ route('tests.results', ['p_id' => $program->id]) }}"
                                       class="btn btn-success test-button w-100">
                                        <i class="fa fa-check me-1"></i>
                                        Post-test completed
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
<script>
document.querySelectorAll('.cbt-attempt-countdown').forEach(clock => {
    let seconds = Number(clock.dataset.seconds);
    const box = clock.closest('.attempt-time-left');
    let submitting = false;
    const submitExpired = async () => {
        if (submitting) return;
        submitting = true;
        clock.textContent = 'Submitting saved answers…';
        try {
            const response = await fetch(clock.dataset.expireUrl, {method:'POST', credentials:'same-origin', headers:{'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''}});
            const body = await response.json().catch(() => ({}));
            if (!response.ok || !body.submitted || !body.receipt_url) throw new Error(body.message || 'Submission is still pending.');
            window.location.assign(body.receipt_url);
        } catch (error) {
            clock.textContent = 'Submission pending · retrying';
            submitting = false;
            window.setTimeout(submitExpired, 5000);
        }
    };
    const render = () => {
        if (seconds <= 0) {
            box.classList.add('is-expired');
            submitExpired();
            return;
        }
        const h = Math.floor(seconds / 3600), m = Math.floor(seconds % 3600 / 60), s = seconds % 60;
        clock.textContent = `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        seconds--;
        window.setTimeout(render, 1000);
    };
    render();
});

const renderResitDeadlines = () => document.querySelectorAll('[data-resit-countdown]').forEach(clock => {
    if (clock.dataset.resitReady === '1') return;
    clock.dataset.resitReady = '1';
    const deadline = Number(clock.dataset.resitCountdown) * 1000;
    const render = () => {
        const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
        if (seconds <= 0) {
            clock.textContent = 'Expired';
            clock.closest('[data-resit-deadline-box]')?.classList.add('is-expired');
            return;
        }
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor(seconds % 86400 / 3600);
        const minutes = Math.floor(seconds % 3600 / 60);
        const remainder = seconds % 60;
        const duration = `${days ? `${days}d ` : ''}${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
        clock.textContent = `Time remaining: ${duration}`;
        window.setTimeout(render, 1000);
    };
    render();
});
renderResitDeadlines();
</script>
@endsection
