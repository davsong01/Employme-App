@extends('dashboard.student.index')
@section('title', 'WAACSP Membership Application')
@section('content')
<style>
    .waacsp-page{max-width:1180px;margin:0 auto;padding:28px 18px 48px;color:#183044}
    .waacsp-hero{position:relative;overflow:hidden;padding:36px 40px;border-radius:22px;background:linear-gradient(120deg,#102b3f,#12665f);color:#fff;box-shadow:0 14px 36px rgba(16,43,63,.15)}
    .waacsp-hero:after{content:"";position:absolute;width:300px;height:300px;right:-95px;top:-160px;border:1px solid rgba(255,255,255,.16);border-radius:50%;box-shadow:0 0 0 30px rgba(255,255,255,.04),0 0 0 60px rgba(255,255,255,.035)}
    .waacsp-hero-kicker{display:inline-flex;gap:9px;align-items:center;padding:7px 12px;border-radius:999px;background:rgba(255,255,255,.12);color:#b8f3db;font-size:.76rem;font-weight:700;letter-spacing:.1em}
    .waacsp-hero h1{margin:15px 0 9px;color:#fff;font-size:clamp(1.8rem,3vw,2.5rem);font-weight:750}
    .waacsp-hero p{max-width:780px;margin:0;color:rgba(255,255,255,.8);font-size:1rem;line-height:1.65}
    .waacsp-membership-card{margin-top:24px;border:1px solid #e4ebef;border-radius:20px;background:#fff;box-shadow:0 8px 28px rgba(24,48,68,.06);overflow:hidden}
    .waacsp-membership-head{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;padding:25px 28px;background:#f8fbfc;border-bottom:1px solid #e8eef1}
    .waacsp-membership-head h2{margin:0 0 7px;font-size:1.4rem;font-weight:700;color:#173347}
    .waacsp-membership-head p{margin:0;color:#70818c}
    .waacsp-eligible{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
    .waacsp-eligible span{display:inline-flex;align-items:center;gap:7px;padding:7px 11px;border-radius:8px;background:#eaf5f2;color:#246c61;font-size:.86rem;font-weight:600}
    .waacsp-membership-body{padding:28px}
    .waacsp-status{flex:0 0 auto;padding:8px 12px;border-radius:999px;font-size:.82rem;font-weight:700}
    .waacsp-status.sent{background:#e6f5ed;color:#187648}.waacsp-status.failed{background:#fff3d9;color:#8a5a00}
    .waacsp-form-section+.waacsp-form-section{margin-top:32px;padding-top:29px;border-top:1px solid #e8eef1}
    .waacsp-form-section-heading{display:flex;align-items:flex-start;gap:13px;margin-bottom:19px}
    .waacsp-form-section-heading>span{display:grid;place-items:center;flex:0 0 35px;height:35px;border-radius:10px;background:#e9f4f1;color:#1b7767;font-size:.77rem;font-weight:800}
    .waacsp-form-section-heading h5{margin:0 0 3px;color:#173347;font-size:1.08rem;font-weight:700}
    .waacsp-form-section-heading p{margin:0;color:#82919a;font-size:.9rem}
    .waacsp-form label{display:block;margin-bottom:7px;color:#344b5b;font-size:.88rem;font-weight:650}
    .waacsp-form label b{color:#d34c4c}
    .waacsp-form .form-control,.waacsp-form .form-select{min-height:46px;border:1px solid #d8e2e8;border-radius:10px;padding:10px 13px;color:#243c4e;background-color:#fff;box-shadow:none}
    .waacsp-form textarea.form-control{min-height:130px;resize:vertical}
    .waacsp-form .form-control:focus,.waacsp-form .form-select:focus{border-color:#49a893;box-shadow:0 0 0 3px rgba(73,168,147,.13)}
    .waacsp-form small{display:block;margin-top:6px;color:#82919a;font-size:.78rem}
    .waacsp-form-footer{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-top:30px;padding-top:22px;border-top:1px solid #e8eef1}
    .waacsp-form-footer p{margin:0;color:#70818c;font-size:.86rem}.waacsp-form-footer p i{margin-right:6px;color:#23836e}
    .waacsp-submit{border:0;border-radius:10px;padding:13px 19px;background:#167d6d;color:#fff;font-weight:700}.waacsp-submit:hover{background:#116859;color:#fff}
    @media(max-width:767px){.waacsp-page{padding:18px 10px 32px}.waacsp-hero{padding:27px 22px}.waacsp-membership-head,.waacsp-membership-body{padding:20px}.waacsp-membership-head{flex-direction:column}.waacsp-form-footer{align-items:stretch;flex-direction:column}.waacsp-submit{width:100%}}
</style>
<main class="waacsp-page">
    @include('layouts.partials.alerts')
    <header class="waacsp-hero">
        <span class="waacsp-hero-kicker"><i class="fas fa-award"></i> WEST AFRICA ASSOCIATION OF CUSTOMER SERVICE PROFESSIONALS</span>
        <h1>WAACSP membership application</h1>
        <p>Complete your application for professional membership. Your eligible training programs determine the membership type available to you; each type is reviewed and submitted separately.</p>
    </header>

    @foreach(['Associate', 'Certified', 'Professional', 'Fellow'] as $membershipType)
        @php
            $programs = $eligiblePrograms->get($membershipType, collect());
            $application = $applications->get($membershipType);
        @endphp
        @continue($programs->isEmpty())

        <section class="waacsp-membership-card">
            <div class="waacsp-membership-head">
                <div>
                    <h2>{{ $membershipType }} membership</h2>
                    <p>Eligible through the following training{{ $programs->count() === 1 ? '' : 's' }}:</p>
                    <div class="waacsp-eligible">
                        @foreach($programs as $program)
                            <span><i class="fas fa-check-circle"></i> {{ $program->p_name }}</span>
                        @endforeach
                    </div>
                </div>
                @if($application?->sync_status === 'sent')
                    <span class="waacsp-status sent"><i class="fas fa-check me-1"></i> Sent to WAACSP</span>
                        @elseif($application)
                            <span class="waacsp-status sent"><i class="fas fa-check me-1"></i> Application received</span>
                @endif
            </div>
            <div class="waacsp-membership-body">
                @if(!$application)
                    @include('dashboard.student.waacsp-membership.application-form', [
                        'membershipType' => $membershipType,
                        'eligibleProgramsForType' => $programs,
                        'participant' => resolveAuthUser(),
                    ])
                @else
                    @if($application->sync_status === 'sent')
                        <div class="alert alert-success mb-0">Your application was sent to WAACSP for review{{ $application->submitted_at ? ' on ' . $application->submitted_at->format('M j, Y') : '' }}.</div>
                    @else
                        <div class="alert alert-success mb-0">Your application was received successfully.</div>
                    @endif
                @endif
            </div>
        </section>
    @endforeach
</main>
@endsection
