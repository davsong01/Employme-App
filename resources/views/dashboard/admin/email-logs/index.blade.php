@extends('dashboard.admin.index')
@section('title', 'Email Logs')
@section('content')
<div class="container-fluid">
    <div class="card"><div class="card-body">
        @include('layouts.partials.alerts')
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="card-title mb-0">Email Logs</h4>
            <form method="POST" action="{{ route('admin.email-logs.clear') }}" onsubmit="return confirm('Permanently delete all email logs? This cannot be undone.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger" >Clear all email logs</button>
            </form>
        </div>
        <form method="GET" action="{{ route('admin.email-logs.index') }}" class="row g-3 mb-4">
            <div class="col-md-6">
                <label for="filter-search">Recipient or subject</label>
                <input type="search" id="filter-search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="Search email logs">
            </div>
            <div class="col-md-3">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="status" class="form-control">
                    <option value="">All statuses</option>
                    @foreach(['pending', 'sent', 'failed', 'simulated'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="filter-provider">Provider</label>
                <select id="filter-provider" name="provider" class="form-control">
                    <option value="">All providers</option>
                    @foreach($providers as $provider)
                        <option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ ucfirst($provider) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="filter-type">Email type</label>
                <select id="filter-type" name="type" class="form-control">
                    <option value="">All types</option>
                    @foreach($types as $type)
                        <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="filter-from">From date</label>
                <input type="date" id="filter-from" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="col-md-3">
                <label for="filter-to">To date</label>
                <input type="date" id="filter-to" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}">
            </div>
            <div class="col-12 d-flex align-items-center gap-2">
                <button type="submit" class="btn btn-primary">Apply filters</button>
                <a href="{{ route('admin.email-logs.index') }}" class="btn btn-outline-secondary">Reset</a>
                <span class="text-muted">{{ number_format($logs->total()) }} matching logs</span>
            </div>
        </form>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead><tr><th>Date</th><th>Recipient</th><th>Subject / type</th><th>Provider</th><th>Status</th><th>Details</th><th>Actions</th></tr></thead>
                <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                        <td>{{ $log->recipient }}@if($log->delivery_recipient && $log->delivery_recipient !== $log->recipient)<br><small>Delivered to: {{ $log->delivery_recipient }}</small>@endif</td>
                        <td>{{ $log->subject }}<br><small class="text-muted">{{ $log->type }}</small></td>
                        <td>{{ $log->provider ?? '—' }}</td>
                        <td>{{ ucfirst($log->status) }}@if($log->sent_at)<br><small>{{ $log->sent_at->format('d M Y H:i:s') }}</small>@endif</td>
                        <td><details><summary>View details</summary>
                            @if($log->errors)<pre class="text-wrap text-danger">{{ json_encode($log->errors, JSON_PRETTY_PRINT) }}</pre>@endif
                            <iframe title="Email preview for {{ $log->recipient }}" sandbox="" referrerpolicy="no-referrer" loading="lazy" srcdoc="{{ $log->content }}" style="display:block; width:100%; min-width:320px; height:400px; border:1px solid #dee2e6; background:white;"></iframe>
                        </details></td>
                        <td>
                            <a class="btn btn-sm btn-outline-primary mb-2" href="{{ route('admin.email-logs.edit', $log) }}">Edit content</a>
                            <form method="POST" action="{{ route('admin.email-logs.resend', $log) }}" onsubmit="if (!confirm('Resend this email to its original recipient?')) return false; this.querySelector('button').disabled = true;">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary">Resend</button>
                            </form>
                            <form method="POST" class="mt-2" action="{{ route('admin.email-logs.destroy', $log) }}" onsubmit="return confirm('Permanently delete this email log?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center">No email logs yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
    </div></div>
</div>
@endsection
