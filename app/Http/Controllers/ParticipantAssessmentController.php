<?php

namespace App\Http\Controllers;

use App\Services\Assessments\AssessmentNotificationService;
use App\Services\Assessments\ParticipantAssessmentService;
use Illuminate\Http\Request;

class ParticipantAssessmentController extends Controller
{
    public function instructions(Request $request, int $module, string $phase, ParticipantAssessmentService $service)
    {
        $data = $service->preview((int) $request->p_id, $module, resolveAuthUser(), $phase, $request->boolean('repeat'));
        if ($data['active']) {
            return redirect()->route('participant.attempt.show', ['attempt' => $data['active']->id]);
        }

        return view('dashboard.assessments.instructions', $data);
    }

    public function start(Request $request, int $module, string $phase, ParticipantAssessmentService $service)
    {
        $attempt = $service->start((int) $request->p_id, $module, resolveAuthUser(), $phase, $request->boolean('repeat'));
        // Outbox rows are already committed. Failure to deliver cannot undo the assessment.
        $this->deliverAfterResponse($attempt->id);

        return redirect()->route('participant.attempt.show', ['attempt' => $attempt->id]);
    }

    public function show(int $attempt, ParticipantAssessmentService $service)
    {
        $attempt = $service->owned($attempt, resolveAuthUser());
        if (! $attempt->submitted_at && $attempt->deadline_at && now()->gte($attempt->deadline_at)) {
            $service->expire($attempt->id);
            $attempt->refresh();
        }
        if ($attempt->submitted_at) {
            $this->deliverAfterResponse($attempt->id);
        }
        abort_if($attempt->status === 'voided', 403, 'This resit was revoked. Its saved answers remain in history.');
        $program = $attempt->assessment->program;
        $questions = collect($attempt->assessment_snapshot['questions'])->map(fn ($question) => collect($question)->except('correct')->all());
        $remainingSeconds = $attempt->deadline_at ? max(0, now()->diffInSeconds($attempt->deadline_at, false)) : null;

        return view($attempt->submitted_at ? 'dashboard.assessments.receipt' : 'dashboard.assessments.write', compact('attempt', 'program', 'questions', 'remainingSeconds'));
    }

    public function save(Request $request, int $attempt, ParticipantAssessmentService $service)
    {
        return $this->persist($request, $attempt, $service, false);
    }

    public function submit(Request $request, int $attempt, ParticipantAssessmentService $service)
    {
        return $this->persist($request, $attempt, $service, true);
    }

    public function expire(int $attempt, ParticipantAssessmentService $service)
    {
        $owned = $service->owned($attempt, resolveAuthUser());
        abort_unless($owned->deadline_at && now()->gte($owned->deadline_at), 409, 'The assessment deadline has not been reached yet.');

        $service->expire($owned->id);
        $owned->refresh();
        if ($owned->submitted_at) {
            $this->deliverAfterResponse($owned->id);
        }

        return response()->json([
            'submitted' => (bool) $owned->submitted_at,
            'receipt_url' => route('participant.attempt.show', ['attempt' => $owned->id]),
        ]);
    }

    private function deliverAfterResponse(int $attemptId): void
    {
        app()->terminating(function () use ($attemptId) {
            try {
                app(AssessmentNotificationService::class)->deliver(2, $attemptId);
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Assessment notification deferred to scheduled retry', ['attempt_id' => $attemptId]);
            }
        });
    }

    private function persist(Request $request, int $id, ParticipantAssessmentService $service, bool $submit)
    {
        $data = $request->validate(['answers' => 'sometimes|array|max:1000', 'revision' => 'required|integer|min:0']);
        $owned = $service->owned($id, resolveAuthUser());
        $attempt = $service->saveAnswers($owned, $data['answers'] ?? [], (int) $data['revision'], $submit);
        if ($attempt->submitted_at) {
            $this->deliverAfterResponse($attempt->id);
        }
        $url = route('participant.attempt.show', ['attempt' => $attempt->id]);
        if ($submit && ! $request->expectsJson()) {
            return redirect($url);
        }

        return response()->json([
            'submitted' => (bool) $attempt->submitted_at, 'revision' => $attempt->answer_revision,
            'saved_at' => $attempt->last_saved_at?->toIso8601String(), 'receipt_url' => $url,
        ]);
    }
}
