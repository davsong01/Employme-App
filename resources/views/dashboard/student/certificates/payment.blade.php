@extends('dashboard.student.trainingsindex')
@section('title', 'Certificate Payment')
@section('content')
<div class="container-fluid py-4">
    <div class="card shadow-sm"><div class="card-body">
        @include('layouts.partials.alerts')
        <h3>Certificate payment</h3>
        <p>Program: <strong>{{ $program->p_name }}</strong></p>
        <p>Certificate fee: <strong>{{ \App\Models\Settings::value('DEFAULT_CURRENCY') }}{{ number_format((float) $program->certificate_fee, 2) }}</strong></p>
        <h5>Account details</h5>
        <div class="row">
            @foreach($accounts as $account)
            <div class="col-md-6 mb-3"><div class="border rounded p-3 h-100">
                <strong>{{ $account['country'] }}</strong><br>
                {{ $account['bank'] }}<br>
                Account number: {{ $account['number'] }}<br>
                Account name: {{ $account['name'] }}
            </div></div>
            @endforeach
        </div>
        @if($proof)
            <div class="alert alert-{{ $proof->status === 'approved' ? 'success' : ($proof->status === 'rejected' ? 'danger' : 'info') }}">
                Certificate payment status: {{ ucfirst($proof->status) }}
                @if($proof->admin_note) <div>{{ $proof->admin_note }}</div> @endif
            </div>
        @endif
        @if(!$proof || $proof->status === 'rejected')
            <form method="POST" action="{{ route('participants.certificate-payment.store', $program->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3"><label for="file" class="form-label">Upload proof of payment</label><input class="form-control" id="file" type="file" name="file" accept="image/*" required></div>
                <button class="btn btn-primary">Submit proof</button>
            </form>
        @endif
    </div></div>
</div>
@endsection
