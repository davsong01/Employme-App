<style>
:is(#assessmentMarkingModal, #assessmentResitModal) .modal-dialog {position:fixed;top:0;right:0;max-width:800px;width:100%;margin:0;height:100%;max-height:100%;display:flex;transform:translateX(0)}
:is(#assessmentMarkingModal, #assessmentResitModal) {height:100vh;height:100dvh;overflow:hidden;padding-top:0;background:transparent}
:is(#assessmentMarkingModal, #assessmentResitModal) .modal-content {display:flex;flex-direction:column;min-height:0;height:100%;max-height:100%;max-width:none;width:100%;margin:0;padding:0;border-radius:0;overflow:hidden}
:is(#assessmentMarkingModal, #assessmentResitModal) .modal-header {flex:0 0 auto}
:is(#assessmentMarkingModal, #assessmentResitModal) .modal-body {flex:1 1 auto;min-height:0;max-height:none;overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;-webkit-overflow-scrolling:touch}
:is(#assessmentMarkingModal, #assessmentResitModal) .text-success {color:green!important}
:is(#assessmentMarkingModal, #assessmentResitModal) .text-danger {color:red!important}
:is(#assessmentMarkingModal, #assessmentResitModal) fieldset {border:0;padding:0;min-width:0}
:is(#assessmentMarkingModal, #assessmentResitModal) .btn-primary, .assessment-results-table .btn-primary {background:#2858a5!important;border-color:#2858a5!important;color:#fff}
.assessment-results-table .btn-outline-danger {background:#db552b;border-color:#db552b;color:#fff}
@media(max-width:575.98px) {:is(#assessmentMarkingModal, #assessmentResitModal) .modal-dialog {max-width:none;width:100%;margin:0;height:100%}}
</style>
@foreach(['assessmentMarking' => 'Update Test Scores', 'assessmentResit' => 'Enable Resit'] as $panel => $title)
<div class="modal fade sidebarModal" id="{{ $panel }}Modal" tabindex="-1" aria-labelledby="{{ $panel }}Title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-lg modal-fullscreen-sm-down modal-dialog-slideout"><div class="modal-content" id="{{ $panel }}Content"></div></div>
</div>
@endforeach
<script>
(() => {
    for (const [panel, title] of [['assessmentMarking', 'Update Test Scores'], ['assessmentResit', 'Enable Resit']]) {
    const modal = document.getElementById(panel + 'Modal');
    const content = document.getElementById(panel + 'Content');
    let request;
    modal.addEventListener('hidden.bs.modal', () => request?.abort());
    modal.addEventListener('show.bs.modal', async event => {
        request?.abort();
        const currentRequest = new AbortController();
        request = currentRequest;
        content.innerHTML = `<div class="modal-header"><h2 class="modal-title h5" id="${panel}Title">${title}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" role="status">Loading…</div>`;
        try {
            const response = await fetch(event.relatedTarget.dataset.markingUrl, {signal: currentRequest.signal, credentials: 'same-origin', headers: {'Accept': 'application/json'}});
            if (response.redirected) throw new Error('Your session has expired. Sign in again, then reopen View/Update.');
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                const fallback = response.status === 503 ? 'Assessment setup is incomplete. Install the assessment migrations before entering scores.' :
                    response.status === 403 ? 'You do not have permission to enter scores for this program.' :
                    response.status === 404 ? 'This participant or program could not be found. Refresh the results page.' :
                    'Unable to load score entry. Please try again or check the application error log.';
                throw new Error(response.status === 500 ? fallback : (body.message || fallback));
            }
            const html = await response.text();
            if (request === currentRequest && !currentRequest.signal.aborted) content.innerHTML = html;
        } catch (error) { if (request === currentRequest && error.name !== 'AbortError') content.querySelector('.modal-body').textContent = error.message; }
    });
    content.addEventListener('input', event => {
        const entry = event.target.closest('[data-assessment-entry]');
        if (entry) entry.querySelector('[data-edited]').value = '1';
    });
    content.addEventListener('change', event => {
        if (event.target.matches('#modal-resit-select-all')) {
            content.querySelectorAll('[data-resit-revoke-choice]').forEach(choice => { choice.checked = event.target.checked; });
        } else if (event.target.matches('[data-resit-revoke-choice]')) {
            const choices = [...content.querySelectorAll('[data-resit-revoke-choice]')];
            const selectAll = content.querySelector('#modal-resit-select-all');
            if (selectAll) selectAll.checked = choices.length > 0 && choices.every(choice => choice.checked);
        }
        const entry = event.target.closest('[data-assessment-entry]');
        if (entry) entry.querySelector('[data-edited]').value = '1';
    });
    content.addEventListener('submit', async event => {
        const form = event.target.closest('form[data-assessment-action]');
        if (!form) return;
        event.preventDefault();
        const isRevocation = form.dataset.assessmentAction === 'resit-revoke';
        if (isRevocation && !form.querySelector('[data-resit-revoke-choice]:checked')) {
            const errors = content.querySelector('[data-marking-errors]');
            errors.textContent = 'Select at least one active resit to cancel.';
            errors.hidden = false;
            return;
        }
        const selectedResitCount = isRevocation ? form.querySelectorAll('[data-resit-revoke-choice]:checked').length : 0;
        if (isRevocation && !window.confirm(`Cancel ${selectedResitCount} resit authorization${selectedResitCount === 1 ? '' : 's'}? The participant will not be able to continue ${selectedResitCount === 1 ? 'it' : 'them'}. Saved answers and history will be retained.`)) return;
        const errors = content.querySelector('[data-marking-errors]');
        errors.textContent = ''; errors.hidden = true;
        errors.className = 'alert alert-danger';
        const button = form.querySelector('[type=submit]');
        if (button.disabled) return;
        button.disabled = true;
        try {
            const response = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json'}, body: new FormData(form)});
            const body = await response.json().catch(() => ({}));
            const actionLabel = isRevocation ? 'Resit cancellation' : (form.dataset.assessmentAction === 'resit' ? 'Resit authorization' : 'Score update');
            if (!response.ok || !body.success) {
                const validationMessage = body.errors ? Object.values(body.errors).flat().join(' ') : null;
                const fallback = `${actionLabel} could not be completed. Please try again.`;
                throw new Error(validationMessage || body.message || fallback);
            }
            errors.className = 'alert alert-success';
            errors.setAttribute('role', 'status');
            errors.textContent = body.message || (isRevocation ? 'Resit cancellation completed successfully.' : 'Resit authorization completed successfully.');
            errors.hidden = false;
            window.setTimeout(() => {
                window.location.hash = 'result-row-' + form.dataset.record;
                window.location.reload();
            }, 1600);
        } catch (error) {
            errors.className = 'alert alert-danger';
            errors.setAttribute('role', 'alert');
            errors.textContent = error.message;
            errors.hidden = false;
            button.disabled = false;
        }
    });
    }

    const startResitCountdowns = () => document.querySelectorAll('[data-resit-countdown]').forEach(clock => {
        if (clock.dataset.resitReady === '1') return;
        clock.dataset.resitReady = '1';
        const deadline = Number(clock.dataset.resitCountdown) * 1000;
        const render = () => {
            const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
            if (seconds <= 0) {
                clock.textContent = 'Expired';
                return;
            }
            const days = Math.floor(seconds / 86400);
            const hours = Math.floor(seconds % 86400 / 3600);
            const minutes = Math.floor(seconds % 3600 / 60);
            const remainder = seconds % 60;
            clock.textContent = `${days ? `${days}d ` : ''}${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`;
            window.setTimeout(render, 1000);
        };
        render();
    });
    startResitCountdowns();
    window.setInterval(startResitCountdowns, 1000);
})();
</script>
