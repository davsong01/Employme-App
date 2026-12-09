<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class AssessmentCronController extends Controller
{
    public function processAttempts(Request $request): JsonResponse
    {
        $expectedToken = (string) config('services.assessment_cron.token', '');
        $providedToken = (string) ($request->bearerToken() ?: $request->query('token', ''));

        abort_unless(strlen($expectedToken) >= 32 && hash_equals($expectedToken, $providedToken), 403, 'Invalid cron token.');

        $exitCode = Artisan::call('assessments:process');

        return response()->json([
            'success' => $exitCode === 0,
            'output' => trim(Artisan::output()),
        ], $exitCode === 0 ? 200 : 503);
    }
}
