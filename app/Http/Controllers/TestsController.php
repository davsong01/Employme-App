<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Mocks;
use App\Models\Module;
use App\Models\Result;
use App\Models\Program;
use App\Models\Question;
use App\Models\Settings;
use App\Models\Transaction;
use App\Models\ResultThread;
use Illuminate\Http\Request;
use App\Models\TempTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Redirect;

class TestsController extends Controller
{
    public function index(Request $request)
    {
        $programId = $request->p_id;
        $userId = resolveAuthUser()->id;

        $transaction = Transaction::where('program_id', $programId)
            ->where('user_id', $userId)
            ->first();

        if (checkRoleHas(['Student'])) {

            $program = Program::find($programId);

            if (!$program) {
                return back()->with('error', 'Program not found.');
            }

            // ------------------------------------
            //  PAYMENT CHECK (SAFE VERSION)
            // ------------------------------------
            if ($error = programPaymentRestrictionError($program, 'post_class_tests')) {
                return back()->with('error', $error);
            }

            $i = 1;

            // ------------------------------------
            //  REDO OVERRIDE
            // ------------------------------------
            if (resolveAuthUser()->redotest == 1) {
                $modules = Module::with('questions')
                    ->where('program_id', $program->id)
                    ->get();
            }
            // ------------------------------------
            //  ENSURE PRE-TESTS ARE COMPLETED
            // ------------------------------------
            if ($program->hasmock == 1) {
                $required = Module::ClassTests($program->id)->pluck('id');
                $completed = Mocks::where('program_id', $program->id)->where('user_id', $userId)->whereIn('module_id', $required)->distinct()->pluck('module_id');
                if ($required->diff($completed)->isNotEmpty()) {
                    return redirect('mocks?p_id=' . $program->id)
                        ->with('error', 'Sorry, you have to take all Pre Class Tests for this Training before you can access Post Class Tests');
                }
            }

            // ------------------------------------
            //  ACTUAL MODULES LOAD
            // ------------------------------------
            $nativeGrants = app(\App\Services\Assessments\ParticipantAssessmentService::class)->grantsFor((int) $program->id, (int) $userId);
            $modules = Module::with('questions')
                ->where('program_id', $program->id)
                ->where('computation_status', 1)
                ->get()
                ->reject(function ($module) use ($transaction, $nativeGrants) {
                    $resitStatus = $this->getResitTrainingStatus($module->type, $transaction);
                    
                    // if resit not allowed and module inactive → hide
                    return $resitStatus['status'] != 1 && !$nativeGrants->has('post:'.$module->id) && $module->status == 0;
                });
            // ------------------------------------
            //  DECORATE MODULES
            // ------------------------------------

            $active = app(\App\Services\Assessments\ParticipantAssessmentService::class)->activeFor((int) $program->id, (int) $userId);
            foreach ($modules as $module) {
                $moduleCheck = Result::where('module_id', $module->id)
                    ->where('user_id', $userId)
                    ->where('program_id', $program->id)
                    ->first();

                $resitStatus = $this->getResitTrainingStatus($module->type, $transaction);

                $expiry = $resitStatus['expiry'];
        
                // Completed?
                $module->completed = $moduleCheck ? 1 : 0;

                // Redo allowed?
                $module->redo = ($moduleCheck &&
                    $resitStatus['status'] == 1 &&
                    $expiry > now())
                    ? ($moduleCheck->redo_test ?? 0)
                    : 0;

                // Expiry date
                $module->expiry = $expiry;
                $activeAttempt = $active->get('post:'.$module->id);
                $module->in_progress = (bool) $activeAttempt;
                $module->active_attempt_id = $activeAttempt?->id;
                $module->time_left_seconds = $activeAttempt?->deadline_at
                    ? max(0, $activeAttempt->deadline_at->getTimestamp() - now()->getTimestamp())
                    : null;
                if ($nativeGrants->has('post:'.$module->id)) { $module->redo = 1; $module->expiry = $nativeGrants->get('post:'.$module->id)->expires_at; }
            }

            return view('dashboard.student.tests.index', compact('modules', 'i', 'program'));
        }

        return back()->with('error', 'Unauthorized');
    }


    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        abort(409, 'This test form has been replaced. Open the test again to start or resume a recorded attempt.');
    }

    public function createResult($module, $details, $score = 0){
        $type = $module->type;

        if($type == 'Certification Test'){
            return Result::create([
                'program_id' => $module->program->id,
                'user_id' => resolveAuthUser()->id,
                'module_id' => $module->id,
                'certification_test_details' => json_encode($details),
                'duplicate_key' => $module->id . '-' . resolveAuthUser()->id . '-' . $module->program->id
            ]);
        }

        if($type == 'Class Test'){
            return Result::create([
                'program_id' => $module->program->id,
                'user_id' => resolveAuthUser()->id,
                'module_id' => $module->id,
                'class_test_score' => $score,
                'class_test_details' => json_encode($details),
                'duplicate_key' => $module->id . '-' . resolveAuthUser()->id . '-' . $module->program->id
            ]);
        }
    }

    public function getResitTrainingStatus($module_type, $transaction){
        $status = 0;
        $expiry = NULL;
       
        if($module_type == 'Class Test'){
            $status =  $transaction->training_result->class_test_resit_status ?? null;
            if(!empty($status) && $status == 1){
                $expiry = $transaction->training_result->class_test_resit_expiry;
            }
        }

        if($module_type == 'Certification Test'){
            $status =  $transaction->training_result->certification_test_resit_status ?? null;
            if(!empty($status) && $status == 1){
                $expiry = $transaction->training_result->certification_test_resit_expiry;
            }
        }

        return [
            'status' => $status,
            'expiry' => $expiry,
        ];
    }

    public function userresults(Request $request)
    {

        if (checkRoleHas(['Student'])){

            $i = 1;
            $program = Program::find($request->p_id);

            if (!$program->hasresult) {
                return back()->with('error', 'Results for this program have not been enabled, Please check back!');
            }
            $hasmock = $program->hasmock;

            if ($error = programPaymentRestrictionError($program, 'completed_tests')) {
                return back()->with('error', $error);
            }

            //Check if user has taken pre tests and return back if otherwise
            if ($program->hasmock == 1) {
                $expected_pre_class_tests = Module::ClassTests($program->id)->count();
                $completed_pre_class_tests = Mocks::where('program_id', $program->id)->where('user_id', resolveAuthUser()->id)->count();

                if ($completed_pre_class_tests < $expected_pre_class_tests) {
                    return Redirect::to('mocks?p_id=' . $program->id)->with('error', 'Sorry, you have to take all Pre Class Tests for this Training before you can access Post Class Tests');
                }
            }

            $results = Result::with('module')->where('user_id', resolveAuthUser()->id)->whereProgramId($program->id)->orderBy('module_id', 'DESC')->get();

            if (app(\App\Services\Assessments\ParticipantAssessmentService::class)->ready()) {
                $attempts = \App\Models\AssessmentAttempt::where('user_id', resolveAuthUser()->id)->whereNotNull('source_key')->get()->keyBy('source_key');
                foreach ($results as $result) {
                    $key = app(\App\Services\Assessments\LegacyAssessmentCatalog::class)->submissionKey('results:'.$result->id, $result->toArray());
                    $result->setRelation('recordedAttempt', $attempts->get($key));
                }
            }

            $mock_results = Mocks::with('module')->where('user_id', resolveAuthUser()->id)->whereProgramId($program->id)->orderBy('module_id', 'DESC')->get();

            $assessment_summary = Transaction::where('program_id', $program->id)->where('user_id', resolveAuthUser()->id)->first()?->training_result;
            $cert_score = $assessment_summary->certification_test_score ?? $results->sum('certification_test_score');
            return view('dashboard.student.tests.result', compact('results', 'i', 'program', 'mock_results', 'hasmock', 'cert_score', 'assessment_summary'));
        }
    }


    public function show($id, Request $request)
    {
        return app(ParticipantAssessmentController::class)->instructions($request, (int) $id, 'post', app(\App\Services\Assessments\ParticipantAssessmentService::class));
    }

    public function userResultComments(Request $request, $id)
    {
        $comments = Result::where('id', $id)->where('user_id', resolveAuthUser()->id)->firstOrFail();
        abort_unless((int) $request->p_id === (int) $comments->program_id, 404);
        $program = Program::findOrFail($comments->program_id);
        $feedbackGroups = collect();
        $attempts = Schema::hasTable('assessments') && Schema::hasTable('assessment_attempts') && Schema::hasTable('assessment_score_changes')
            ? \App\Models\AssessmentAttempt::with(['assessment', 'scoreChanges'])
                ->where('user_id', $comments->user_id)
                ->whereHas('assessment', fn ($query) => $query->where('program_id', $comments->program_id)
                    ->where('phase', 'post')->whereIn('category', ['certification', 'email', 'role_play']))
                ->get()
            : collect();
        $linkedResultIds = $attempts->where('legacy_result_table', 'results')->pluck('legacy_result_id')->filter()->all();

        foreach ($attempts->groupBy('assessment_id') as $assessmentAttempts) {
            $attempt = $assessmentAttempts->where('status', 'marked')->sortByDesc('attempt_number')->first()
                ?? $assessmentAttempts->sortByDesc('attempt_number')->first();
            if (! $attempt) {
                continue;
            }
            $change = $attempt->scoreChanges->sortByDesc('changed_at')->first();
            $legacyRow = $attempt->legacy_result_table === 'results' && $attempt->legacy_result_id
                ? Result::whereKey($attempt->legacy_result_id)->where('user_id', $comments->user_id)->where('program_id', $comments->program_id)->first()
                : null;
            $graderFeedback = $attempt->feedback ?: ($legacyRow?->grader_comment ?? null);
            $facilitatorFeedback = $change?->context['new_facilitator_feedback']
                ?? $legacyRow?->facilitator_comment;
            if (trim(strip_tags((string) $graderFeedback)) === '' && trim(strip_tags((string) $facilitatorFeedback)) === '') {
                continue;
            }
            $category = $attempt->assessment->category;
            $title = $category === 'certification'
                ? 'Certification test · '.$attempt->assessment->title
                : $attempt->assessment->title;
            $feedbackGroups->push(['title' => $title, 'category' => $category,
                'grader_feedback' => $graderFeedback, 'facilitator_feedback' => $facilitatorFeedback]);
        }

        // Retain comments from pre-migration result rows that do not have a linked attempt yet.
        $legacyRows = Result::where('program_id', $comments->program_id)->where('user_id', $comments->user_id)
            ->whereNotIn('id', $linkedResultIds)->with('module')->get();
        foreach ($legacyRows as $row) {
            $graderFeedback = $row->grader_comment;
            $facilitatorFeedback = $row->facilitator_comment;
            if (trim(strip_tags((string) $graderFeedback)) === '' && trim(strip_tags((string) $facilitatorFeedback)) === '') {
                continue;
            }
            $labels = [];
            if ($row->certification_test_score !== null || $row->module?->type === 'Certification Test') {
                $labels[] = 'Certification test'.($row->module?->title ? ' · '.$row->module->title : '');
            }
            if ($row->email_test_score !== null) {
                $labels[] = 'Email exercise';
            }
            if ($row->role_play_score !== null) {
                $labels[] = 'Role play';
            }
            if ($row->crm_test_score !== null) {
                $labels[] = 'CRM assessment';
            }
            foreach (array_unique($labels ?: ['Assessment feedback']) as $title) {
                $feedbackGroups->push(['title' => $title, 'category' => 'legacy',
                    'grader_feedback' => $graderFeedback, 'facilitator_feedback' => $facilitatorFeedback]);
            }
        }

        // Older score entry stored combined certification feedback in the program summary.
        $summaryValue = Transaction::where('program_id', $comments->program_id)->where('user_id', $comments->user_id)->value('training_result');
        $summary = is_string($summaryValue) ? (json_decode($summaryValue, true) ?? []) : (array) ($summaryValue ?? []);
        $summaryGrader = $summary['certification_grader_comment'] ?? null;
        $summaryFacilitator = $summary['certification_facilitator_comment'] ?? null;
        if (($summaryGrader || $summaryFacilitator) && ! $feedbackGroups->contains(fn ($group) => $group['category'] === 'certification')) {
            $feedbackGroups->push(['title' => 'Certification test · program feedback', 'category' => 'certification',
                'grader_feedback' => $summaryGrader, 'facilitator_feedback' => $summaryFacilitator]);
        }

        return view('dashboard.student.tests.result_comments', compact('comments', 'id', 'program', 'feedbackGroups'));
    }

    public function retakeTest(Request $request, Module $module)
    {
        // GET only opens instructions. Eligibility is checked when Start is explicitly posted.
        return redirect()->route('participants.tests.show', ['test' => $module->id, 'p_id' => $request->p_id, 'repeat' => 1]);
    }

    public function edit($id)
    {
        //
    }


    public function update(Request $request, $id)
    {
        //
    }

    public function destroy($id)
    {
        //
    }
}
