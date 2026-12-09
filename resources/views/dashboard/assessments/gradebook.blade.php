@extends('dashboard.admin.index')
@section('title', 'Assessment Gradebook')
@section('content')
@php($menuPermissions = canUserAccessPermission(['impersonate']))
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><h1 class="h3 mb-1">Assessment gradebook</h1><p class="text-muted mb-0">View results, update scores, and review test history.</p></div>
        <span class="badge bg-light text-dark border p-2">{{ number_format($users->total()) }} participant / program records</span>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Work queues">
        @foreach(['all' => 'All', 'awaiting_marking' => 'Awaiting marking / approval', 'incomplete' => 'Incomplete assessments', 'marked' => 'Marked results', 'resit_active' => 'Active resits', 'resit_expired' => 'Expired resits'] as $key => $label)
            <a class="btn btn-sm {{ ($filters['queue'] ?? 'all') === $key ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route($routePrefix.'assessment.gradebook', array_merge(request()->except(['page', 'p_id', 'columns', 'export']), ['queue' => $key])) }}">{{ $label }}</a>
        @endforeach
    </div>
    <form class="card mb-4" method="GET" action="{{ route($routePrefix.'assessment.gradebook') }}"><div class="card-body row g-3 align-items-end">
        <input type="hidden" name="queue" value="{{ $filters['queue'] ?? 'all' }}">
        <div class="col-md-5"><label for="gradebook-program" class="form-label">Program <span class="text-muted small">(optional)</span></label><select class="form-select select2" id="gradebook-program" name="program_id" data-allow-clear="true" data-placeholder="All permitted programs ({{ number_format($programs->sum('record_count')) }} records)"><option value="">All permitted programs ({{ number_format($programs->sum('record_count')) }} records)</option>
            @foreach($programs as $training)<option value="{{ $training->id }}" @selected((int) ($filters['program_id'] ?? 0) === (int) $training->id)>{{ $training->p_name }} ({{ number_format($training->record_count) }} records)</option>@endforeach
        </select></div>
        <div class="col-md-4"><label for="gradebook-search" class="form-label">Participant name or email</label><input class="form-control" id="gradebook-search" name="search" value="{{ $filters['search'] ?? $filters['name'] ?? '' }}"></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Search</button>@if($canExport)<button class="btn btn-outline-secondary" name="export" value="1" type="submit">Export</button>@endif</div>
    </div></form>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle mb-0 assessment-results-table">
        <thead><tr><th scope="col">#</th><th scope="col">Details</th><th scope="col">Test details</th><th scope="col">Admin details</th><th scope="col">Total</th></tr></thead>
        <tbody>
        @forelse($users as $record)
        <tr id="result-row-{{ $record->id }}">
            <td>{{ $users->firstItem() + $loop->index }}</td>
            <td style="min-width:240px; max-width:340px">
                <strong class="d-block">{{ $record->user->name }}</strong><div class="small text-muted my-2"><strong>Program:</strong> {{ $record->program->p_name }}</div>
                <div class="small mb-2" style="overflow-wrap:anywhere"><strong>Email:</strong> <a href="{{ route('users.edit', $record->user_id) }}">{{ $record->user->email }}</a></div>
                @if($record->user->last_login)<div class="small mb-2"><strong>Last login:</strong> <x-assessment-time :value="$record->user->last_login" /></div>@endif
                <div class="small mb-2"><strong>Certificate Access:</strong> <span class="fw-semibold {{ (int) $record->show_certificate === 1 ? 'text-success' : 'text-danger' }}">{{ (int) $record->show_certificate === 1 ? 'Enabled' : 'Disabled' }}</span></div>
                @if($record->legacy_data_issues)<div class="badge bg-warning text-dark mb-2">Records need review</div>@endif
                <div class="d-flex flex-wrap gap-2">
                    @if($record->can_mark && !$record->legacy_data_issues)
                    <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#assessmentMarkingModal" data-marking-url="{{ route($routePrefix.'assessment.marking', ['program' => $record->program_id, 'participant' => $record->user_id]) }}"><i class="fa fa-edit me-1"></i>View/Update</button>
                    @endif
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route($routePrefix.'assessment.records.index', ['program' => $record->program_id, 'participant' => $record->user_id, 'p_id' => $record->program_id]) }}"><i class="fa fa-history me-1"></i>History</a>
                    @if($menuPermissions['impersonate'])
                    <a target="_blank" rel="noopener" class="btn btn-dark btn-sm" href="{{ route('impersonate', $record->user_id) }}" title="Open participant view"><i class="fa fa-unlock me-1"></i>Peek</a>
                    @endif
                </div>
            </td>
            <td style="min-width:280px">
                @foreach(['class_test' => ['Class Tests', 'class_test_score', 'class_test', '#e0f7fa'], 'certification' => ['Certification', 'certification_test_score', 'certification', '#c3dbd8'], 'role_play' => ['Role Play', 'roleplay_test_score', 'role_play', '#fff9c4'], 'email' => ['Email', 'email_test_score', 'email', '#c8e6c9'], 'crm' => ['CRM', 'crm_test_score', 'crm_test', '#ffe082']] as $category => [$label, $field, $setting, $color])
                    @php($group = $record->visible_entries->where('category', $category))
                    @if($group->isNotEmpty())
                    @php($known = $group->whereNotNull('score')->isNotEmpty())
                    @php($activeResits = $group->filter(fn ($entry) => in_array($entry['resit_state'] ?? null, ['authorized', 'in_progress', 'awaiting_assessment', 'legacy_authorized'], true)))
                    @php($expiredResits = $group->filter(fn ($entry) => in_array($entry['resit_state'] ?? null, ['expired', 'legacy_expired'], true)))
                    <div class="p-3 border-bottom" style="background:{{ $color }}">
                        <strong>{{ $label }}: <span class="text-primary">{{ $known ? ($record->training_result->{$field} ?? $group->sum('score')) : '—' }}</span></strong> / {{ $record->program->scoresettings?->{$setting} ?? 0 }}%
                        @if($category === 'class_test')<div class="small text-muted">Automatically scored · {{ $group->whereNotNull('score')->count() }} / {{ $group->count() }} modules completed</div>@endif
                        @if($category === 'certification' && $group->contains('status', 'awaiting_marking'))<div class="small">Awaiting marking</div>@endif
                        @foreach($activeResits as $resit)
                            <div class="small mt-2"><strong>{{ $resit['title'] }}:</strong> <span class="badge bg-warning text-dark">Resit in progress</span>
                                @if($resit['resit_expires_at'] ?? null)
                                    · Time left: <span data-resit-countdown="{{ \Carbon\Carbon::parse($resit['resit_expires_at'])->timestamp }}">calculating…</span>
                                @endif
                            </div>
                        @endforeach
                        @foreach($expiredResits as $resit)
                            <div class="small mt-2"><strong>{{ $resit['title'] }}:</strong> <span class="badge bg-secondary">Resit expired</span></div>
                        @endforeach
                        @if(in_array($category, ['class_test', 'certification']) && $record->can_manage_resits && !$record->legacy_data_issues)
                        <div class="mt-2"><button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#assessmentResitModal" data-marking-url="{{ route($routePrefix.'assessment.marking', ['program' => $record->program_id, 'participant' => $record->user_id, 'focus' => 'resits', 'category' => $category]) }}">{{ $activeResits->isNotEmpty() ? 'Manage Resits' : 'Enable Resit' }}</button></div>
                        @endif
                    </div>
                    @endif
                @endforeach
            </td>
            <td class="small" style="min-width:200px">
                @if($record->visible_entries->contains('category', 'certification'))
                @if($record->certification_marked_by)<strong>Certification marked by:</strong><div class="mb-2">{{ $record->certification_marked_by }} @if($record->certification_marked_at)<span class="text-muted d-block"><x-assessment-time :value="$record->certification_marked_at" /></span>@endif</div>@endif
                @if($record->certification_graded_by)<strong>Certification graded by:</strong><div class="mb-2">{{ $record->certification_graded_by }} @if($record->certification_graded_at)<span class="text-muted d-block"><x-assessment-time :value="$record->certification_graded_at" /></span>@endif</div>@endif
                @endif
                @if($record->gradebook_last_updated_at)<strong>Last updated:</strong><div><x-assessment-time :value="$record->gradebook_last_updated_at" /></div>@endif
            </td>
            <td style="min-width:150px">
                @if($record->can_view_total)
                    <div><strong>Pass mark: <span class="text-primary">{{ $record->program->scoresettings?->passmark ?? '—' }}%</span></strong></div>
                    <div><strong>Obtained: <span class="{{ ($record->training_result->total_score ?? 0) >= ($record->program->scoresettings?->passmark ?? 0) ? 'text-success' : 'text-danger' }}">{{ $record->training_result->total_score ?? '—' }}%</span></strong></div>
                @else<span class="text-muted">Total restricted</span>@endif
            </td>
        </tr>
        @empty<tr><td colspan="5" class="text-center text-muted p-4">No records match these filters.</td></tr>@endforelse
        </tbody>
    </table></div></div></div>
    @include('dashboard.assessments.marking-shell')
    <div class="mt-3">{{ $users->links() }}</div>
</div>
@endsection
