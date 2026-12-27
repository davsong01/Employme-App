<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\Settings;
use App\Models\WaacspMembershipApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WaacspMembershipApplicationController extends Controller
{
    private const MEMBERSHIP_TYPES = ['Associate', 'Certified', 'Professional', 'Fellow'];

    private function eligiblePrograms()
    {
        return resolveAuthUser()->programs()
            ->where('programs.allow_waacsp_membership', 'yes')
            ->whereIn('programs.waacsp_membership_type', self::MEMBERSHIP_TYPES)
            ->where(function ($query) {
                $userId = resolveAuthUser()->id;
                $query->where(function ($tiedToPayment) use ($userId) {
                    $tiedToPayment->where('programs.waacsp_membership_requires_paid_certificate', 'yes')
                        ->whereExists(function ($proofs) use ($userId) {
                            $proofs->selectRaw('1')
                                ->from('certificate_payment_proofs')
                                ->whereColumn('certificate_payment_proofs.program_id', 'programs.id')
                                ->where('certificate_payment_proofs.user_id', $userId)
                                ->where('certificate_payment_proofs.status', 'approved');
                        });
                })->orWhere(function ($untiedToPayment) use ($userId) {
                    $untiedToPayment->where(function ($setting) {
                        $setting->whereNull('programs.waacsp_membership_requires_paid_certificate')
                            ->orWhere('programs.waacsp_membership_requires_paid_certificate', '!=', 'yes');
                    })->whereHas('users', function ($participants) use ($userId) {
                        $participants->whereKey($userId)->where('program_user.show_certificate', 1);
                    });
                });
            })
            ->get(['programs.id', 'programs.p_name', 'programs.waacsp_membership_type'])
            ->groupBy('waacsp_membership_type');
    }

    public function index()
    {
        abort_unless(checkRoleHas(['Student']), 403);
        abort_unless(Settings::value('waacsp_membership_status') === 'yes', 404);

        $eligiblePrograms = $this->eligiblePrograms();
        abort_if($eligiblePrograms->isEmpty(), 403);

        $applications = WaacspMembershipApplication::where('user_id', resolveAuthUser()->id)
            ->get()
            ->keyBy('membership_type');

        return view('dashboard.student.waacsp-membership.index', compact('eligiblePrograms', 'applications'));
    }

    private function sendToWaacsp(WaacspMembershipApplication $application): bool
    {
        $token = Settings::value('token') ?: config('services.waacsp_membership.api_token');
        if (!$token) {
            $application->update(['sync_status' => 'failed', 'sync_response' => 'WAACSP API token is not configured.', 'submitted_at' => null]);
            return false;
        }

        $certificateExists = $application->certificate_path && Storage::disk('uploads')->exists($application->certificate_path);
        if (!$certificateExists && $application->membership_type !== 'Associate') {
            $application->update(['sync_status' => 'failed', 'sync_response' => 'The uploaded certificate image could not be found.', 'submitted_at' => null]);
            return false;
        }

        $programIds = array_map('intval', $application->program_ids ?? []);
        $programs = Program::whereIn('id', $programIds)->get(['id', 'p_name']);
        $file = null;
        $application->update(['sync_status' => 'pending', 'sync_response' => null]);

        try {
            $request = Http::acceptJson()
                ->withToken($token)
                ->timeout(30);
            if ($certificateExists) {
                $file = fopen(Storage::disk('uploads')->path($application->certificate_path), 'r');
                $request = $request->attach('certificate', $file, basename($application->certificate_path));
            }
            $response = $request->post(config('services.waacsp_membership.api_url'), [
                ...($application->application_data ?? []),
                'application_type' => $application->membership_type,
                'source' => 'employme',
                'employme_application_id' => $application->id,
                'program_ids' => json_encode($programIds),
                'program_names' => json_encode($programs->pluck('p_name')->values()->all()),
            ]);

            $successful = $response->successful();
            $application->update([
                'sync_status' => $successful ? 'sent' : 'failed',
                'sync_response' => $response->body(),
                'submitted_at' => $successful ? now() : null,
            ]);

            return $successful;
        } catch (\Throwable $exception) {
            report($exception);
            $application->update(['sync_status' => 'failed', 'sync_response' => $exception->getMessage(), 'submitted_at' => null]);
            return false;
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }

    public function adminIndex(Request $request)
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        $applications = WaacspMembershipApplication::with('user')
            ->when($request->filled('status') && in_array($request->status, ['sent', 'failed', 'pending'], true), fn ($query) => $query->where('sync_status', $request->status))
            ->latest()
            ->paginate(50)
            ->withQueryString();
        $programs = Program::whereIn('id', $applications->getCollection()->flatMap(fn ($application) => $application->program_ids ?? [])->unique())->get(['id', 'p_name'])->keyBy('id');

        return view('dashboard.admin.waacsp-applications.index', compact('applications', 'programs'));
    }

    public function adminTestConnection()
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        abort_unless(canUserAccessPermission(['admin.waacsp-applications.index'])['admin.waacsp-applications.index'], 403);

        $url = config('services.waacsp_membership.api_url');
        $token = Settings::value('token') ?: config('services.waacsp_membership.api_token');

        if (!$url || !$token) {
            return back()->with('error', 'Connection test could not run because the WAACSP API URL or token is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->connectTimeout(5)
                ->timeout(10)
                ->post($url, []);

            if ($response->successful() || $response->status() === 422) {
                return back()->with('message', 'Connection successful. The WAACSP API is reachable and accepted the configured token.');
            }

            $details = trim(strip_tags((string) ($response->json('message') ?: $response->body())));
            return back()->with('error', 'Connection test failed (HTTP '.$response->status().'). '.\Illuminate\Support\Str::limit($details, 250));
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('error', 'Connection test failed. The WAACSP API could not be reached: '.\Illuminate\Support\Str::limit($exception->getMessage(), 250));
        }
    }

    public function adminResend(WaacspMembershipApplication $application)
    {
        abort_unless(checkRoleHas(['Admin', 'Grader', 'Facilitator']), 403);
        abort_unless(canUserAccessPermission(['admin.waacsp-applications.index'])['admin.waacsp-applications.index'], 403);
        abort_if($application->sync_status === 'sent', 409, 'This application has already been accepted by WAACSP.');

        if ($this->sendToWaacsp($application)) {
            return back()->with('message', 'WAACSP accepted the application on resend.');
        }

        return back()->with('error', 'The resend failed. See the updated WAACSP response in the admin log.');
    }

    public function store(Request $request)
    {
        abort_unless(checkRoleHas(['Student']), 403);
        abort_unless(Settings::value('waacsp_membership_status') === 'yes', 404);

        $rules = [
            'membership_type' => 'required|in:' . implode(',', self::MEMBERSHIP_TYPES),
            'program_ids' => 'required|array|min:1',
            'program_ids.*' => 'required|integer',
        ];

        if ($request->input('membership_type') === 'Associate') {
            $rules += [
                'fname' => 'required|string|min:2|max:100',
                'mname' => 'nullable|string|max:100',
                'lname' => 'required|string|min:2|max:100',
                'career_sector' => 'required|string|max:255',
                'gender' => 'required|in:Male,Female',
                'location' => 'required|string|max:255',
                'linkedin' => 'nullable|url|max:255',
            ];
        } else {
            $rules += [
            'fname' => 'required|string|min:2|max:100',
            'mname' => 'nullable|string|max:100',
            'lname' => 'required|string|min:2|max:100',
            'phone' => 'required|string|max:40',
            'email' => 'required|email|max:255',
            'gender' => 'required|in:Male,Female',
            'dob' => 'required|date',
            'haq' => 'required|string|max:255',
            'location' => 'required|string|max:255',
            'employed' => 'required|in:Yes,No',
            'employeeorganization' => 'nullable|string|max:255',
            'cso' => 'required|string|max:255',
            'org_issue' => 'required|string|max:2000',
            'yo_issue' => 'required|string|max:2000',
            'nyics' => 'required|integer|min:0|max:100',
            'trainingdetail' => 'required|string|max:2000',
            'solution' => 'required|string|max:2000',
            'view' => 'required|string|max:2000',
            'linkedin' => 'nullable|url|max:255',
            'twitter' => 'nullable|url|max:255',
            'facebook' => 'nullable|url|max:255',
            'certificate' => 'required|image|mimes:jpg,jpeg,png|max:1024',
            ];
        }

        $validated = $request->validate($rules, [
            'nyics.max' => 'Years in customer service must not exceed 100 years.',
        ]);

        $user = resolveAuthUser();
        if ($validated['membership_type'] === 'Associate') {
            if (blank($user->email) || blank($user->phone)) {
                return back()->withErrors(['membership_type' => 'Add an email address and phone number to your EmployMe profile before submitting this application.'])->withInput();
            }
            $validated['email'] = $user->email;
            $validated['phone'] = $user->phone;
        }
        $eligiblePrograms = $this->eligiblePrograms()->get($validated['membership_type'], collect());
        $selectedProgramIds = collect($validated['program_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $allowedProgramIds = $eligiblePrograms->pluck('id')->map(fn ($id) => (int) $id);

        abort_if($selectedProgramIds->isEmpty() || $selectedProgramIds->diff($allowedProgramIds)->isNotEmpty(), 403);

        $existingApplication = WaacspMembershipApplication::where('user_id', $user->id)
            ->where('membership_type', $validated['membership_type'])
            ->first();
        if ($existingApplication?->sync_status === 'sent') {
            return back()->with('message', "Your {$validated['membership_type']} membership application has already been sent to WAACSP.");
        }

        $certificatePath = null;
        if ($request->hasFile('certificate')) {
            $certificatePath = $request->file('certificate')->storeAs(
                'waacsp-membership-applications/' . $user->id,
                Str::uuid() . '.' . $request->file('certificate')->getClientOriginalExtension(),
                'uploads'
            );
        }

        $formData = collect($validated)->except(['program_ids', 'certificate', 'membership_type'])->all();
        $application = WaacspMembershipApplication::updateOrCreate(
            ['user_id' => $user->id, 'membership_type' => $validated['membership_type']],
            [
                'program_ids' => $selectedProgramIds->all(),
                'application_data' => $formData,
                'certificate_path' => $certificatePath,
                'sync_status' => 'pending',
                'sync_response' => null,
            ]
        );

        $this->sendToWaacsp($application);

        return back()->with('message', 'Your application was received successfully.');
    }
}
