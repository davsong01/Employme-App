<?php

namespace App\Services\Assessments;

use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Never choose or delete a legacy duplicate on behalf of a marker. */
class AssessmentDataGuard
{
    public function batchIssues($enrolments, string $phase = 'post'): array
    {
        $rows = collect($enrolments);
        if ($rows->isEmpty()) {
            return [];
        }
        $programs = $rows->pluck('program_id')->unique();
        $users = $rows->pluck('user_id')->unique();
        $issues = [];
        foreach (DB::table('program_user')->whereIn('program_id', $programs)->whereIn('user_id', $users)->selectRaw('program_id, user_id, COUNT(*) AS copies')->groupBy('program_id', 'user_id')->havingRaw('COUNT(*) > 1')->get() as $group) {
            $issues[$group->program_id.':'.$group->user_id][] = 'Multiple enrolment records exist for this participant and program.';
        }
        $table = $phase === 'pre' ? 'mocks' : 'results';
        foreach (DB::table($table)->whereIn('program_id', $programs)->whereIn('user_id', $users)->selectRaw('program_id, user_id, module_id, COUNT(*) AS copies')->groupBy('program_id', 'user_id', 'module_id')->havingRaw('COUNT(*) > 1')->get() as $group) {
            $issues[$group->program_id.':'.$group->user_id][] = 'Multiple '.($phase === 'pre' ? 'pre-test' : 'post-test').' submissions exist for module #'.$group->module_id.'.';
        }

        return $issues;
    }

    public function issues(Transaction $enrolment, string $phase = 'post'): array
    {
        return $this->batchIssues([$enrolment], $phase)[$enrolment->program_id.':'.$enrolment->user_id] ?? [];
    }

    public function assertUnambiguous(Transaction $enrolment, string $phase = 'post', bool $participant = false): void
    {
        $issues = $this->issues($enrolment, $phase);
        if ($issues) {
            throw ValidationException::withMessages(['legacy_data' => $participant
                ? 'Your training record needs administrator review before this assessment can continue. Your existing submissions have been retained.'
                : implode(' ', $issues).' Review the original records before changing scores or authorizing a resit.']);
        }
    }
}
