@php($key = $entry['definition']['key'])
@php($form = $entry['form'])
<fieldset class="mb-3" data-assessment-entry="{{ $key }}">
    @if($entry['definition']['delivery'] === 'offline')
    <h4 class="h6 text-danger">Add {{ ['email' => 'Email', 'role_play' => 'Role play', 'crm' => 'CRM test'][$entry['definition']['category']] }} score here</h4>
    @endif
    <legend class="h6">{{ ['email' => 'Email Score', 'role_play' => 'Role Play Score', 'crm' => 'CRM Test Score', 'certification' => 'Certification Score'][$entry['definition']['category']] }} <span class="text-success">(Max score = {{ $form['max_score'] }})</span></legend>
    <input type="hidden" data-edited name="entries[{{ $key }}][edited]" value="0">
    <input type="hidden" name="entries[{{ $key }}][source_reference]" value="{{ $form['reference'] }}">
    <input type="hidden" name="entries[{{ $key }}][token]" value="{{ $form['token'] }}">
    <label class="visually-hidden" for="marking-score-{{ $key }}">{{ $entry['definition']['title'] }} score</label>
    <input type="number" class="form-control" id="marking-score-{{ $key }}" name="entries[{{ $key }}][score]" min="0" max="{{ $form['max_score'] }}" step="1" value="{{ $form['score'] === null ? '' : (int) $form['score'] }}">
    @if($form['last_change'])
    <div class="small text-muted mt-2">
        Last updated by <strong>{{ $form['last_change']['actor_name'] }}</strong> ({{ $form['last_change']['actor_role'] }}) · <x-assessment-time :value="$form['last_change']['changed_at']" />
        @if($form['last_change']['performed_by'])<br>Performed by {{ $form['last_change']['performed_by']['name'] }} using staff impersonation.@endif
    </div>
    @endif
    @if($entry['definition']['delivery'] === 'offline')
    <p class="small text-muted mt-2 mb-0">
        @if($form['completed_on'])
            {{ $form['completed_on_is_fallback'] ? 'Score first recorded (date fallback):' : 'Exercise completed:' }} <x-assessment-time :value="$form['completed_on']" :date-only="true" />
        @else
            The score date is recorded automatically when saved.
        @endif
    </p>
    @endif
    <details class="mt-2"><summary class="small">Grader Feedback(Optional)</summary>
        <label class="visually-hidden" for="marking-feedback-{{ $key }}">Grader Feedback(Optional) — {{ $entry['definition']['title'] }}</label>
        <textarea class="form-control mt-2" id="marking-feedback-{{ $key }}" name="entries[{{ $key }}][feedback]" rows="3" maxlength="20000">{{ $form['feedback'] }}</textarea>
    </details>
    <details class="mt-2"><summary class="small">Facilitator Feedback(Optional)</summary>
        <label class="visually-hidden" for="marking-facilitator-feedback-{{ $key }}">Facilitator Feedback(Optional) — {{ $entry['definition']['title'] }}</label>
        <textarea class="form-control mt-2" id="marking-facilitator-feedback-{{ $key }}" name="entries[{{ $key }}][facilitator_feedback]" rows="3" maxlength="20000">{{ $form['facilitator_feedback'] }}</textarea>
    </details>
</fieldset>
