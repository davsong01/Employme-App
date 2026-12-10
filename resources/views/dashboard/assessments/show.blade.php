@extends($layout)
@section('title', 'Assessment History')
@section('content')
<style>
    .assessment-detail {max-width:1180px;margin:0 auto;color:#17243a}
    .assessment-detail .detail-back {display:inline-flex;align-items:center;gap:8px;color:#64748b;text-decoration:none;font-size:13px;font-weight:600;margin-bottom:18px}
    .assessment-detail .detail-back:hover {color:#2858a5}
    .assessment-detail .detail-hero {background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:26px 30px;margin-bottom:22px;box-shadow:0 3px 12px rgba(15,23,42,.035)}
    .assessment-detail .detail-kicker {font-size:11px;text-transform:uppercase;letter-spacing:.1em;font-weight:700;color:#64748b;margin:0 0 8px}
    .assessment-detail h1 {font-size:26px;letter-spacing:-.025em;margin:0 0 8px;font-weight:700}
    .assessment-detail .detail-participant {font-size:14px;color:#64748b;margin:0 0 18px}
    .assessment-detail .detail-tags {display:flex;gap:8px;flex-wrap:wrap}
    .assessment-detail .detail-tag {display:inline-flex;align-items:center;border:1px solid #dbe2eb;border-radius:999px;padding:5px 10px;background:#f8fafc;color:#475569;font-size:11px;font-weight:650}
    .assessment-detail .submission-card {background:#fff;border:1px solid #dfe6ee;border-radius:14px;margin-bottom:18px;overflow:hidden;box-shadow:0 3px 12px rgba(15,23,42,.035)}
    .assessment-detail .submission-head {display:flex;align-items:center;justify-content:space-between;gap:16px;padding:18px 24px;border-bottom:1px solid #e8edf3;background:#fbfcfe}
    .assessment-detail .submission-title {display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0;font-size:16px;font-weight:700}
    .assessment-detail .submission-status {display:inline-flex;border-radius:999px;background:#edf3fc;color:#2858a5;padding:5px 9px;font-size:10px;font-weight:700;text-transform:capitalize}
    .assessment-detail .resit-badge {display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;background:#fff1e8;color:#b6421d;border:1px solid #ffd7c5;font-size:10px;font-weight:750;text-transform:uppercase;letter-spacing:.04em}
    .assessment-detail .submission-score {font-size:20px;font-weight:750;white-space:nowrap;color:#17243a}
    .assessment-detail .submission-score small {font-size:12px;font-weight:500;color:#94a3b8}
    .assessment-detail .submission-body {padding:22px 24px}
    .assessment-detail .submission-facts {display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-bottom:18px}
    .assessment-detail .fact {padding:12px 14px;background:#f8fafc;border:1px solid #edf1f5;border-radius:9px;min-width:0}
    .assessment-detail .fact-label {display:block;color:#64748b;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;margin-bottom:5px}
    .assessment-detail .fact-value {font-size:12px;color:#26354a;line-height:1.5;overflow-wrap:anywhere}
    .assessment-detail .resit-details {padding:16px 18px;margin:0 0 20px;border:1px solid #ffd7c5;border-left:4px solid #e66a3a;border-radius:9px;background:#fff9f5}
    .assessment-detail .resit-details h3 {font-size:13px;font-weight:750;color:#983719;margin:0 0 12px}
    .assessment-detail .resit-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px 22px}
    .assessment-detail .resit-item-label {display:block;font-size:10px;color:#9a5b43;text-transform:uppercase;font-weight:700;letter-spacing:.05em;margin-bottom:3px}
    .assessment-detail .resit-item-value {font-size:12px;color:#573326;line-height:1.5;overflow-wrap:anywhere}
    .assessment-detail .resit-reason {grid-column:1/-1}
    .assessment-detail .section-heading {font-size:14px;font-weight:700;margin:20px 0 10px}
    .assessment-detail .answer-card {border:1px solid #e2e8f0;border-radius:9px;padding:14px;margin-bottom:10px}
    .assessment-detail .answer-card p {margin-bottom:7px}
    .assessment-detail .detail-empty {background:#fff;border:1px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#64748b}
    @media(max-width:640px) {
        .assessment-detail .detail-hero {padding:20px}
        .assessment-detail h1 {font-size:22px}
        .assessment-detail .submission-head {align-items:flex-start;padding:16px;flex-direction:column}
        .assessment-detail .submission-body {padding:17px 16px}
        .assessment-detail .submission-facts {grid-template-columns:repeat(2,minmax(0,1fr))}
        .assessment-detail .fact {padding:10px}
        .assessment-detail .resit-details {padding:14px}
    }
</style>
<div class="container-fluid py-4 assessment-detail">
    <a class="detail-back" href="{{ route($routePrefix.'assessment.records.index', ['program' => $program->id, 'participant' => $enrolment->user_id, 'p_id' => $program->id]) }}"><span aria-hidden="true">←</span> Back to assessments</a>

    <header class="detail-hero">
        <p class="detail-kicker">Assessment record · History</p>
        <h1>{{ $definition['title'] }}</h1>
        <p class="detail-participant">{{ $enrolment->user?->name ?? 'Participant #'.$enrolment->user_id }} <span aria-hidden="true">·</span> {{ $program->p_name }}</p>
        <div class="detail-tags">
            <span class="detail-tag">{{ ucfirst($definition['phase']) }}-test</span>
            <span class="detail-tag">{{ ucfirst($definition['delivery']) }} assessment</span>
            <span class="detail-tag">{{ $records->count() }} {{ $records->count() === 1 ? 'submission' : 'submissions' }}</span>
        </div>
    </header>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($legacyDataIssues)<div class="alert alert-warning"><strong>Records need review.</strong><ul class="mb-0">@foreach($legacyDataIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>History is retained; score and resit changes are unavailable until these records are reviewed.</div>@endif

    @include('dashboard.assessments.resits-outcome')

    @forelse($records as $record)
        @php
            $maximumScore = $record['max_score'] ?? $definition['max_score'];
            $isResit = $record['is_resit'] ?? false;
            $resitGrant = $record['resit_grant'] ?? null;
            $shownScore = $record['score'] !== null ? (is_numeric($record['score']) ? rtrim(rtrim(number_format((float) $record['score'], 2, '.', ''), '0'), '.') : $record['score']) : null;
            $shownMaximum = ($maximumScore ?? 0) > 0 ? rtrim(rtrim(number_format((float) $maximumScore, 2, '.', ''), '0'), '.') : null;
        @endphp
        <article class="submission-card" id="record-{{ $loop->index }}">
            <header class="submission-head">
                <h2 class="submission-title">
                    Submission {{ $record['attempt_number'] ?? $loop->iteration }}
                    <span class="submission-status">{{ ucfirst($record['status']) }}</span>
                    @if($isResit)<span class="resit-badge"><span aria-hidden="true">↻</span> Resit taken</span>@endif
                </h2>
                <div class="submission-score">{{ $shownScore ?? '—' }}@if($shownMaximum)<small> / {{ $shownMaximum }}</small>@endif</div>
            </header>

            <div class="submission-body">
                <div class="submission-facts">
                    <div class="fact"><span class="fact-label">Started</span><span class="fact-value"><x-assessment-time :value="$record['started_at']" /></span></div>
                    @if(!empty($record['deadline_at']))<div class="fact"><span class="fact-label">Deadline</span><span class="fact-value"><x-assessment-time :value="$record['deadline_at']" /></span></div>@endif
                    <div class="fact"><span class="fact-label">Submitted</span><span class="fact-value"><x-assessment-time :value="$record['submitted_at']" /></span></div>
                    @if($definition['delivery'] === 'offline')
                        <div class="fact"><span class="fact-label">{{ ($record['completed_on_is_fallback'] ?? false) ? 'Score first recorded · date fallback' : 'Completed on' }}</span><span class="fact-value"><x-assessment-time :value="$record['completed_on']" :date-only="true" /></span></div>
                    @endif
                </div>

                @if($isResit)
                    <section class="resit-details" aria-label="Resit details">
                        <h3>Resit details</h3>
                        @if($resitGrant)
                            <div class="resit-grid">
                                <div><span class="resit-item-label">Authorization</span><span class="resit-item-value">#{{ $resitGrant->id }} · {{ ucwords(str_replace('_', ' ', $resitGrant->state)) }}</span></div>
                                <div><span class="resit-item-label">Authorized by</span><span class="resit-item-value">{{ $resitGrant->authorizer_name }}@if($resitGrant->authorizer_role) · {{ $resitGrant->authorizer_role }}@endif</span></div>
                                <div><span class="resit-item-label">Authorized on</span><span class="resit-item-value"><x-assessment-time :value="$resitGrant->created_at" /></span></div>
                                <div><span class="resit-item-label">Complete by</span><span class="resit-item-value"><x-assessment-time :value="$resitGrant->expires_at" /></span></div>
                                <div class="resit-reason"><span class="resit-item-label">Reason</span><span class="resit-item-value">{{ $resitGrant->reason ?: 'No reason recorded' }}</span></div>
                            </div>
                        @else
                            <p class="mb-0 small">This attempt was taken under a repeat policy. No separate resit authorization record is linked.</p>
                        @endif
                    </section>
                @endif

                @if($record['feedback'])<h3 class="section-heading">Feedback</h3><p style="white-space:pre-wrap">{{ strip_tags($record['feedback']) }}</p>@endif
                @if($definition['category'] === 'class_test' && !empty($record['answer_review']))
                    <h3 class="section-heading">Submitted answers</h3>
                    @foreach($record['answer_review'] as $answer)
                        @include('dashboard.assessments.answer-review', ['answer' => $answer, 'showCorrectAnswer' => $layout !== 'dashboard.student.trainingsindex'])
                    @endforeach
                @elseif($record['answers'])
                    <h3 class="section-heading">Submitted answers</h3>
                    @foreach($record['answers'] as $questionId => $answer)
                        @if(is_numeric($questionId))
                            <div class="answer-card">
                                <p class="fw-bold">{{ strip_tags($record['question_labels'][$questionId] ?? $questions->get($questionId, 'Question #'.$questionId.' — original text unavailable')) }}</p>
                                <div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ strip_tags(is_scalar($answer) ? (string) $answer : json_encode($answer)) }}</div>
                            </div>
                        @endif
                    @endforeach
                @endif
                @if($layout !== 'dashboard.student.trainingsindex')
                    @include('dashboard.assessments.score-history', ['history' => $record['history'], 'maximumScore' => $maximumScore])
                @endif
            </div>
        </article>
    @empty
        <div class="detail-empty">No submissions or scores have been recorded for this assessment.</div>
    @endforelse
</div>
@endsection
