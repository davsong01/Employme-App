@extends('dashboard.admin.index')
@section('title', 'WAACSP Application Log')
@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-body">
            @include('layouts.partials.alerts')
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div>
                    <h5 class="card-title mb-1">WAACSP Application Log</h5>
                    <p class="text-muted mb-0">Review delivery status and resend applications that WAACSP did not accept.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <form method="GET" action="{{ route('admin.waacsp-applications.index') }}" class="d-flex flex-wrap gap-2">
                        @foreach(['all' => 'All', 'sent' => 'Sent', 'failed' => 'Failed', 'pending' => 'Pending'] as $status => $label)
                            <button type="submit" @if($status !== 'all') name="status" value="{{ $status }}" @endif class="btn btn-sm {{ request('status', 'all') === $status ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</button>
                        @endforeach
                    </form>
                    <form method="POST" action="{{ route('admin.waacsp-applications.test-connection') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fa fa-plug"></i> Test connection</button>
                    </form>
                </div>
            </div>
            <div class="table-responsive">
                <table id="myTable" class="table table-striped table-bordered align-middle" style="width:100%">
                    <thead><tr><th>Date</th><th>Participant</th><th>Membership type</th><th>Programs</th><th>Delivery status</th><th>WAACSP response / error</th><th>Action</th></tr></thead>
                    <tbody>
                    @foreach($applications as $application)
                        <tr>
                            <td>{{ $application->created_at?->format('d M Y, h:i A') }}</td>
                            <td>{{ $application->user?->name ?? 'Participant removed' }}<br>{{ $application->user?->email }}</td>
                            <td>{{ $application->membership_type }}</td>
                            <td>
                                @foreach($application->program_ids ?? [] as $programId)
                                    <div>{{ $programs->get($programId)?->p_name ?? 'Program #' . $programId }}</div>
                                @endforeach
                            </td>
                            <td>
                                @if($application->sync_status === 'sent')<span class="badge bg-success">Sent</span>
                                @elseif($application->sync_status === 'failed')<span class="badge bg-danger">Failed</span>
                                @else<span class="badge bg-warning text-dark">Pending</span>@endif
                                @if($application->submitted_at)<div class="small text-muted mt-1">{{ $application->submitted_at->format('d M Y, h:i A') }}</div>@endif
                            </td>
                            <td style="min-width:260px">
                                @if($application->sync_response)
                                    <pre class="small mb-0 text-wrap" style="white-space:pre-wrap;max-height:180px;overflow:auto">{{ $application->sync_response }}</pre>
                                @else
                                    <span class="text-muted">No response recorded.</span>
                                @endif
                            </td>
                            <td>
                                @if($application->sync_status !== 'sent')
                                    <form method="POST" action="{{ route('admin.waacsp-applications.resend', $application) }}" onsubmit="return confirm('Resend this application to WAACSP?');">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-paper-plane"></i> Resend to WAACSP</button>
                                    </form>
                                @else
                                    <span class="text-muted">Delivered</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($applications->isEmpty())
                <p class="text-center text-muted py-4 mb-0">No WAACSP applications found.</p>
            @endif
            {{ $applications->links() }}
        </div>
    </div>
</div>
@endsection
