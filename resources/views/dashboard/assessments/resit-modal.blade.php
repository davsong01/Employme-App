<div class="modal-header"><h2 class="modal-title h5" id="assessmentResitTitle">{{ $resitDefinitions->contains(fn ($definition) => $definition['resit_active']) ? 'Manage Resits' : 'Enable Resit' }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body">
    <h3 class="h5 mb-3">{{ $enrolment->user->name }}</h3>
    <p class="text-muted">{{ $program->p_name }}</p>
    <div class="alert alert-danger" data-marking-errors role="alert" hidden></div>
    @if($issues)
        <div class="alert alert-warning">These records need review before a resit can be authorized.</div>
    @else
    @if($resitDefinitions->isNotEmpty())
        <p class="small text-muted mt-2">Available tests are selected by default. You can authorize a test that has not been taken, for example when its normal access window has closed. Previous submissions and scores remain in History.</p>
        @php($canAuthorizeMore = $resitDefinitions->contains(fn ($definition) => ! $definition['resit_active'] && ! $definition['participant_in_progress']))
        <form method="POST" data-assessment-action="resit" data-record="{{ $enrolment->id }}" action="{{ route($routePrefix.'assessment.resits.bulk-authorize', ['program' => $program->id, 'participant' => $enrolment->user_id]) }}">
            @csrf
            <fieldset class="mb-4">
                <legend class="form-label">Tests to retake</legend>
                @foreach($resitDefinitions->groupBy('category') as $category => $definitions)
                    <div class="border rounded p-3 mb-3">
                        <div class="fw-semibold mb-2">{{ ['class_test' => 'Class tests', 'certification' => 'Certification tests'][$category] ?? ucfirst(str_replace('_', ' ', $category)) }}</div>
                        @foreach($definitions as $index => $definition)
                        <div class="form-check py-1">
                            <input class="form-check-input" type="checkbox" id="modal-resit-test-{{ $category }}-{{ $index }}" name="assessment_keys[]" value="{{ $definition['key'] }}" @checked(!$definition['resit_active'] && !$definition['participant_in_progress']) @disabled($definition['participant_in_progress'] || $definition['resit_active'])>
                            <label class="form-check-label" for="modal-resit-test-{{ $category }}-{{ $index }}">
                                @if($definition['participant_completed'])
                                    <span class="d-block small fw-semibold text-success">
                                        Completed
                                        @if($definition['participant_completed_at'])
                                            · <x-assessment-time :value="$definition['participant_completed_at']" :date-only="true" :show-timezone="false" />
                                        @else
                                            · date not recorded
                                        @endif
                                    </span>
                                @elseif($definition['participant_in_progress'])
                                    <span class="d-block small fw-semibold text-primary">Test in progress</span>
                                @else
                                    <span class="d-block small fw-semibold text-muted">Not completed</span>
                                @endif
                                @if($definition['resit_active'])
                                    <span class="d-block small fw-semibold text-warning-emphasis">Resit in progress
                                        @if($definition['resit_expires_at'])
                                            · Time left: <span data-resit-countdown="{{ \Carbon\Carbon::parse($definition['resit_expires_at'])->timestamp }}">calculating…</span>
                                        @endif
                                    </span>
                                @endif
                                <span>{{ $definition['title'] }}</span>
                            </label>
                        </div>
                        @endforeach
                    </div>
                @endforeach
            </fieldset>
            @if($canAuthorizeMore)
            <label class="form-label" for="modal-resit-expiry">Complete by</label><input class="form-control mb-3" id="modal-resit-expiry" type="datetime-local" name="expires_at" value="{{ now()->addHours(48)->format('Y-m-d\\TH:i') }}" required>
            <label class="form-label" for="modal-resit-reason">Reason (optional)</label><textarea class="form-control mb-3" id="modal-resit-reason" name="reason" rows="3" maxlength="2000"></textarea>
            <button type="submit" class="btn btn-outline-danger">Enable Resits for Selected Tests</button>
            @else
            <div class="alert alert-info mb-0">No other tests in this group are available to authorize right now.</div>
            @endif
        </form>
        @php($activeResits = $resitDefinitions->filter(fn ($definition) => $definition['resit_active'] && $definition['resit_grant_id']))
        @if($activeResits->isNotEmpty())
            <section class="border-top pt-3 mt-4" aria-labelledby="active-resits-heading">
                <h3 class="h6" id="active-resits-heading">Active resits</h3>
                <p class="small text-muted">Select one or more authorizations to cancel. Any saved answers and history will be retained.</p>
                <form method="POST" class="border rounded p-3 mb-3" data-assessment-action="resit-revoke" data-record="{{ $enrolment->id }}" action="{{ route($routePrefix.'assessment.resits.bulk-revoke', ['program' => $program->id, 'participant' => $enrolment->user_id]) }}">
                    @csrf
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="modal-resit-select-all">
                        <label class="form-check-label fw-semibold" for="modal-resit-select-all">Select all active resits</label>
                    </div>
                    <fieldset class="mb-3">
                        <legend class="visually-hidden">Choose resits to cancel</legend>
                        @foreach($activeResits as $index => $definition)
                            <div class="form-check py-2 border-top">
                                <input class="form-check-input" type="checkbox" id="modal-resit-revoke-{{ $definition['resit_grant_id'] }}" name="grant_ids[]" value="{{ $definition['resit_grant_id'] }}" data-resit-revoke-choice>
                                <label class="form-check-label" for="modal-resit-revoke-{{ $definition['resit_grant_id'] }}">
                                    <span class="d-block fw-semibold">{{ $definition['title'] }}</span>
                                    @if($definition['resit_expires_at'])
                                        <span class="small text-muted">Expires in <span data-resit-countdown="{{ \Carbon\Carbon::parse($definition['resit_expires_at'])->timestamp }}">calculating…</span></span>
                                    @endif
                                </label>
                            </div>
                        @endforeach
                    </fieldset>
                    <label class="form-label" for="modal-resit-revoke-reason">Reason for cancellation (optional)</label>
                    <textarea class="form-control mb-3" id="modal-resit-revoke-reason" name="reason" rows="2" maxlength="2000"></textarea>
                    <button type="submit" class="btn btn-outline-secondary">Cancel selected resits</button>
                </form>
            </section>
        @endif
    @endif
    @endif
</div>
