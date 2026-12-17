<fieldset class="mb-4">
    <legend class="h5">Assessment emails</legend>
    <p class="text-muted">{{ $global ? 'Turning an email off here disables it for every program.' : 'Emails are sent only when enabled here and in general settings.' }}</p>
    <div class="row">
    @foreach(['started' => 'Assessment started', 'submitted' => 'Assessment submitted (including automatic submission)', 'resit_authorized' => 'Resit authorized', 'resit_revoked' => 'Resit cancelled'] as $event => $label)
        <div class="col-md-6 mb-3">
            <label for="assessment-email-{{ $event }}">{{ $label }}</label>
            <select class="form-control" id="assessment-email-{{ $event }}" name="assessment_email_settings[{{ $event }}]">
                <option value="1" @selected((string) old('assessment_email_settings.'.$event, data_get($emailSettings, $event, 1)) === '1')>On</option>
                <option value="0" @selected((string) old('assessment_email_settings.'.$event, data_get($emailSettings, $event, 1)) === '0')>Off</option>
            </select>
            @error('assessment_email_settings.'.$event)<small class="text-danger">{{ $message }}</small>@enderror
        </div>
    @endforeach
    </div>
</fieldset>
