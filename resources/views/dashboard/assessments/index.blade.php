@extends($layout)
@section('title', 'Test History')
@section('content')
<style>
.assessment-history {color:#17243a;max-width:1400px;margin:0 auto}
.assessment-history .history-back {display:inline-flex;align-items:center;gap:7px;color:#516177;text-decoration:none;font-size:13px;margin-bottom:20px}
.assessment-history .history-heading {display:flex;align-items:flex-start;justify-content:space-between;gap:20px;margin-bottom:24px}
.assessment-history .history-eyebrow {font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#64748b;margin:0 0 8px}
.assessment-history h1 {font-size:27px;letter-spacing:-.025em;margin:0 0 8px;color:#17243a}
.assessment-history .history-program {color:#64748b;font-size:14px;line-height:1.6;max-width:800px;margin:0}
.assessment-history .history-counts {display:flex;gap:28px;flex-wrap:wrap;border-top:1px solid #e2e8f0;padding:20px 0 24px}
.assessment-history .history-count {min-width:100px}
.assessment-history .history-count strong {font-size:25px;line-height:1.1;display:block;color:#17243a}
.assessment-history .history-count span {font-size:12px;color:#64748b;display:block;margin-top:6px}
.assessment-history .history-surface {background:white;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 3px 12px rgba(15,23,42,.035)}
.assessment-history .history-tabs {display:flex;gap:6px;flex-wrap:wrap;padding:16px 20px;border-bottom:1px solid #e2e8f0;background:#fff}
.assessment-history .history-tab {appearance:none;background:transparent;border:1px solid transparent;border-radius:7px;color:#64748b;font:inherit;font-size:13px;font-weight:600;padding:9px 13px;cursor:pointer}
.assessment-history .history-tab[aria-selected=true] {background:#edf3fc;border-color:#dbe7f8;color:#2858a5}
.assessment-history .history-tab span {font-size:11px;margin-left:6px;border-radius:5px;background:#f1f5f9;padding:2px 6px;color:#64748b}
.assessment-history .history-panel-heading {padding:22px 24px 12px}
.assessment-history .history-panel-heading h2 {font-size:17px;margin:0 0 5px}
.assessment-history .history-panel-heading p {font-size:12px;color:#64748b;margin:0}
.assessment-history .history-table {width:100%;border-collapse:collapse;min-width:690px;font-size:13px;margin:0}
.assessment-history .history-table th {background:#f8fafc;color:#64748b;font-size:10px;letter-spacing:.065em;text-transform:uppercase;font-weight:700;padding:12px 24px;border-bottom:1px solid #e2e8f0;text-align:left}
.assessment-history .history-table td {padding:19px 24px;border-bottom:1px solid #edf1f5;vertical-align:middle}
.assessment-history .history-table tr:last-child td {border-bottom:0}
.assessment-history .history-table tbody tr:hover {background:#fafcff}
.assessment-history .history-assessment-title {font-weight:650;font-size:14px;display:block;color:#17243a;margin-bottom:5px}
.assessment-history .history-kind {color:#64748b;font-size:11px;margin-right:8px}
.assessment-history .history-state {font-size:10px;font-weight:600;display:inline-block;padding:3px 7px;border-radius:5px;background:#f1f5f9;color:#64748b}
.assessment-history .history-state-marked {background:#eaf6ef;color:#23734b}
.assessment-history .history-state-awaiting_marking,.assessment-history .history-state-awaiting_approval {background:#fff4de;color:#8a610a}
.assessment-history .history-state-in_progress {background:#edf3fc;color:#2858a5}
.assessment-history .history-score {font-size:18px;font-weight:650;white-space:nowrap;color:#17243a}
.assessment-history .history-score small {font-size:12px;font-weight:400;color:#94a3b8}
.assessment-history .history-secondary {font-size:11px;color:#64748b;margin-top:4px;line-height:1.5}
.assessment-history .history-action {display:inline-flex;align-items:center;gap:8px;color:#2858a5;text-decoration:none;font-size:12px;font-weight:600;white-space:nowrap;padding:7px 11px;border:1px solid #dbe7f8;border-radius:6px;background:#fff}
.assessment-history .history-action:hover {background:#edf3fc;color:#19417f}
.assessment-history .history-no-records {font-size:12px;color:#94a3b8;white-space:nowrap}
.assessment-history .history-empty {padding:36px 24px;color:#64748b;text-align:center}
@media(max-width:767px) {.assessment-history h1 {font-size:23px}.assessment-history .history-heading {display:block}.assessment-history .history-counts {gap:24px}.assessment-history .history-tabs {padding:12px;gap:3px}.assessment-history .history-tab {padding:8px 9px}.assessment-history .history-panel-heading {padding:18px 16px 12px}.assessment-history .history-table th,.assessment-history .history-table td {padding-left:16px;padding-right:16px}}
@media(max-width:767px) {
    .assessment-history .history-counts {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
    .assessment-history .history-count {min-width:0}.assessment-history .history-count strong {font-size:23px}.assessment-history .history-count span {font-size:11px}
    .assessment-history .history-table {min-width:0;display:block}.assessment-history .history-table thead {display:none}.assessment-history .history-table tbody {display:block}
    .assessment-history .history-table tbody tr {display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:20px 16px;border-bottom:1px solid #edf1f5}
    .assessment-history .history-table tbody tr:last-child {border-bottom:0}
    .assessment-history .history-table td {display:block;padding:0;border:0}
    .assessment-history .history-table td:first-child,.assessment-history .history-table td:nth-child(4),.assessment-history .history-table td:last-child {grid-column:1/-1}
    .assessment-history .history-table td:nth-child(2)::before {content:'Score'}
    .assessment-history .history-table td:nth-child(3)::before {content:'History'}
    .assessment-history .history-table td:nth-child(4)::before {content:'Last score change'}
    .assessment-history .history-table td:nth-child(2)::before,.assessment-history .history-table td:nth-child(3)::before,.assessment-history .history-table td:nth-child(4)::before {display:block;font-size:10px;color:#64748b;margin-bottom:5px}
    .assessment-history .history-table td.history-editor-empty {display:none}
    .assessment-history .history-table td:last-child {text-align:left!important}
    .assessment-history .history-action {width:100%;justify-content:space-between}
}
</style>
<div class="container-fluid py-4"><div class="assessment-history">
    @if($layout === 'dashboard.admin.index')
    <a class="history-back" href="{{ route($routePrefix.'assessment.gradebook', ['program_id' => $program->id]) }}"><i class="fa fa-arrow-left" aria-hidden="true"></i> Back to results</a>
    @else
    <a class="history-back" href="{{ route('participants.tests.index', ['p_id' => $program->id]) }}"><i class="fa fa-arrow-left" aria-hidden="true"></i> Back to tests</a>
    @endif
    <header class="history-heading">
        <div><p class="history-eyebrow">Test history</p><h1>{{ $enrolment->user?->name ?? 'Participant #'.$enrolment->user_id }}</h1><p class="history-program">{{ $program->p_name }}</p></div>
    </header>
    <div class="history-counts">
        <div class="history-count"><strong>{{ number_format($overview['assessment_count']) }}</strong><span>Tests &amp; exercises</span></div>
        <div class="history-count"><strong>{{ number_format($overview['record_count']) }}</strong><span>History records</span></div>
        <div class="history-count"><strong>{{ number_format($overview['change_count']) }}</strong><span>Score changes</span></div>
    </div>
    @if($overview['groups']->isNotEmpty())
    <div class="history-surface" id="assessment-history-overview">
        <div class="history-tabs" role="tablist" aria-label="Assessment types">
            @foreach($overview['groups'] as $key => $group)
            <button type="button" class="history-tab" role="tab" id="history-tab-{{ $key }}" aria-controls="history-panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" data-history-tab="{{ $key }}">{{ $group['label'] }}<span>{{ $group['entries']->count() }}</span></button>
            @endforeach
        </div>
        @foreach($overview['groups'] as $key => $group)
        <section role="tabpanel" id="history-panel-{{ $key }}" aria-labelledby="history-tab-{{ $key }}" data-history-panel="{{ $key }}" @unless($loop->first) hidden @endunless>
            <div class="history-panel-heading"><h2>{{ $group['label'] }}</h2><p>{{ $group['description'] }}</p></div>
            <div class="table-responsive">
                <table class="history-table">
                    <thead><tr><th scope="col">Assessment</th><th scope="col">Score</th><th scope="col">History</th><th scope="col">Last score change</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach($group['entries'] as $entry)
                    <tr>
                        <td><span class="history-assessment-title">{{ $entry['title'] }}</span><span class="history-kind">{{ ['class_test' => 'Class test', 'certification' => 'Certification', 'email' => 'Email exercise', 'role_play' => 'Role play', 'crm' => 'CRM'][$entry['category']] }}</span><span class="history-state history-state-{{ $entry['state'] }}">{{ ['marked' => 'Scored', 'not_started' => 'No score yet', 'awaiting_marking' => 'Awaiting marking', 'awaiting_assessment' => 'Awaiting score', 'in_progress' => 'In progress', 'legacy_review' => 'Earlier record', 'not_configured' => 'Not configured', 'awaiting_approval' => 'Awaiting approval'][$entry['state']] ?? ucwords(str_replace('_', ' ', $entry['state'])) }}</span></td>
                        <td><span class="history-score">{{ $entry['score'] !== null ? rtrim(rtrim(number_format((float) $entry['score'], 2, '.', ''), '0'), '.') : '—' }}@if($entry['score'] !== null && $entry['max_score'] > 0)<small> / {{ rtrim(rtrim(number_format((float) $entry['max_score'], 2, '.', ''), '0'), '.') }}</small>@endif</span></td>
                        <td>{{ $entry['record_count'] }} {{ $entry['record_count'] === 1 ? 'record' : 'records' }}@if($entry['change_count'])<div class="history-secondary">{{ $entry['change_count'] }} {{ $entry['change_count'] === 1 ? 'score change' : 'score changes' }}</div>@endif</td>
                        <td class="{{ $entry['last_change'] ? '' : 'history-editor-empty' }}">@if($entry['last_change'])<strong>{{ $entry['last_change']->actor_name }}</strong><div class="history-secondary"><x-assessment-time :value="$entry['last_change']->changed_at" /></div>@else<span class="history-no-records">—</span>@endif</td>
                        <td class="text-end">@if($entry['record_count'])<a class="history-action" href="{{ route($routePrefix.'assessment.records.show', ['program' => $program->id, 'participant' => $enrolment->user_id, 'assessmentKey' => $entry['key'], 'p_id' => $program->id]) }}">View history <span aria-hidden="true">→</span></a>@else<span class="history-no-records">No history yet</span>@endif</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endforeach
    </div>
    @else
    <div class="history-surface history-empty">No test history is available for this program.</div>
    @endif
</div></div>
<script>
(() => {
    const root = document.getElementById('assessment-history-overview');
    if (!root) return;
    const tabs = [...root.querySelectorAll('[data-history-tab]')];
    function select(tab, focus = false) {
        tabs.forEach(button => { const active = button === tab; button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1; });
        root.querySelectorAll('[data-history-panel]').forEach(panel => { panel.hidden = panel.dataset.historyPanel !== tab.dataset.historyTab; });
        if (focus) tab.focus();
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => select(tab));
        tab.addEventListener('keydown', event => {
            const offset = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            let target = offset ? tabs[(index + offset + tabs.length) % tabs.length] : event.key === 'Home' ? tabs[0] : event.key === 'End' ? tabs[tabs.length - 1] : null;
            if (target) { event.preventDefault(); select(target, true); }
        });
    });
})();
</script>
@endsection
