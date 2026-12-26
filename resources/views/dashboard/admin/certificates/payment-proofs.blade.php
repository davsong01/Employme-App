@php
    $proofPermissions = canUserAccessPermission([
        'certificate.payment.proofs.file',
        'certificate.payment.proofs.review',
    ]);
@endphp
@extends('dashboard.admin.index')
@section('title', 'Certificate Payment Proofs')
@section('content')
<div class="container-fluid">
    <div class="card">
        <div class="card-body">
            @include('layouts.partials.alerts')
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3">
                <h5 class="card-title mb-0">Certificate Payment Proof History</h5>
                <form method="GET" action="{{ route('certificate.payment.proofs') }}" class="d-flex flex-wrap align-items-center gap-2">
                    @foreach(['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $status => $label)
                        <button type="submit" @if($status !== 'all') name="status" value="{{ $status }}" @endif class="btn btn-sm {{ request('status', 'all') === $status ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</button>
                    @endforeach
                    @if(request()->filled('status'))<a href="{{ route('certificate.payment.proofs') }}" class="btn btn-outline-secondary btn-sm">Reset</a>@endif
                </form>
            </div>
            <div class="table-responsive">
                <table id="myTable" class="table table-striped table-bordered" style="width:100%">
                    <thead><tr><th>Date</th><th>Participant details</th><th>Program</th><th>Certificate fee</th><th>Certificate record</th><th>Training certificate status</th><th>Participant access</th><th>Proof status</th><th>Proof</th><th>Review</th></tr></thead>
                    <tbody>
                    @forelse($proofs as $proof)
                        <tr>
                            <td>{{ $proof->created_at?->format('d M Y, h:i A') }}</td>
                            <td>{{ $proof->user?->name ?? 'Participant removed' }}<br>{{ $proof->user?->email }}</td>
                            <td>{{ $proof->program?->p_name ?? 'Program removed' }}</td>
                            <td>{{ \App\Models\Settings::value('DEFAULT_CURRENCY') }}{{ number_format((float) $proof->amount, 2) }}</td>
                            <td>
                                @if($proof->certificate_record_exists)
                                    <span class="badge bg-success">Certificate exists</span>
                                    <div class="small mt-1">No. {{ $proof->certificate_number ?: 'Not assigned' }}</div>
                                @else
                                    <span class="badge bg-secondary">No certificate record</span>
                                @endif
                            </td>
                            <td><span class="badge {{ $proof->training_certificate_status === 'Enabled' ? 'bg-success' : 'bg-secondary' }}">{{ $proof->training_certificate_status }}</span></td>
                            <td><span class="badge {{ $proof->participant_certificate_access ? 'bg-success' : 'bg-secondary' }}">{{ $proof->participant_certificate_access ? 'Enabled' : 'Disabled' }}</span></td>
                            <td>
                                @if($proof->status === 'approved')<span class="badge bg-success">Approved</span>
                                @elseif($proof->status === 'rejected')<span class="badge bg-danger">Rejected</span>
                                @else<span class="badge bg-warning text-dark">Pending</span>@endif
                                @if($proof->admin_note)<div class="small text-muted mt-1">{{ $proof->admin_note }}</div>@endif
                            </td>
                            <td>
                                @if($proofPermissions['certificate.payment.proofs.file'])
                                    <a href="{{ route('certificate.payment.proofs.file', $proof) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('certificate.payment.proofs.file', $proof) }}" alt="Payment proof from {{ $proof->user?->name }}" class="img-thumbnail" style="width:70px;max-height:70px;object-fit:cover">
                                    </a>
                                @else
                                    <span class="text-muted">Not permitted</span>
                                @endif
                            </td>
                            <td>
                                @if($proof->status === 'pending' && $proofPermissions['certificate.payment.proofs.review'])
                                    <form method="POST" action="{{ route('certificate.payment.proofs.review', $proof) }}" class="d-flex flex-column gap-2" onsubmit="return confirm('Approve this certificate payment proof and enable participant certificate access?');">
                                        @csrf
                                        <input type="hidden" name="status" value="approved">
                                        <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-check"></i> Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('certificate.payment.proofs.review', $proof) }}" class="d-flex flex-column gap-2 mt-2" onsubmit="return confirm('Reject this certificate payment proof? The participant will be asked to upload another proof. Their current program and certificate access will remain unchanged.');">
                                        @csrf
                                        <input type="hidden" name="status" value="rejected">
                                        <input name="admin_note" class="form-control form-control-sm" placeholder="Reason for rejection (optional)">
                                        <button type="submit" class="btn btn-danger btn-sm"><i class="fa fa-times"></i> Reject proof</button>
                                    </form>
                                @elseif($proof->status === 'approved' && $proofPermissions['certificate.payment.proofs.review'])
                                    <small class="d-block mb-2">{{ $proof->reviewer?->name }}<br>{{ $proof->reviewed_at?->format('d M Y') }}</small>
                                    <form method="POST" action="{{ route('certificate.payment.proofs.review', $proof) }}" onsubmit="return confirm('Reject this approved proof? The participant will be asked to upload another proof, and their current access will remain unchanged.');">
                                        @csrf
                                        <input type="hidden" name="status" value="rejected">
                                        <input name="admin_note" class="form-control form-control-sm mb-2" placeholder="Reason for rejection (optional)">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa fa-times"></i> Reject approved proof</button>
                                    </form>
                                @elseif($proof->reviewed_at)
                                    <small>{{ $proof->reviewer?->name }}<br>{{ $proof->reviewed_at->format('d M Y') }}</small>
                                @else
                                    <span class="text-muted">Waiting for review</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center py-4">No certificate payment proofs found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $proofs->links() }}
        </div>
    </div>
</div>
@endsection
