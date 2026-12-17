<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentOutcome;
use App\Models\AssessmentResitGrant;
use App\Models\Program;
use App\Models\Transaction;
use App\Services\Assessments\AssessmentMarkingService;
use App\Services\Assessments\AssessmentOutcomeService;
use App\Services\Assessments\AssessmentResitService;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssessmentRecordController extends Controller
{
    public function marking(Request $request, int $program, int $participant, LegacyAssessmentCatalog $catalog)
    {
        abort_unless(checkRoleHas(['Admin', 'Facilitator', 'Grader']), 403);
        [$program, $enrolment, $categories] = $this->context($program, $participant);
        $issues = app(\App\Services\Assessments\AssessmentDataGuard::class)->issues($enrolment);
        $resitFocus = $request->query('focus') === 'resits';
        $entries = $issues || $resitFocus ? [] : app(\App\Services\Assessments\AssessmentModalMarking::class)->entries($enrolment, resolveAuthUser(), $categories);
        $resitDefinitions = $issues || ! $resitFocus ? collect() : app(LegacyAssessmentCatalog::class)->definitions($program)->filter(fn ($definition) => $definition['phase'] === 'post' && $definition['delivery'] === 'online' && in_array($definition['category'], $categories, true) && app(AssessmentResitService::class)->canManage(resolveAuthUser(), $definition));
        if ($resitFocus && in_array($request->query('category'), ['class_test', 'certification'], true)) {
            $resitDefinitions = $resitDefinitions->where('category', $request->query('category'));
        }
        if ($resitFocus && $resitDefinitions->isNotEmpty()) {
            $resitDefinitions = $resitDefinitions->map(function ($definition) use ($catalog, $enrolment) {
                $records = $catalog->records($enrolment, $definition);
                $completedRecords = $records->filter(function ($record) {
                    $status = strtolower((string) ($record['status'] ?? ''));

                    return ! in_array($status, ['in progress', 'voided'], true)
                        && ! str_contains($status, 'completion unverified');
                });
                $latestCompleted = $completedRecords->last();
                $definition['participant_completed'] = $completedRecords->isNotEmpty();
                $definition['participant_in_progress'] = $records->contains(function ($record) {
                    return str_contains(strtolower((string) ($record['status'] ?? '')), 'in progress');
                });
                // Only display a completion date when an actual submission timestamp
                // was stored. A record-created timestamp is not a completion date.
                $definition['participant_completed_at'] = $latestCompleted['submitted_at'] ?? null;
                $grant = ! empty($definition['assessment_id'])
                    ? app(AssessmentResitService::class)->available((int) $definition['assessment_id'], (int) $enrolment->user_id)
                    : null;
                $definition['resit_active'] = (bool) $grant;
                $definition['resit_expires_at'] = $grant?->expires_at;
                $definition['resit_grant_id'] = $grant?->id;

                return $definition;
            });
        }
        abort_unless($issues || count($entries) || $resitDefinitions->isNotEmpty(), 403);
        $routePrefix = $request->is('admin/*') ? 'admin.' : '';
        return view($resitFocus ? 'dashboard.assessments.resit-modal' : 'dashboard.assessments.marking-modal', compact('program', 'enrolment', 'entries', 'issues', 'routePrefix', 'resitDefinitions'));
    }

    public function saveMarking(Request $request, int $program, int $participant)
    {
        abort_unless(checkRoleHas(['Admin', 'Facilitator', 'Grader']), 403);
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $count = app(\App\Services\Assessments\AssessmentModalMarking::class)->save($enrolment, resolveAuthUser(), $categories, $request->only('entries'));
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'saved' => $count, 'message' => 'Scores updated. Every change has been recorded in history.']);
        }

        return redirect()->route(($request->is('admin/*') ? 'admin.' : '').'assessment.gradebook', ['program_id' => $program])->with('success', 'Scores updated and history recorded.');
    }
    private const PERMISSIONS = [
        'class_test' => 'view-class-score', 'certification' => 'view-certification-score',
        'email' => 'view-email-score', 'role_play' => 'view-roleplay-score', 'crm' => 'view-crm-score',
    ];

    public function index(Request $request, int $program, int $participant, LegacyAssessmentCatalog $catalog)
    {
        [$program, $enrolment, $categories, $layout] = $this->context($program, $participant);
        $participantView = $layout === 'dashboard.student.trainingsindex';
        $definitions = $catalog->definitions($program)->filter(fn ($item) => in_array($item['category'], $categories, true)
            && (! $participantView || $item['phase'] === 'post'));
        $routePrefix = $request->is('admin/*') ? 'admin.' : '';
        $overview = app(\App\Services\Assessments\AssessmentHistoryOverview::class)->build($enrolment, $definitions, $catalog);

        return view('dashboard.assessments.index', compact('program', 'enrolment', 'definitions', 'layout', 'routePrefix', 'overview'));
    }

    public function show(Request $request, int $program, int $participant, string $assessmentKey, LegacyAssessmentCatalog $catalog)
    {
        [$program, $enrolment, $categories, $layout] = $this->context($program, $participant);
        $definition = $catalog->definitions($program)->get($assessmentKey);
        abort_unless($definition && in_array($definition['category'], $categories, true), 404);
        abort_if($layout === 'dashboard.student.trainingsindex' && $definition['phase'] === 'pre', 404);
        $records = $catalog->records($enrolment, $definition);
        $review = app(\App\Services\Assessments\AssessmentAnswerReview::class);
        $questionDetails = $review->questions($definition['module_id'], $program->id);
        $questions = $questionDetails->pluck('title', 'id');
        if ($definition['category'] === 'class_test') {
            $records = $records->map(fn ($record) => array_merge($record, ['answer_review' => $review->forRecord($record, $questionDetails)]));
        }
        $marking = app(AssessmentMarkingService::class);
        $forms = [];
        $gradingAvailable = $marking->ready() && $marking->canGrade(resolveAuthUser(), $definition);
        if ($gradingAvailable) {
            $references = $definition['delivery'] === 'offline' ? ['offline'] : $records->map(fn ($record) => $record['mark_reference'] ?? $record['reference'])->filter(fn ($reference) => preg_match('/^(results|mocks|attempt):[0-9]+$/', $reference))->unique()->all();
            foreach ($references as $reference) {
                try {
                    $forms[] = $marking->prepare($enrolment, $definition, $reference);
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                    if ($exception->getStatusCode() !== 409) {
                        throw $exception;
                    }
                }
            }
        }
        $resits = app(AssessmentResitService::class);
        $canManageResits = $resits->canManage(resolveAuthUser(), $definition);
        $selectionAvailable = app(AssessmentOutcomeService::class)->ready() && $marking->canSelectOutcome(resolveAuthUser(), $definition);
        $assessmentId = $definition['assessment_id'] ?? null;
        $grants = $resits->ready() && $assessmentId ? AssessmentResitGrant::where('assessment_id', $assessmentId)->where('user_id', $participant)->latest('id')->get() : collect();
        $grantsById = $grants->keyBy('id');
        $records = $records->map(function ($record) use ($grantsById) {
            $record['resit_grant'] = ! empty($record['resit_grant_id']) ? $grantsById->get($record['resit_grant_id']) : null;

            return $record;
        });
        $outcome = app(AssessmentOutcomeService::class)->ready() && $assessmentId ? AssessmentOutcome::with('changes')->where('assessment_id', $assessmentId)->where('user_id', $participant)->first() : null;
        $candidates = $assessmentId ? Assessment::findOrFail($assessmentId)->attempts()->where('user_id', $participant)->where('status', 'marked')->whereNotNull('score')->orderByDesc('attempt_number')->get() : collect();
        $legacyDataIssues = app(\App\Services\Assessments\AssessmentDataGuard::class)->issues($enrolment, $definition['phase']);
        if ($legacyDataIssues) {
            $forms = [];
            $gradingAvailable = false;
            $canManageResits = false;
            $selectionAvailable = false;
        }
        $routePrefix = $request->is('admin/*') ? 'admin.' : '';

        return view('dashboard.assessments.show', compact('program', 'enrolment', 'definition', 'records', 'questions', 'layout', 'routePrefix', 'forms', 'gradingAvailable', 'canManageResits', 'selectionAvailable', 'grants', 'outcome', 'candidates', 'legacyDataIssues'));
    }

    public function grade(Request $request, int $program, int $participant, string $assessmentKey, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $definition = $catalog->definitions($programModel)->get($assessmentKey);
        abort_unless($definition && in_array($definition['category'], $categories, true), 404);
        $data = $request->validate([
            'source_reference' => 'required|string|max:100', 'score' => 'required|integer',
            'feedback' => 'nullable|string|max:20000', 'reason' => 'required|string|max:2000',
            'token' => 'required|string|size:64',
        ]);
        app(AssessmentMarkingService::class)->save($enrolment, $definition, $data['source_reference'], $data, resolveAuthUser());
        $prefix = $request->is('admin/*') ? 'admin.' : '';

        return redirect()->route($prefix.'assessment.records.show', [
            'program' => $program, 'participant' => $participant, 'assessmentKey' => $assessmentKey, 'p_id' => $program,
        ])->with('success', 'Score saved. The change has been recorded in history.');
    }

    public function authorizeResit(Request $request, int $program, int $participant, string $assessmentKey, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $definition = $catalog->definitions($programModel)->get($assessmentKey);
        abort_unless($definition && in_array($definition['category'], $categories, true), 404);
        $grant = app(AssessmentResitService::class)->authorize($enrolment, $definition, $request->only('reason', 'expires_at'), resolveAuthUser());
        $this->sendResitAuthorizationEmail($enrolment, $definition, $grant);

        return $this->detailsRedirect($request, $program, $participant, $assessmentKey, 'Resit authorized. Previous submissions and scores have been retained.');
    }

    public function authorizeResits(Request $request, int $program, int $participant, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $data = $request->validate([
            'assessment_keys' => 'required|array|min:1|max:50', 'assessment_keys.*' => 'required|string|max:100',
            'reason' => 'nullable|string|max:2000', 'expires_at' => 'required|date|after:now',
        ]);
        $allDefinitions = $catalog->definitions($programModel);
        $definitions = collect($data['assessment_keys'])->unique()->map(fn ($key) => $allDefinitions->get($key));
        abort_if($definitions->contains(null), 422, 'One or more selected tests are unavailable. Refresh and try again.');
        abort_unless($definitions->every(fn ($definition) => $definition['phase'] === 'post'
            && $definition['delivery'] === 'online'
            && in_array($definition['category'], $categories, true)
            && app(AssessmentResitService::class)->canManage(resolveAuthUser(), $definition)), 403);

        $result = app(AssessmentResitService::class)->authorizeMany($enrolment, $definitions->all(), $request->only('reason', 'expires_at'), resolveAuthUser());
        foreach ($result['created'] as $grant) {
            $definition = $definitions->first(fn ($candidate) => (int) ($candidate['assessment_id'] ?? 0) === (int) $grant->assessment_id)
                ?? $definitions->first(fn ($candidate) => ($candidate['program_id'].':'.$candidate['key']) === $grant->assessment->legacy_key);
            if ($definition) {
                $this->sendResitAuthorizationEmail($enrolment, $definition, $grant);
            }
        }

        $message = count($result['created']).' resit authorization(s) created.';
        if ($result['already_active']) {
            $message .= ' '.$result['already_active'].' selected test(s) already had an active authorization.';
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'created' => count($result['created']),
                'already_active' => $result['already_active'], 'no_previous_attempt' => $result['no_previous_attempt']]);
        }

        return redirect()->route(($request->is('admin/*') ? 'admin.' : '').'assessment.records.show', [
            'program' => $program, 'participant' => $participant, 'assessmentKey' => $definitions->first()['key'], 'p_id' => $program,
        ])->with('success', $message);
    }

    public function revokeResit(Request $request, int $program, int $participant, string $assessmentKey, int $grant, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $definition = $catalog->definitions($programModel)->get($assessmentKey);
        abort_unless($definition && in_array($definition['category'], $categories, true), 404);
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);
        app(AssessmentResitService::class)->revoke($enrolment, $definition, $grant, $data['reason'] ?? '', resolveAuthUser());
        $this->sendResitCancellationEmail($enrolment, $definition, AssessmentResitGrant::with('assessment')->findOrFail($grant), $data['reason'] ?? '');

        return $this->detailsRedirect($request, $program, $participant, $assessmentKey, 'Resit revoked. Its records have been retained.');
    }

    public function revokeResits(Request $request, int $program, int $participant, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $data = $request->validate([
            'grant_ids' => 'required|array|min:1|max:50',
            'grant_ids.*' => 'required|integer|distinct',
            'reason' => 'nullable|string|max:2000',
        ]);
        $grantIds = array_map('intval', $data['grant_ids']);
        $grants = AssessmentResitGrant::with('assessment')
            ->whereIn('id', $grantIds)
            ->where('user_id', $participant)
            ->whereHas('assessment', fn ($query) => $query->where('program_id', $program))
            ->get()
            ->keyBy('id');
        abort_unless($grants->count() === count($grantIds), 404, 'One or more resit authorizations could not be found.');

        $definitions = $catalog->definitions($programModel);
        $selected = $grants->map(function ($grant) use ($definitions, $categories) {
            $key = substr((string) $grant->assessment->legacy_key, strpos((string) $grant->assessment->legacy_key, ':') + 1);
            $definition = $definitions->get($key);
            abort_unless($definition && in_array($definition['category'], $categories, true)
                && app(AssessmentResitService::class)->canManage(resolveAuthUser(), $definition), 403);

            return [$grant->id, $definition];
        });

        DB::transaction(function () use ($selected, $enrolment, $data) {
            foreach ($selected as [$grantId, $definition]) {
                app(AssessmentResitService::class)->revoke(
                    $enrolment,
                    $definition,
                    $grantId,
                    $data['reason'] ?? '',
                    resolveAuthUser()
                );
            }
        });
        foreach ($selected as [$grantId, $definition]) {
            $this->sendResitCancellationEmail($enrolment, $definition, $grants->get($grantId), $data['reason'] ?? '');
        }

        $message = count($grantIds).' resit authorization(s) revoked. Their attempts and history have been retained.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'revoked' => count($grantIds)]);
        }

        return redirect()->route(($request->is('admin/*') ? 'admin.' : '').'assessment.records.show', [
            'program' => $program, 'participant' => $participant, 'assessmentKey' => $selected->first()[1]['key'], 'p_id' => $program,
        ])->with('success', $message);
    }

    public function selectScore(Request $request, int $program, int $participant, string $assessmentKey, LegacyAssessmentCatalog $catalog)
    {
        [$programModel, $enrolment, $categories] = $this->context($program, $participant);
        $definition = $catalog->definitions($programModel)->get($assessmentKey);
        abort_unless($definition && in_array($definition['category'], $categories, true), 404);
        app(AssessmentOutcomeService::class)->configure($enrolment, $definition, $request->only('policy', 'attempt_id', 'revision', 'reason'), resolveAuthUser());

        return $this->detailsRedirect($request, $program, $participant, $assessmentKey, 'Score selection saved with its reason and history.');
    }

    private function detailsRedirect(Request $request, int $program, int $participant, string $key, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }
        return redirect()->route(($request->is('admin/*') ? 'admin.' : '').'assessment.records.show', [
            'program' => $program, 'participant' => $participant, 'assessmentKey' => $key, 'p_id' => $program,
        ])->with('success', $message);
    }

    private function sendResitCancellationEmail($enrolment, array $definition, ?AssessmentResitGrant $grant, string $reason): void
    {
        if (! $grant || ! filter_var($enrolment->user?->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if (! app(\App\Services\Assessments\AssessmentNotificationService::class)->enabled((int) $enrolment->program_id, 'resit_revoked')) {
            return;
        }

        try {
            app(\App\Services\Emails\EmailService::class)->sendEmail([
                'type' => 'assessment_lifecycle',
                'recipient' => $enrolment->user->email,
                'payload' => [
                    'name' => $enrolment->user->name ?? 'Participant',
                    'title' => $definition['title'],
                    'program' => $enrolment->program?->p_name ?? 'your program',
                    'phase' => $definition['phase'],
                    'reference' => $grant->id,
                    'event' => 'resit_revoked',
                    'timestamp' => now()->toIso8601String(),
                    'reason' => $reason ?: null,
                ],
            ]);
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Resit cancellation email failed.', ['grant_id' => $grant->id, 'exception_type' => get_class($exception)]);
        }
    }

    private function sendResitAuthorizationEmail($enrolment, array $definition, AssessmentResitGrant $grant): void
    {
        if (! filter_var($enrolment->user?->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if (! app(\App\Services\Assessments\AssessmentNotificationService::class)->enabled((int) $enrolment->program_id, 'resit_authorized')) {
            return;
        }

        try {
            app(\App\Services\Emails\EmailService::class)->sendEmail([
                'type' => 'assessment_lifecycle',
                'recipient' => $enrolment->user->email,
                'payload' => [
                    'name' => $enrolment->user->name ?? 'Participant',
                    'title' => $definition['title'],
                    'program' => $enrolment->program?->p_name ?? 'your program',
                    'phase' => $definition['phase'],
                    'reference' => $grant->id,
                    'event' => 'resit_authorized',
                    'timestamp' => now()->toIso8601String(),
                    'deadline' => $grant->expires_at?->toIso8601String(),
                ],
            ]);
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Resit authorization email failed.', ['grant_id' => $grant->id, 'exception_type' => get_class($exception)]);
        }
    }

    private function context(int $programId, int $participantId): array
    {
        $actor = resolveAuthUser();
        abort_unless($actor, 403);
        $program = Program::findOrFail($programId);
        $staff = checkRoleHas(['Admin', 'Facilitator', 'Grader']);
        if ($staff) {
            if (! checkRoleHas(['Admin'])) {
                abort_unless($actor->trainings()->where('program_id', $programId)->exists(), 403);
            }
            $grants = $actor->trainings()->where('program_id', $programId)->first()?->training_permissions ?? [];
            $permissions = array_fill_keys(array_values(self::PERMISSIONS), false);
            foreach ($permissions as $permission => $_) {
                $permissions[$permission] = (checkRoleHas(['Admin']) && (int) $actor->id === 1) || in_array($permission, $grants, true);
            }
            $categories = array_keys(array_filter(self::PERMISSIONS, fn ($permission) => ! empty($permissions[$permission])));
            abort_unless($categories, 403);
            $layout = 'dashboard.admin.index';
        } else {
            abort_unless(checkRoleHas(['Student']) && (int) $actor->id === $participantId, 403);
            abort_unless($program->hasresult && ! $program->program_lock, 403);
            if ($error = programPaymentRestrictionError($program, 'completed_tests')) {
                abort(403, $error);
            }
            $categories = array_keys(self::PERMISSIONS);
            $layout = 'dashboard.student.trainingsindex';
        }
        $enrolment = Transaction::with('user')->where('program_id', $programId)->where('user_id', $participantId)->firstOrFail();

        return [$program, $enrolment, $categories, $layout];
    }
}
