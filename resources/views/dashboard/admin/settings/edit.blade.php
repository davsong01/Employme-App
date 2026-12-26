@extends('dashboard.admin.index')
@section('title', 'Settings' )
@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12 col-lg-12 col-sm-12">
            <div class="card">
                <div class="card-body">
                    <div class="card-title">
                        @include('layouts.partials.alerts')
                        <h4 class="card-title">Update App Settings</h4>
                    </div>
                   <form action="{{route('settings.update', 1)}}" method="POST"
                        enctype="multipart/form-data" class="pb-2">
                        {{ method_field('PATCH') }}
                         {{ csrf_field() }}
                        <div class="row g-3">
                            <div class="col-md-6 col-lg-6 col-sm-12">
                                <div class="mb-3">
                                    <label>Official Email *</label>
                                    <input type="text" name="OFFICIAL_EMAIL" value="{{ old('OFFICIAL_EMAIL') ?? $setting->OFFICIAL_EMAIL}}" class="form-control" required>
                                </div>

                                <!--Gives the first error for input name-->
                                <div><small style="color:red">{{ $errors->first('OFFICIAL_EMAIL')}}</small></div>
                                
                                 <div class="mb-3">
                                    <label>Terms and conditions link</label>
                                    <input type="text" name="tac_link" value="{{ old('tac_link') ?? $setting->tac_link}}" class="form-control">
                                </div>
                                
                                <!--Gives the first error for input name-->
                                <div><small style="color:red">{{ $errors->first('token')}}</small></div>
                                <div class="mb-3">
                                    <label>Currency Abbreviation *</label>
                                    <input type="text" name="CURR_ABBREVIATION" value="{{ old('CURR_ABBREVIATION') ??  $setting->CURR_ABBREVIATION}}"value="{{ old('CURR_ABBREVIATION') ?? $setting->CURR_ABBREVIATION}}"
                                        class="form-control" required>
                                </div>
                                <div><small style="color:red">{{ $errors->first('CURR_ABBREVIATION')}}</small></div>
                                <div class="mb-3">
                                    <label>Default Currency code *</label>
                                    <input type="text" name="DEFAULT_CURRENCY" value="{!! old('DEFAULT_CURRENCY') ??  $setting->DEFAULT_CURRENCY !!}"       class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label>Phone</label>
                                    <input type="text" name="token" value="{{ old('phone') ?? $setting->phone}}" class="form-control">
                                </div>
                                <div><small style="color:red">{{ $errors->first('DEFAULT_CURRENCY')}}</small></div>             
                                <div class="mb-3">
                                    <label>Address on receipt (You can use html tags)*</label>
                                    <textarea style="height: 132px;" name="ADDRESS_ON_RECEIPT" value="{{ old('ADDRESS_ON_RECEIPT') ??  $setting->ADDRESS_ON_RECEIPT}}"
                                        class="form-control" required>{{ old('ADDRESS_ON_RECEIPT') ?? $setting->ADDRESS_ON_RECEIPT}}</textarea>
                                </div>
                                <div class="mb-3">
                                    <label>Allow Whatsapp Chat</label>
                                    <select name="allow_whatsapp_chat" class="form-control" id="allow_whatsapp_chat" required>
                                        <option value="" selected>Select</option>
                                        <option value="yes" {{ $setting->allow_whatsapp_chat == 'yes' ? 'selected' : '' }}>Yes</option>
                                        <option value="no" {{ $setting->allow_whatsapp_chat == 'no' ? 'selected' : '' }}>No</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label>Allow Transfer button on checkout</label>
                                    <select name="allow_transfer_button" class="form-control" id="allow_transfer_button" required>
                                        <option value="" selected>Select</option>
                                        <option value="yes" {{ $setting->allow_transfer_button == 'yes' ? 'selected' : '' }}>Yes</option>
                                        <option value="no" {{ $setting->allow_transfer_button == 'no' ? 'selected' : '' }}>No</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label>Facebook Link</label>
                                    <input type="text" name="facebook_link" class="form-control" value="{{ old('facebook_link') ??  $setting->facebook_link }}">
                                </div>
                                <div class="mb-3">
                                    <label>Twitter Link</label>
                                    <input type="text" name="twitter_link" class="form-control" value="{{ old('twitter_link') ??  $setting->twitter_link }}">
                                </div>
                                <div class="mb-3">
                                    <label>Instagram Link</label>
                                    <input type="text" name="instagram_link" class="form-control" value="{{ old('instagram_link') ??  $setting->instagram_link }}">
                                </div>
                              
                                <div class="mb-3">
                                    <label>Email Provider</label>
                                    <select name="email_provider" class="form-control" id="email_provider" required>
                                        <option value="" selected>Select...</option>
                                        <option value="default" {{ $setting->email_provider == 'default' ? 'selected' : '' }}>Default</option>
                                        {{-- <option value="gmail" {{ $setting->email_provider == 'gmail' ? 'selected' : '' }}>Gmail</option> --}}
                                        <option value="elastic" {{ $setting->email_provider == 'elastic' ? 'selected' : '' }}>Elastic</option>
                                    </select>
                                </div>
                        @include('dashboard.admin.partials.assessment-email-settings', ['emailSettings' => $setting->assessment_email_settings ?? [], 'global' => true])
                            </div>
                            <div class="col-md-6 col-lg-6 col-sm-12">
                                <div class="mb-3">
                                    <label>Program Coordinator *</label>
                                    <input type="text" name="program_coordinator" value="{!! old('program_coordinator') ??  $setting->program_coordinator !!}" 
                                        class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label>WAACSP Token</label>
                                    <input type="text" name="token" value="{{ old('token') ?? $setting->token}}" class="form-control">
                                </div>
                                <div><small style="color:red">{{ $errors->first('program_coordinator')}}</small></div>             
                                <div class="mb-3">
                                    <label for="primary_color">Primary colour</label>
                                    <input type="text" class="form-control" id="primary_color" minlength="7" maxlength="7" name="primary_color" placeholder="Eg #000000" title="accepts only color code" pattern="#[\daA-fF]{6}" value="{{ old('primary_color') ?? $setting->primary_color }}" required>
                                <div><small style="color:red">{{ $errors->first('primary_color')}}</small></div>
                                </div>
                                <div class="mb-3">
                                    <label for="secondary_color">Secondary colour</label>
                                    <input type="text" class="form-control" id="secondary_color" minlength="7" maxlength="7" name="secondary_color" placeholder="Eg #000000" title="accepts only color code" pattern="#[\daA-fF]{6}" value="{{ old('secondary_color') ?? $setting->secondary_color }}" required>
                                    <div><small style="color:red">{{ $errors->first('secondary_color')}}</small></div>
                                </div>
                                <div class="mb-3">
                                    <label>Frontend Template</label>
                                    <select name="frontend_template" class="form-control" id="frontend_template" required>
                                        @foreach($templates as $template)
                                        <option value="{{ $template->id }}" {{ $setting->frontend_template == $template->id ? 'selected' : '' }}>{{ $template->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label>About Link</label>
                                    <input type="text" name="about_link" class="form-control" value="{{ old('about_link') ??  $setting->about_link }}">
                                </div>
                                <div class="mb-3">
                                    <label>Privacy Link</label>
                                    <input type="text" name="privacy_link" class="form-control" value="{{ old('privacy_link') ??  $setting->privacy_link }}">
                                </div>
                                <div class="col-md-12 d-flex">
                                    <div class="col-md-4 pe-3">
                                        <img src="{{ asset(\App\Models\Settings::value('favicon')) }}" alt="favicon" style="width: 64px;"/>
                                    </div>
                                    <div class="col-md-8 ps-0">
                                        <label>Replace site favicon</label>
                                        <input type="file" name="favicon"  class="form-control" accept="image">
                                    </div>
                                </div>
                                <div class="col-md-12 d-flex">
                                    <div class="col-md-4 pe-3">
                                        <img src="{{ asset(\App\Models\Settings::value('logo')) }}" alt="logo" style="width: 170px;" >
                                    </div>
                                    <div class="col-md-8 ps-0">
                                        <label>Replace site logo (152px by 60px preferred)</label>
                                        <input type="file" name="logo"  class="form-control" accept="image">
                                    </div>
                                </div>
                                <div class="col-md-12 d-flex">
                                    <div class="col-md-4 pe-3">
                                        <img src="{{ asset(\App\Models\Settings::value('banner')) }}" alt="banner" style="width: 95px">
                                    </div>
                                    <div class="col-md-8 ps-0">
                                        <label>Replace site banner (1280px by 853px preferred)</label>
                                        <input type="file" name="banner"  class="form-control" accept="image">
                                    </div>
                                </div>
                            </div>
                        </div>  
                        <fieldset class="border rounded p-3 mb-3">
                            <legend class="float-none w-auto px-2 fs-5 fw-bold">WAACSP Membership</legend>
                            <div class="mb-3">
                                <label for="waacsp_membership_status">Enable WAACSP membership applications site-wide?</label>
                                <select name="waacsp_membership_status" id="waacsp_membership_status" class="form-control" required>
                                    <option value="no" {{ old('waacsp_membership_status', $setting->waacsp_membership_status ?? 'no') === 'no' ? 'selected' : '' }}>No</option>
                                    <option value="yes" {{ old('waacsp_membership_status', $setting->waacsp_membership_status ?? 'no') === 'yes' ? 'selected' : '' }}>Yes</option>
                                </select>
                                <small class="text-muted">When disabled, participants will not see the WAACSP membership application menu.</small>
                            </div>
                        </fieldset>
                        {{-- {{dd($setting->site_access_settings)}} --}}
                       <div class="row" style="background-color:red;padding:10px;color:white">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label>Web Access</label>
                                    <select name="site_access_settings[web_access]" class="form-control" id="site_access_settings[web_access]" required>
                                        <option value="enabled" {{ $setting?->site_access_settings?->web_access == 'enabled' ? 'selected' : '' }}>Enabled</option>
                                        <option value="disabled" {{ $setting?->site_access_settings?->web_access == 'disabled' ? 'selected' : '' }}>Disabled</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label>Admin Access</label>
                                    <select name="site_access_settings[admin_access]" class="form-control" id="site_access_settings[admin_access]" required>
                                        <option value="enabled" {{ $setting?->site_access_settings?->admin_access == 'enabled' ? 'selected' : '' }}>Enabled</option>
                                        <option value="disabled" {{ $setting?->site_access_settings?->admin_access == 'disabled' ? 'selected' : '' }}>Disabled</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label>Company Access</label>
                                    <select name="site_access_settings[company_access]" class="form-control" id="site_access_settings[company_access]" required>
                                        <option value="enabled" {{ $setting?->site_access_settings?->company_access == 'enabled' ? 'selected' : '' }}>Enabled</option>
                                        <option value="disabled" {{ $setting?->site_access_settings?->company_access == 'disabled' ? 'selected' : '' }}>Disabled</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label>Mobile App Access</label>
                                    <select name="site_access_settings[mobile_access]" class="form-control" id="site_access_settings[mobile_access]" required>
                                        <option value="enabled" {{ $setting?->site_access_settings?->mobile_access == 'enabled' ? 'selected' : '' }}>Enabled</option>
                                        <option value="disabled" {{ $setting?->site_access_settings?->mobile_access == 'disabled' ? 'selected' : '' }}>Disabled</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <button class="btn btn-primary" style="width:100%">Update Settings</button>
                        </div>

                    </form>
            </div>
        </div>
    </div>
</div>
@endsection
