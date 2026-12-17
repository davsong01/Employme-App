@extends('dashboard.admin.index')
@section('title', 'Email Logs')
@section('content')
<div class="container-fluid">
    <div class="card"><div class="card-body">
        @include('layouts.partials.alerts')
        <h4 class="card-title">Email Logs</h4>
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
                            <div style="white-space:pre-wrap; overflow-wrap:anywhere">{{ $log->content }}</div>
                        </details></td>
                        <td>
                            <a class="btn btn-sm btn-outline-primary mb-2" href="{{ route('admin.email-logs.edit', $log) }}">Edit content</a>
                            <form method="POST" action="{{ route('admin.email-logs.resend', $log) }}" onsubmit="if (!confirm('Resend this email to its original recipient?')) return false; this.querySelector('button').disabled = true;">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary">Resend</button>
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
