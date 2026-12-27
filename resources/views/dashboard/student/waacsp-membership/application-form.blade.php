@php
    $nameParts = preg_split('/\s+/', trim($participant->name ?? ''), 2);
    $defaultFirstName = $participant->fname ?? ($nameParts[0] ?? '');
    $defaultMiddleName = $participant->mname ?? '';
    $defaultLastName = $participant->lname ?? ($nameParts[1] ?? '');
@endphp
<form action="{{ route('participants.waacsp-membership.store') }}" method="POST" enctype="multipart/form-data" class="waacsp-form">
    @csrf
    <input type="hidden" name="membership_type" value="{{ $membershipType }}">
    @foreach($eligibleProgramsForType as $eligibleProgram)
        <input type="hidden" name="program_ids[]" value="{{ $eligibleProgram->id }}">
    @endforeach

    @if($membershipType === 'Associate')
    <div class="waacsp-form-section">
        <div class="waacsp-form-section-heading"><span>01</span><div><h5>Membership information</h5><p>Enter the details for your WAACSP Associate membership record.</p></div></div>
        <div class="row g-3">
            <div class="col-md-4"><label for="fname-{{ $membershipType }}">First name <b>*</b></label><input id="fname-{{ $membershipType }}" class="form-control" name="fname" value="{{ old('fname', $defaultFirstName) }}" maxlength="100" required></div>
            <div class="col-md-4"><label for="mname-{{ $membershipType }}">Middle name</label><input id="mname-{{ $membershipType }}" class="form-control" name="mname" value="{{ old('mname', $defaultMiddleName) }}" maxlength="100"></div>
            <div class="col-md-4"><label for="lname-{{ $membershipType }}">Surname <b>*</b></label><input id="lname-{{ $membershipType }}" class="form-control" name="lname" value="{{ old('lname', $defaultLastName) }}" maxlength="100" required></div>
            <div class="col-md-6"><label for="career-sector-{{ $membershipType }}">Career sector <b>*</b></label><input id="career-sector-{{ $membershipType }}" class="form-control" name="career_sector" value="{{ old('career_sector', $participant->career_sector ?? '') }}" maxlength="255" required></div>
            <div class="col-md-6"><label for="gender-{{ $membershipType }}">Gender <b>*</b></label><select id="gender-{{ $membershipType }}" class="form-select" name="gender" required><option value="">Select gender</option>@foreach(['Male', 'Female'] as $gender)<option value="{{ $gender }}" {{ old('gender', $participant->gender ?? '') === $gender ? 'selected' : '' }}>{{ $gender }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="location-{{ $membershipType }}">Location (city, country) <b>*</b></label><input id="location-{{ $membershipType }}" class="form-control" name="location" value="{{ old('location', $participant->location ?? '') }}" placeholder="City, Country" maxlength="255" required></div>
            <div class="col-md-6"><label for="linkedin-{{ $membershipType }}">LinkedIn link</label><input id="linkedin-{{ $membershipType }}" type="url" class="form-control" name="linkedin" value="{{ old('linkedin', $participant->linkedin ?? '') }}" placeholder="https://www.linkedin.com/in/..."></div>
        </div>
    </div>
    @else
    <div class="waacsp-form-section">
        <div class="waacsp-form-section-heading"><span>01</span><div><h5>Personal information</h5><p>Use the details you want WAACSP to use for your membership record.</p></div></div>
        <div class="row g-3">
            <div class="col-md-6"><label for="fname-{{ $membershipType }}">First name <b>*</b></label><input id="fname-{{ $membershipType }}" class="form-control" name="fname" value="{{ old('fname', $defaultFirstName) }}" required></div>
            <div class="col-md-6"><label for="mname-{{ $membershipType }}">Middle name</label><input id="mname-{{ $membershipType }}" class="form-control" name="mname" value="{{ old('mname') }}"></div>
            <div class="col-md-6"><label for="lname-{{ $membershipType }}">Last name <b>*</b></label><input id="lname-{{ $membershipType }}" class="form-control" name="lname" value="{{ old('lname', $defaultLastName) }}" required></div>
            <div class="col-md-6"><label for="email-{{ $membershipType }}">Email address <b>*</b></label><input id="email-{{ $membershipType }}" type="email" class="form-control" name="email" value="{{ old('email', $participant->email) }}" required></div>
            <div class="col-md-6"><label for="phone-{{ $membershipType }}">Phone (international format) <b>*</b></label><input id="phone-{{ $membershipType }}" class="form-control" name="phone" value="{{ old('phone', $participant->phone) }}" placeholder="+234..." required></div>
            <div class="col-md-6"><label for="gender-{{ $membershipType }}">Gender <b>*</b></label><select id="gender-{{ $membershipType }}" class="form-select" name="gender" required><option value="">Select gender</option>@foreach(['Male', 'Female'] as $gender)<option value="{{ $gender }}" {{ old('gender') === $gender ? 'selected' : '' }}>{{ $gender }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="dob-{{ $membershipType }}">Date of birth <b>*</b></label><input id="dob-{{ $membershipType }}" type="date" class="form-control" name="dob" value="{{ old('dob') }}" required></div>
            <div class="col-md-6"><label for="location-{{ $membershipType }}">Country / location <b>*</b></label><input id="location-{{ $membershipType }}" class="form-control" name="location" value="{{ old('location') }}" placeholder="Country or city" required></div>
        </div>
    </div>

    <div class="waacsp-form-section">
        <div class="waacsp-form-section-heading"><span>02</span><div><h5>Professional background</h5><p>Tell us about your education, work and customer service experience.</p></div></div>
        <div class="row g-3">
            <div class="col-md-6"><label for="haq-{{ $membershipType }}">Highest academic qualification <b>*</b></label><input id="haq-{{ $membershipType }}" class="form-control" name="haq" value="{{ old('haq') }}" required></div>
            <div class="col-md-6"><label for="cso-{{ $membershipType }}">Customer service certificate obtained <b>*</b></label><input id="cso-{{ $membershipType }}" class="form-control" name="cso" value="{{ old('cso') }}" required></div>
            <div class="col-md-6"><label for="org-{{ $membershipType }}">Issuing organization <b>*</b></label><input id="org-{{ $membershipType }}" class="form-control" name="org_issue" value="{{ old('org_issue') }}" required></div>
            <div class="col-md-6"><label for="year-{{ $membershipType }}">Year of issue <b>*</b></label><input id="year-{{ $membershipType }}" class="form-control" name="yo_issue" value="{{ old('yo_issue') }}" placeholder="YYYY" required></div>
            <div class="col-md-6"><label for="employed-{{ $membershipType }}">Currently employed? <b>*</b></label><select id="employed-{{ $membershipType }}" class="form-select" name="employed" required><option value="">Select an option</option>@foreach(['Yes', 'No'] as $choice)<option value="{{ $choice }}" {{ old('employed') === $choice ? 'selected' : '' }}>{{ $choice }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="organization-{{ $membershipType }}">Employer / organization</label><input id="organization-{{ $membershipType }}" class="form-control" name="employeeorganization" value="{{ old('employeeorganization') }}"></div>
            <div class="col-md-6"><label for="years-{{ $membershipType }}">Years in customer service <b>*</b></label><input id="years-{{ $membershipType }}" type="number" min="0" max="100" class="form-control" name="nyics" value="{{ old('nyics') }}" required></div>
            <div class="col-md-6"><label for="linkedin-{{ $membershipType }}">LinkedIn profile</label><input id="linkedin-{{ $membershipType }}" type="url" class="form-control" name="linkedin" value="{{ old('linkedin') }}" placeholder="https://"></div>
            <div class="col-md-6"><label for="twitter-{{ $membershipType }}">Twitter profile</label><input id="twitter-{{ $membershipType }}" type="url" class="form-control" name="twitter" value="{{ old('twitter') }}" placeholder="https://"></div>
            <div class="col-md-6"><label for="facebook-{{ $membershipType }}">Facebook profile</label><input id="facebook-{{ $membershipType }}" type="url" class="form-control" name="facebook" value="{{ old('facebook') }}" placeholder="https://"></div>
            <div class="col-12"><label for="trainingdetail-{{ $membershipType }}">Training details <b>*</b></label><textarea id="trainingdetail-{{ $membershipType }}" class="form-control" name="trainingdetail" rows="3" required>{{ old('trainingdetail') }}</textarea></div>
        </div>
    </div>
    
    <div class="waacsp-form-section">
        <div class="waacsp-form-section-heading"><span>03</span><div><h5>Your perspective</h5><p>Share your ideas for improving customer service in the region.</p></div></div>
        <div class="row g-3">
            <div class="col-md-6"><label for="view-{{ $membershipType }}">Your view on failure in excellent service delivery across the region <b>*</b></label><textarea id="view-{{ $membershipType }}" class="form-control" name="view" rows="5" maxlength="2000" required>{{ old('view') }}</textarea><small>Maximum 200 words.</small></div>
            <div class="col-md-6"><label for="solution-{{ $membershipType }}">How would you improve customer service delivery in your community? <b>*</b></label><textarea id="solution-{{ $membershipType }}" class="form-control" name="solution" rows="5" maxlength="2000" required>{{ old('solution') }}</textarea><small>Maximum 200 words.</small></div>
            <div class="col-12"><label for="certificate-{{ $membershipType }}">Customer service certificate image (JPG or PNG, max 1 MB) <b>*</b></label><input id="certificate-{{ $membershipType }}" type="file" class="form-control" name="certificate" accept="image/jpeg,image/png" required><small>Upload a clear image of your supporting certificate.</small></div>
        </div>
    </div>
    @endif

    <div class="waacsp-form-footer"><p><i class="fas fa-lock"></i> Your information will be sent securely to WAACSP for review.</p><button type="submit" class="btn waacsp-submit">Submit {{ $membershipType }} application <i class="fas fa-arrow-right ms-2"></i></button></div>
</form>
