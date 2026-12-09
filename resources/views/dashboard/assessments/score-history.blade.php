@once
<style>
.assessment-score-history {margin-top:28px;color:#17243a}
.assessment-score-history .score-history-heading {display:flex;align-items:center;gap:10px;margin-bottom:20px}
.assessment-score-history .score-history-heading h3 {margin:0;font-size:17px;font-weight:650;color:#17243a}
.assessment-score-history .score-history-count {font-size:11px;font-weight:600;padding:3px 8px;border-radius:6px;color:#64748b;background:#f1f5f9}
.assessment-score-history .score-history-list {list-style:none;margin:0;padding:0;position:relative}
.assessment-score-history .score-history-list::before {content:'';position:absolute;left:18px;top:20px;bottom:20px;border-left:1px solid #e2e8f0}
.assessment-score-history .score-change {display:grid;grid-template-columns:38px minmax(0,1fr);gap:14px;position:relative;margin-bottom:18px}
.assessment-score-history .score-change:last-child {margin-bottom:0}
.assessment-score-history .score-change-avatar {width:38px;height:38px;border:3px solid white;border-radius:50%;background:#edf3fc;color:#2858a5;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;position:relative;z-index:1}
.assessment-score-history .score-change-content {border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;background:#fff;min-width:0}
.assessment-score-history .score-change-top {display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:17px}
.assessment-score-history .score-change-identity {display:flex;align-items:center;flex-wrap:wrap;gap:7px}
.assessment-score-history .score-change-name {font-size:13px;font-weight:650;color:#17243a}
.assessment-score-history .score-change-role {font-size:10px;background:#f1f5f9;color:#64748b;padding:3px 6px;border-radius:4px;font-weight:500}
.assessment-score-history .score-change-event {font-size:11px;color:#64748b;margin-top:5px}
.assessment-score-history .score-change-time {font-size:11px;color:#64748b;white-space:nowrap;padding-top:2px}
.assessment-score-history .score-change-values {display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.assessment-score-history .score-change-value {min-width:95px;border-radius:7px;padding:10px 14px;background:#f8fafc}
.assessment-score-history .score-change-value-label {display:block;font-size:10px;color:#64748b;margin-bottom:4px}
.assessment-score-history .score-change-number {font-size:23px;line-height:1.1;font-weight:650;letter-spacing:-.02em;color:#475569}
.assessment-score-history .score-change-number small {font-size:12px;font-weight:400;color:#94a3b8;letter-spacing:0}
.assessment-score-history .score-change-value-new {background:#edf3fc}
.assessment-score-history .score-change-value-new .score-change-number {color:#2858a5}
.assessment-score-history .score-change-arrow {color:#94a3b8;font-size:20px}
.assessment-score-history .score-change-delta {font-size:11px;font-weight:600;padding:5px 8px;border-radius:5px;background:#f1f5f9;color:#64748b}
.assessment-score-history .score-change-delta-positive {color:#23734b;background:#eaf6ef}
.assessment-score-history .score-change-delta-negative {color:#a12c3a;background:#fceef0}
.assessment-score-history .score-change-total {display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12px;color:#64748b;margin-top:16px}
.assessment-score-history .score-change-total strong {color:#334155;font-weight:600}
.assessment-score-history .score-change-passmark {font-size:10px;border-left:1px solid #e2e8f0;padding-left:8px}
.assessment-score-history .score-change-note,.assessment-score-history .score-change-feedback {font-size:12px;line-height:1.7;overflow-wrap:anywhere;margin:14px 0 0}
.assessment-score-history .score-change-feedback {padding:12px 14px;background:#f8fafc;border-radius:6px;color:#334155;white-space:pre-wrap}
.assessment-score-history .score-change-feedback-label {display:block;font-size:10px;font-weight:650;color:#64748b;margin-bottom:3px}
.assessment-score-history details {font-size:11px;color:#64748b;margin-top:13px}
.assessment-score-history summary {cursor:pointer;display:list-item}
.assessment-score-history .score-change-audit {display:flex;gap:14px;flex-wrap:wrap;padding-top:9px;font-size:11px;color:#64748b}
.assessment-score-history .score-history-empty {padding:16px 18px;border:1px dashed #dbe2eb;border-radius:8px;font-size:12px;color:#64748b}
@media(max-width:767px) {.assessment-score-history .score-change {grid-template-columns:30px minmax(0,1fr);gap:9px}.assessment-score-history .score-change-avatar {width:30px;height:30px;font-size:10px}.assessment-score-history .score-history-list::before {left:14px}.assessment-score-history .score-change-content {padding:14px}.assessment-score-history .score-change-top {display:block}.assessment-score-history .score-change-time {margin-top:8px;white-space:normal}.assessment-score-history .score-change-values {gap:8px}.assessment-score-history .score-change-value {min-width:78px;padding:9px 11px}.assessment-score-history .score-change-delta {margin-top:2px}.assessment-score-history .score-change-number {font-size:21px}}
</style>
@endonce
@php
    $formatScore = static fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
@endphp
<section class="assessment-score-history" aria-label="Score changes">
    <header class="score-history-heading"><h3>Score changes</h3><span class="score-history-count">{{ $history->count() }} {{ $history->count() === 1 ? 'update' : 'updates' }}</span></header>
    @if($history->isEmpty())
        <div class="score-history-empty">No score changes recorded.</div>
    @else
    <ol class="score-history-list">
        @foreach($history->sortByDesc('revision') as $change)
        @php
            $scoreChanged = $change->previous_score === null || (float) $change->previous_score !== (float) $change->new_score;
            $newFacilitatorFeedback = trim(strip_tags($change->context['new_facilitator_feedback'] ?? ''));
            $oldFacilitatorFeedback = trim(strip_tags($change->context['previous_facilitator_feedback'] ?? ''));
            $facilitatorFeedbackChanged = ($change->context['previous_facilitator_feedback'] ?? null) !== ($change->context['new_facilitator_feedback'] ?? null);
            $feedbackChanged = $change->previous_feedback !== $change->new_feedback || $facilitatorFeedbackChanged;
            $automatic = $change->actor_role === 'System';
            $event = $automatic ? 'Automatically scored' : ($scoreChanged ? ($change->previous_score === null ? 'Score recorded' : 'Score updated') : ($feedbackChanged ? 'Feedback updated' : 'Record updated'));
            $delta = $change->previous_score !== null ? (float) $change->new_score - (float) $change->previous_score : null;
            $initials = collect(preg_split('/\s+/u', trim($change->actor_name)))->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
            $role = $change->actor_role === 'Admin' ? 'Administrator' : $change->actor_role;
            $systemReason = ($change->context['reason_source'] ?? null) === 'system' || $change->reason === 'Score or feedback saved through View/Update.';
            $newFeedback = trim(strip_tags($change->new_feedback ?? ''));
            $oldFeedback = trim(strip_tags($change->previous_feedback ?? ''));
        @endphp
        <li class="score-change" data-score-revision="{{ $change->revision }}">
            <span class="score-change-avatar" aria-hidden="true">{{ $automatic ? '✓' : $initials }}</span>
            <div class="score-change-content">
                <div class="score-change-top">
                    <div>
                        <div class="score-change-identity"><span class="score-change-name">{{ $change->actor_name }}</span><span class="score-change-role">{{ $role }}</span></div>
                        <div class="score-change-event">{{ $event }}@if($loop->first) · Latest update @endif</div>
                        @if(isset($change->context['performed_by']))<div class="score-change-event">Performed by {{ $change->context['performed_by']['name'] }} using staff impersonation.</div>@endif
                    </div>
                    <div class="score-change-time"><x-assessment-time :value="$change->changed_at" :show-timezone="false" /></div>
                </div>
                <div class="score-change-values">
                    <div class="score-change-value"><span class="score-change-value-label">Previous score</span><span class="score-change-number">{{ $formatScore($change->previous_score) }}</span></div>
                    <span class="score-change-arrow" aria-label="changed to">→</span>
                    <div class="score-change-value score-change-value-new"><span class="score-change-value-label">New score</span><span class="score-change-number">{{ $formatScore($change->new_score) }}@if(($maximumScore ?? 0) > 0)<small> / {{ $formatScore($maximumScore) }}</small>@endif</span></div>
                    @if($delta !== null && $delta != 0)<span class="score-change-delta {{ $delta > 0 ? 'score-change-delta-positive' : 'score-change-delta-negative' }}">{{ $delta > 0 ? '+' : '' }}{{ $formatScore($delta) }} {{ abs($delta) == 1 ? 'point' : 'points' }}</span>@endif
                </div>
                @if(isset($change->context['new_total']))
                <div class="score-change-total"><span>Program total</span><strong>{{ $formatScore($change->context['previous_total'] ?? null) }} → {{ $formatScore($change->context['new_total']) }}</strong>@if(isset($change->context['passmark']))<span class="score-change-passmark">Pass mark {{ $formatScore($change->context['passmark']) }}</span>@endif</div>
                @endif
                @if(!$systemReason && !$automatic && $change->reason)<p class="score-change-note">{{ $change->reason }}</p>@endif
                @if($newFeedback !== '')
                <div class="score-change-feedback"><span class="score-change-feedback-label">Grader Feedback</span>{{ $newFeedback }}</div>
                @elseif($oldFeedback !== '' && $feedbackChanged)
                <p class="score-change-note">Feedback removed.</p>
                @endif
                @if($oldFeedback !== '' && $feedbackChanged)
                <details><summary>Previous feedback</summary><div class="score-change-feedback">{{ $oldFeedback }}</div></details>
                @endif
                @if($newFacilitatorFeedback !== '')
                <div class="score-change-feedback"><span class="score-change-feedback-label">Facilitator Feedback</span>{{ $newFacilitatorFeedback }}</div>
                @elseif($oldFacilitatorFeedback !== '' && $facilitatorFeedbackChanged)
                <p class="score-change-note">Facilitator feedback removed.</p>
                @endif
                @if($oldFacilitatorFeedback !== '' && $facilitatorFeedbackChanged)
                <details><summary>Previous facilitator feedback</summary><div class="score-change-feedback">{{ $oldFacilitatorFeedback }}</div></details>
                @endif
                @if(isset($change->context['new_completed_on']) && ($change->context['previous_completed_on'] ?? null) !== $change->context['new_completed_on'])
                <p class="score-change-note">Completion date: <x-assessment-time :value="$change->context['previous_completed_on'] ?? null" :date-only="true" /> → <x-assessment-time :value="$change->context['new_completed_on']" :date-only="true" /></p>
                @endif
                <details><summary>Audit details</summary><div class="score-change-audit"><span>Revision {{ $change->revision }}</span>@if($change->actor_id > 0)<span>{{ ($change->context['actor_model'] ?? null) === \App\Models\Admin::class ? 'Staff' : 'Account' }} #{{ $change->actor_id }}</span>@endif @if(isset($change->context['performed_by']))<span>Operator: {{ $change->context['performed_by']['name'] }} · Staff #{{ $change->context['performed_by']['id'] }}</span>@endif</div></details>
            </div>
        </li>
        @endforeach
    </ol>
    @endif
</section>
