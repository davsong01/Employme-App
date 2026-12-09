@if($canManageResits || $grants->isNotEmpty())
<section class="card mb-4"><div class="card-body">
    <h2 class="h5">Resit authorizations</h2>
    <p class="small text-muted">A resit creates a separate attempt. Previous submissions and marks remain in history.</p>
    @if($canManageResits)
    <form class="row g-3 mb-4" method="POST" action="{{ route($routePrefix.'assessment.resits.authorize', ['program' => $program->id, 'participant' => $enrolment->user_id, 'assessmentKey' => $definition['key'], 'p_id' => $program->id]) }}">
        @csrf
        <div class="col-md-4"><label class="form-label" for="resit-expiry">Complete resit / enter offline score by</label><input class="form-control" id="resit-expiry" type="datetime-local" name="expires_at" value="{{ now()->addHours(48)->format('Y-m-d\\TH:i') }}" required></div>
        <div class="col-md-5"><label class="form-label" for="resit-reason">Reason for resit (optional)</label><input class="form-control" id="resit-reason" name="reason" maxlength="2000"></div>
        <div class="col-md-3 align-self-end"><button class="btn btn-outline-primary" type="submit">Authorize resit</button></div>
    </form>
    @endif
    @foreach($grants as $grant)
    <div class="border rounded p-3 mb-2">
        <strong>#{{ $grant->id }} · {{ ucwords(str_replace('_', ' ', $grant->state)) }}</strong>
        <div class="small">Authorized by {{ $grant->authorizer_name }} ({{ $grant->authorizer_role }}) at {{ $grant->created_at }} · Expires {{ $grant->expires_at ?? 'with this untimed attempt' }}</div>
        <p class="mb-1">{{ $grant->reason }}</p>
        @if($grant->revoked_at)<p class="small mb-0">Revoked by {{ $grant->revoker_name }} at {{ $grant->revoked_at }}: {{ $grant->revocation_reason }}</p>@endif
        @if($canManageResits && !$grant->consumed_at && !$grant->revoked_at)
        <form method="POST" class="d-flex flex-wrap gap-2 mt-2" action="{{ route($routePrefix.'assessment.resits.revoke', ['program' => $program->id, 'participant' => $enrolment->user_id, 'assessmentKey' => $definition['key'], 'grant' => $grant->id, 'p_id' => $program->id]) }}">
            @csrf
            <label class="visually-hidden" for="revoke-reason-{{ $grant->id }}">Revocation reason (optional)</label><input class="form-control w-auto" id="revoke-reason-{{ $grant->id }}" name="reason" placeholder="Reason for revoking (optional)" maxlength="2000">
            <button class="btn btn-outline-danger btn-sm" type="submit">Revoke authorization</button>
        </form>
        @endif
    </div>
    @endforeach
</div></section>
@endif
