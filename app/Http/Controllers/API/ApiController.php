<?php

namespace App\Http\Controllers\API;

use App\Setting;
use App\Models\User;
use App\Models\Module;
use App\Models\Result;
use App\Models\Settings;
use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\CertificateService;

class ApiController extends Controller
{
    public function show(Request $request)
    {
        $providedReference = (string) $request->input('ref');
        if (!hash_equals(md5('PASSWACSP_#12345'), $providedReference)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized Access.'], 401);
        }

        $request->validate(['email' => 'required|email']);
        $user = User::with(['program.scoresettings', 'certificate', 'results.module'])
            ->where('program_id', '<>', 3)
            ->where('email', $request->email)
            ->where('roles', 'Student')
            ->latest('created_at')
            ->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'No Employme student record was found for this email address.',
            ], 404);
        }

        if (!$user->program) {
            return response()->json([
                'success' => false,
                'message' => 'The Employme student record has no training program attached.',
            ], 422);
        }

        $classTestScore = 0;
        $certificationScore = 0;
        $emailTestScore = 0;
        $rolePlayScore = 0;
        $hasClassTest = false;
        foreach ($user->results ?? [] as $result) {
            $module = $result->module;
            if (!$module) {
                continue;
            }

            $rolePlayScore += (float) ($result->role_play_score ?? 0);
            $emailTestScore += (float) ($result->email_test_score ?? 0);
            $certificationScore += (float) ($result->certification_test_score ?? 0);

            if ($module->type === 'Class Test') {
                $hasClassTest = true;
                $classTestScore += (float) ($result->class_test_score ?? 0);
            }
        }

        $testScore = 0;
        if ($hasClassTest) {
            $obtainable = Module::where('program_id', $user->program_id)
                ->where('type', 'Class Test')
                ->where('computation_status', 1)
                ->withCount('questions')
                ->get()
                ->sum('questions_count');
            $classTestWeight = (float) ($user->program->scoresettings->class_test ?? 0);
            if ($obtainable > 0) {
                $testScore = (int) round(($classTestScore * $classTestWeight) / $obtainable);
            }
        }

        $totalScore = $certificationScore + $testScore + $emailTestScore + $rolePlayScore;
        $registeredAt = $user->certificate?->created_at ?? $user->created_at;
        $participant = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'training' => $user->program->p_name,
            'balance' => $user->balance,
            'score' => $totalScore,
            'rating' => $this->calculateRating($totalScore),
            'registered' => ['date' => $registeredAt],
        ];
        $message = $totalScore >= 75
            ? "<strong style='color:green'>CERTIFIED on ".config('app.name')."</strong>"
            : "<strong style='color:red'>NOT CERTIFIED on ".config('app.name')."</strong>";

        return response()->json(['success' => true, 'data' => $participant, 'message' => $message]);
    }

    private function calculateRating($score)
    {
        if ($score < 75) return 0;
        if ($score <= 85) return 1;
        if ($score <= 94) return 3;
        if ($score <= 99) return 4;
        return 5;
    }

    public function verifyCertificateNumber(Request $request, CertificateService $certificate ){
        $appToken = (string) config('services.waacsp_membership.api_token');
        if (trim($appToken) === '') {
            return response()->json([
                'error' => 'EmployMe WAACSP API token is not configured.',
            ], 503);
        }

        $encodedToken = base64_decode((string) $request->header('token'), true);
        $token = $encodedToken === false ? false : base64_decode($encodedToken, true);
        if ($token === false || !hash_equals($appToken, $token)) {
            return response()->json([
                'error' => 'Could not honour request, Invalid Credentials',
            ], 401);
        }

        $certificate_number = $certificate->normalizeCertificateNumber($request->get('certificate_number'));
        $service = $certificate->verify($certificate_number);
        
        return response()->json($service, 200);
    }
}
