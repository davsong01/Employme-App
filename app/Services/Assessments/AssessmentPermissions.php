<?php

namespace App\Services\Assessments;

class AssessmentPermissions
{
    public const EDIT = [
        'class_test' => 'update-class-score', 'certification' => 'update-certification-score',
        'email' => 'update-email-score', 'role_play' => 'update-roleplay-score', 'crm' => 'update-crm-score',
    ];

    public function allows($actor, int $programId, string $permission): bool
    {
        if (! $actor || ! checkRoleHas(['Admin', 'Facilitator', 'Grader'], $actor)) {
            return false;
        }
        if (checkRoleHas(['Admin'], $actor) && (int) $actor->id === 1) {
            return true;
        }
        $grants = $actor->trainings()->where('program_id', $programId)->first()?->training_permissions ?? [];

        return in_array($permission, $grants, true);
    }
}
