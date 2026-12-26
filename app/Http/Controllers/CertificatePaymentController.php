<?php

namespace App\Http\Controllers;

use App\Models\CertificatePaymentProof;
use App\Models\Certificate;
use App\Models\Program;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificatePaymentController extends Controller
{
    public function create(Program $program)
    {
        abort_unless(checkRoleHas(['Student']), 403);
        abort_unless(resolveAuthUser()->programs()->whereKey($program->id)->exists(), 403);
        abort_unless($program->monetize_certificate === 'yes', 404);

        $proof = CertificatePaymentProof::where('user_id', resolveAuthUser()->id)->where('program_id', $program->id)->first();
        $accounts = getAccounts($program->id);
        return view('dashboard.student.certificates.payment', compact('program', 'proof', 'accounts'));
    }

    public function store(Request $request, Program $program)
    {
        abort_unless(checkRoleHas(['Student']), 403);
        abort_unless(resolveAuthUser()->programs()->whereKey($program->id)->exists(), 403);
        abort_unless($program->monetize_certificate === 'yes', 404);

        $request->validate(['file' => 'required|image|max:2048']);
        $user = resolveAuthUser();
        $existing = CertificatePaymentProof::where('user_id', $user->id)->where('program_id', $program->id)->first();
        abort_if($existing?->status === 'approved', 409, 'Certificate payment has already been approved.');
        abort_if($existing?->status === 'pending', 409, 'Your certificate payment proof is awaiting review.');

        $path = $request->file('file')->store('certificate-payments/' . $user->id, 'uploads');
        if ($existing?->file) Storage::disk('uploads')->delete($existing->file);

        $proof = CertificatePaymentProof::updateOrCreate(
            ['user_id' => $user->id, 'program_id' => $program->id],
            ['amount' => $program->certificate_fee, 'file' => $path, 'status' => 'pending', 'admin_note' => null, 'reviewed_by' => null, 'reviewed_at' => null]
        );

        $certificate = Certificate::where('user_id', $user->id)->where('program_id', $program->id)->first();
        $participantCertificateAccess = (int) Transaction::where('user_id', $user->id)
            ->where('program_id', $program->id)
            ->value('show_certificate') === 1;

        try {
            app(\App\Services\Emails\EmailService::class)->sendEmail([
                'type' => 'certificate_payment_proof',
                'recipient' => \App\Models\Settings::value('OFFICIAL_EMAIL'),
                'proof' => $proof,
                'participant' => $user,
                'program' => $program,
                'certificate' => $certificate,
                'participant_certificate_access' => $participantCertificateAccess,
                'training_certificate_status' => (int) $program->show_certificate === 1 ? 'Enabled' : 'Disabled',
                'review_url' => route('certificate.payment.proofs'),
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return back()->with('message', 'Your certificate payment proof was submitted for review.');
    }

    public function adminIndex(Request $request)
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        $proofs = CertificatePaymentProof::with(['user', 'program', 'reviewer'])
            ->when($request->filled('status') && in_array($request->status, ['pending', 'approved', 'rejected'], true), fn ($query) => $query->where('status', $request->status))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        $pageProofs = $proofs->getCollection();
        $userIds = $pageProofs->pluck('user_id')->unique();
        $programIds = $pageProofs->pluck('program_id')->unique();
        $certificates = Certificate::whereIn('user_id', $userIds)->whereIn('program_id', $programIds)->get()->keyBy(fn ($certificate) => $certificate->user_id . ':' . $certificate->program_id);
        $transactions = Transaction::whereIn('user_id', $userIds)->whereIn('program_id', $programIds)->get(['user_id', 'program_id', 'show_certificate'])->keyBy(fn ($transaction) => $transaction->user_id . ':' . $transaction->program_id);
        foreach ($pageProofs as $proof) {
            $key = $proof->user_id . ':' . $proof->program_id;
            $certificate = $certificates->get($key);
            $proof->setAttribute('certificate_record_exists', (bool) $certificate);
            $proof->setAttribute('certificate_number', $certificate?->certificate_number);
            $proof->setAttribute('participant_certificate_access', (int) ($transactions->get($key)?->show_certificate ?? 0) === 1);
            $proof->setAttribute('training_certificate_status', (int) ($proof->program?->show_certificate ?? 0) === 1 ? 'Enabled' : 'Disabled');
        }
        return view('dashboard.admin.certificates.payment-proofs', compact('proofs'));
    }

    public function review(Request $request, CertificatePaymentProof $proof)
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'admin_note' => 'nullable|string|max:1000']);
        if ($data['status'] === 'approved' && !Transaction::where('user_id', $proof->user_id)->where('program_id', $proof->program_id)->exists()) {
            return back()->with('error', 'Participant program payment record was not found; certificate access was not changed.');
        }
        $proof->forceFill([
            'status' => $data['status'],
            'admin_note' => $data['admin_note'] ?? null,
            'reviewed_by' => resolveAuthUser()->id,
            'reviewed_at' => now(),
        ])->save();
        if ($data['status'] === 'approved') {
            Transaction::where('user_id', $proof->user_id)
                ->where('program_id', $proof->program_id)
                ->update(['show_certificate' => 1]);
        }

        if ($data['status'] === 'rejected') {
            try {
                app(\App\Services\Emails\EmailService::class)->sendEmail([
                    'type' => 'certificate_payment_proof_rejected',
                    'recipient' => $proof->user?->email,
                    'proof' => $proof,
                    'participant' => $proof->user,
                    'program' => $proof->program,
                    'admin_note' => $data['admin_note'] ?? null,
                    'resubmit_url' => route('participants.certificate-payment.create', $proof->program_id),
                ]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        } else {
            try {
                $membershipApplicationAvailable = $proof->program?->allow_waacsp_membership === 'yes'
                    && $proof->program?->waacsp_membership_requires_paid_certificate === 'yes'
                    && in_array($proof->program?->waacsp_membership_type, ['Associate', 'Certified', 'Professional', 'Fellow'], true)
                    && \App\Models\Settings::value('waacsp_membership_status') === 'yes';

                app(\App\Services\Emails\EmailService::class)->sendEmail([
                    'type' => 'certificate_payment_proof_approved',
                    'recipient' => $proof->user?->email,
                    'proof' => $proof,
                    'participant' => $proof->user,
                    'program' => $proof->program,
                    'membership_application_url' => $membershipApplicationAvailable
                        ? route('participants.waacsp-membership.index')
                        : null,
                ]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
        return back()->with('message', $data['status'] === 'rejected'
            ? 'Certificate payment proof rejected. The participant was asked to upload another proof.'
            : 'Certificate payment proof approved.');
    }

    public function proofFile(CertificatePaymentProof $proof)
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        abort_unless(Storage::disk('uploads')->exists($proof->file), 404);
        return Storage::disk('uploads')->response($proof->file);
    }
}
