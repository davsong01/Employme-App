<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FacilitatorTraining;
use App\Models\Module;
use App\Models\Program;
use App\Models\Question;
use App\Models\Result;
use App\Models\ResultThread;
use App\Models\ScoreSetting;
use App\Models\Settings;
use App\Models\Transaction;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use intervention\Image\Facades\Image;
use Rap2hpoutre\FastExcel\FastExcel;

class ResultController extends Controller
{
    public function index() {}

    public function posttest(Request $request)
    {
        return app(\App\Http\Controllers\AssessmentGradebookController::class)->index($request, app(\App\Services\Assessments\AssessmentGradebookService::class));
    }

    public function getgrades(Request $request, $id, $internal = false)
    {
        if (!$internal) {
            if ($request->filled('p_id') && !$request->filled('program_id')) { $request->merge(['program_id' => $request->p_id]); }
            return $this->posttest($request);
        }

        // Keep explicit legacy p_id links working. Requests without p_id now open
        // the cross-program results index, even when the route contains an old ID.
        if (! $request->filled('p_id') || $request->filled('program_id')) {
            return $this->posttest($request);
        }

        $request->p_id = $request->p_id ?? $id;
        $users = Transaction::where('program_id', $request->p_id)
            ->with(['user', 'results' => function ($query) use ($request) {
                $query->where('program_id', $request->p_id);
            }]);
        
        if (!empty($request->status)) {
            if ($request->status == 'yes') {
                $users = $users->has('results');
            } else {
                $users = $users->doesntHave('results');
            }
        }

        if (!empty($request->passed_test) && in_array($request->passed_test, ['yes', 'no'])) {
            $passmark = ScoreSetting::where('program_id', $request->p_id)->value('passmark');
            
            $operator = $request->passed_test === 'yes' ? '>=' : '<';
            
            $users = $users->where('training_result->total_score', $operator, $passmark);
        }
        if (!empty($request->email)) {
            $users = $users->whereHas('user', function ($query) use ($request) {
                $query->where('email', $request->email);
            });
        }

        if (!empty($request->name)) {
            $users = $users->whereHas('user', function ($query) use ($request) {
                $query->where('name', 'LIKE', "%{$request->name}%");
            });
        }

        if (!empty($request->phone)) {
            $users = $users->whereHas('user', function ($query) use ($request) {
                $query->where('phone', $request->phone);
            });
        }

        if (!empty($request->staffID)) {
            $users = $users->whereHas('user', function ($query) use ($request) {
                $query->where('staffID', $request->staffID);
            });
        }

        $records = $users->count();

        if ($internal) {
            $isAdmin = true;
        } else {
            $isAdmin = checkRoleHas(['Admin']);
            $isFacilitatorOrGrader = checkRoleHas(['Facilitator', 'Grader']);
        }

        $score_settings = ScoreSetting::select(['class_test', 'passmark', 'certification', 'role_play', 'crm_test', 'email'])
            ->where('program_id', $request->p_id)
            ->first();

        // Execute query
        if (empty($request->columns)) {
            $users = $users->paginate(adminPaginationRecords());
        } else {
            $users = $users->get();
        }

        if ($isAdmin || $isFacilitatorOrGrader) {
            $i = 1;

            $program = Program::whereId($request->p_id)->first();

            if (!empty($request->columns)) {
                if (in_array('all', $request->columns)) {
                    $data = [
                        'staffID',
                        'name',
                        'email',
                        'phone',
                        'gender',
                        'metadata'
                    ];
                } else {
                    $data = $request->columns;
                }
                
                $finalBuild = buildResultExport($users, $data, $score_settings);
                
                return (new FastExcel($finalBuild))->download('Post-test Report for ' . $program->p_name . '.xlsx');
            }

            $page = 'results';

            $title = '<b>Post Test Results for: </b>' . $program->p_name;

            if ($internal) {
                return view('dashboard.company.posttests.index', compact('users', 'i', 'program', 'records', 'score_settings', 'page', 'title'));
            }
            
            return view('dashboard.admin.results.index', compact('users', 'i', 'program', 'records', 'score_settings', 'page', 'title'));
        }
    }


    private function calculateClassTestScore($result, &$user, $programId)
    {
        $modules = Module::where('type', 0)->where('program_id', $programId)->where('computation_status', 1)->get();
        $obtainable = array();

        foreach ($modules as $module) {
            array_push($obtainable, $module->questions->count());
        }

        $user->obtainable = array_sum($obtainable);

        if ($modules->count() > 0) {
            $user->total_class_test_score += $result->class_test_score;
        }
    }

    private function calculateFinalCtScore($user)
    {
        return $user->obtainable > 0
            ? round(($user->total_class_test_score * $user->program_ct_score_settings) / $user->obtainable, 0)
            : 0;
    }

    public function create()
    {
        if (checkRoleHas(['Admin'])) {
            $programs = Program::where('id', '<>', 1)->get();
            $users = User::where('roles', '<>', "Admin")->where('roles', '<>', "Teacher")->where('roles', '<>', "Grader")->where('hasResult', '<>', 1)->orderBy('created_at', 'DESC')->get();
            return view('dashboard.admin.results.create', compact('users', 'programs'));
        } elseif (checkRoleHas(['Facilitator'])) {
            $programs = Program::where('id', '=', resolveAuthUser()->program_id)->get();
            $users = User::where('roles', '=', "Student")->where('hasResult', '<>', 1)->where('program_id', '=', resolveAuthUser()->program_id)->orderBy('created_at', 'DESC')->get();
            //return view('dashboard.admin.results.create', compact('users', 'programs'));
        } else
            return redirect('/dashboard');
    }

    public function store(Request $request) {}

    public function add($id)
    {
        abort_unless(checkRoleHas(['Admin', 'Facilitator', 'Grader']), 403);
        $enrolment = Transaction::findOrFail($id);
        return redirect()->route(request()->is('admin/*') ? 'admin.assessment.records.index' : 'assessment.records.index', [
            'program' => $enrolment->program_id, 'participant' => $enrolment->user_id, 'p_id' => $enrolment->program_id,
        ]);
    }

    // public function add(Request $request, $uid, $modid)
    // {
    //     $result_id = $modid;
    //     $program = Program::select('id', 'p_name')->with('scoresettings')->whereId($request->pid)->first();

    //     $user_results = Result::with(['user', 'module', 'threads'])->where('user_id', $uid)->whereProgramId($modid)->where('certification_test_details', '<>', NULL)->where('redo_test', 0)->get();
    //     $i = 1;
    //     $details['certification_score'] = 0;
    //     $details['email_test_score'] = 0;
    //     $details['role_play_score'] = 0;
    //     $details['crm_test_score'] = 0;
    //     $details['user_name'] = "";
    //     $details['allow_editing'] = 0;

    //     if (!$user_results) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Participant has not taken certification test',
    //             'uid' => $uid,
    //         ]);
    //         // return back()->with('error', 'Participant has not taken certification test');
    //     }
    //     $results = [];

    //     $history = ResultThread::with(['user', 'module'])->where('user_id', $uid)->whereProgramId($program->id)->where('certification_test_details', '<>', NULL)->get();
    //     if ($history) {
    //         $h_details['certification_score'] = 0;
    //         $h_details['email_test_score'] = 0;
    //         $h_details['role_play_score'] = 0;
    //         $h_details['crm_test_score'] = 0;
    //         $h_details['user_name'] = "";
    //         $h_details['allow_editing'] = 0;
    //         foreach ($history as $results) {

    //             if ($results->module->type == 1) {
    //                 $h_details['c_result'] = $results;
    //             }
    //             $h_details['certification_score'] = $results->certification_test_score + $h_details['certification_score'];
    //             $h_details['email_test_score'] = $results->email_test_score +  $h_details['email_test_score'];
    //             $h_details['role_play_score'] = $results->role_play_score +  $h_details['role_play_score'];
    //             $h_details['crm_test_score'] = $results->crm_test_score +  $h_details['crm_test_score'];
    //             $results['module_title'] = $results->module->title;
    //             $h_details['user_name'] = $results->user->name;
    //             $h_details['grader_comment'] = $results->grader_comment;
    //             $h_details['facilitator_comment'] = $results->facilitator_comment;
    //             $h_details['allow_editing'] = 1;

    //             $questions = json_decode($results->certification_test_details, true);

    //             if (!$questions) {
    //                 $results['title'] = 'User is re-writing test';
    //                 $results['answer'] = 'User is re-writing test';
    //             } else {
    //                 foreach ($questions as $key => $value) {
    //                     $results['title'] = Question::whereId($key)->value('title');
    //                     $results['answer'] = $value;
    //                 }
    //             }

    //             unset($results['certification_test_details']);
    //             // unset($results['certification_test_score']);
    //             unset($results['role_play_score']);
    //             unset($results['crm_test_score']);
    //             unset($results['email_test_score']);
    //         }
    //     }

    //     foreach ($user_results as $results) {
    //         if ($results->module->type == 1) {
    //             $details['c_result'] = $results;
    //         }
    //         $details['certification_score'] = $results->certification_test_score + $details['certification_score'];
    //         $details['email_test_score'] = $results->email_test_score +  $details['email_test_score'];
    //         $details['role_play_score'] = $results->role_play_score +  $details['role_play_score'];
    //         $details['crm_test_score'] = $results->crm_test_score +  $details['crm_test_score'];
    //         $results['module_title'] = $results->module->title;
    //         $details['user_name'] = $results->user->name;
    //         $details['grader_comment'] = $results->grader_comment;
    //         $details['facilitator_comment'] = $results->facilitator_comment;
    //         $details['allow_editing'] = 1;

    //         $questions = json_decode($results->certification_test_details, true);

    //         if (!$questions) {
    //             $results['title'] = 'User is re-writing test';
    //             $results['answer'] = 'User is re-writing test';
    //         } else {
    //             foreach ($questions as $key => $value) {
    //                 $results['title'] = Question::whereId($key)->value('title');
    //                 $results['answer'] = $value;
    //             }
    //         }

    //         unset($results['certification_test_details']);
    //         unset($results['certification_test_score']);
    //         unset($results['role_play_score']);
    //         unset($results['crm_test_score']);
    //         unset($results['email_test_score']);
    //     }

    //     return view('dashboard.admin.results.partial_edit', compact('user_results', 'i', 'result_id', 'program', 'details', 'results', 'history'));
    // }

    public function enable($id)
    {

        if (checkRoleHas(['Admin'])) {

            $program = Program::findorfail($id);

            $program->hasresult = 1;

            $program->save();

            return back()->with('message', 'Participants of this program can now print their statement of result');
        }
        return back();
    }

    public function disable($id)
    {
        if (checkRoleHas(['Admin'])) {

            $program = Program::findorfail($id);

            $program->hasresult = 0;

            $program->save();

            return back()->with('message', 'Participants of this program can no longer print their statement of result');
        }
        return back();
    }

    // public function show($id, Request $request)
    // {
    //     if (checkRoleHas(['Student']) || resolveAuthUser()->id == $id) {
    //         $transaction = Transaction::select('id', 'training_result', 'balance', 'user_id', 'program_id', 'currency_symbol')->where('program_id',  $request->p_id)->where('user_id', resolveAuthUser()->id)->first();
    //         $program = Program::select('id', 'allow_payment_restrictions_for_results', 'p_name', 'hasresult', 'only_certified_should_see_certificate')->with('scoresettings')->find($transaction->program_id);
            
    //         $details = certificationStatusNew($transaction->training_result, $program, resolveAuthUser());
            
    //         if ($program->allow_payment_restrictions_for_results == 'yes') {
    //             if ($transaction->balance > 0) {
    //                 return back()->with('error', 'Please Pay your balance of ' . $transaction->currency_symbol . number_format($transaction->balance) . ' in order to get access to view results');
    //             }
    //         }

    //         if($details)
    //         if ($program->hasresult == 0) {
    //             return back()->with('error', 'Results for this program have not been enabled, Please check back!');
    //         }

    //         return view('dashboard.admin.results.show', compact('details', 'program'));
    //     }

    //     return redirect('/');
    // }
    public function show($id, Request $request)
{
    if (checkRoleHas(['Student']) || resolveAuthUser()->id == $id) {
        $transaction = Transaction::select('id', 'training_result', 'balance', 'user_id', 'program_id', 'currency_symbol')
            ->where('program_id', $request->p_id)
            ->where('user_id', resolveAuthUser()->id)
            ->first();

        // Safety 1: Check if transaction exists
        if (!$transaction) {
            return back()->with('error', 'Transaction record not found.');
        }

        $program = Program::select('id', 'allow_payment_restrictions_for_results', 'p_name', 'hasresult', 'only_certified_should_see_certificate')
            ->with('scoresettings')
            ->find($transaction->program_id);

        // Safety 2: Check if program exists
        if (!$program) {
            return back()->with('error', 'Program details not found.');
        }
        
        $details = certificationStatusNew($transaction->training_result, $program, resolveAuthUser());

        // Payment restriction check
        if ($error = programPaymentRestrictionError($program, 'results')) {
            return back()->with('error', $error);
        }

        if(empty($details)) {
            return back()->with('error', 'Your certification status could not be determined. Please ensure you have taken the certification tests or contact support.');
        }

        // Result availability check
        if ($program->hasresult == 0) {
            return back()->with('error', 'Results for this program have not been enabled, Please check back!');
        }

        return view('dashboard.admin.results.show', compact('details', 'program'));
    }

    return redirect('/');
}

    public function update($id, Request $request)
    {
        return response()->json([
            'success' => false,
            'message' => 'This combined marking form has been retired. Reload the results page and use View / Mark to save an individual assessment with history.',
        ], 409);
    }

    public function destroy(Request $request, $id)
    {
        abort(409, 'Open the individual assessment to authorize a resit with an expiry and reason. Previous submissions are retained.');
    }

    public function destroyClassTests(Request $request, $id)
    {
        abort(409, 'Authorize resits for the required individual modules from Assessment Details / History. Scores are no longer cleared.');
    }

    public function destroyCrmTests(Request $request, $id) { abort(409, 'Use the individual assessment resit controls.'); }
    public function destroyRoleplayTests(Request $request, $id) { abort(409, 'Use the individual assessment resit controls.'); }

    public function getResitStatus($transaction)
    {
        if (isset($transaction->training_result->certification_test_resit_expiry))
            dd($transaction);
    }

    public function createResultThread($results)
    {
        $thread = ResultThread::create([
            'result_id' => $results->id,
            'submitted_on' => $results->created_at,
            "program_id" => $results->program_id,
            "module_id" => $results->module_id,
            "user_id" => $results->user_id,
            "marked_by" => $results->marked_by,
            "grader" => $results->grader,
            "class_test_score" => $results->class_test_score,
            "class_test_details" => $results->class_test_details,
            "certification_test_score" => $results->certification_test_score,
            "certification_test_details" => $results->certification_test_details,
            "role_play_score" => $results->role_play_score,
            "crm_test_score" => $results->crm_test_score,
            "email_test_score" => $results->email_test_score,
            "facilitator_comment" => $results->facilitator_comment,
            "grader_comment" => $results->grader_comment,
        ]);

        return $thread;
    }

    public function createClassTestsResultThread($results)
    {
        $metaData = [];

        if (!$results->isEmpty()) {
            $firstResult = $results->first();

            $metaData = [
                'program_id' => $firstResult->program_id,
                'user_id' => $firstResult->user_id,
                'result_id' => $firstResult->id,
                'module_id' => $firstResult->module_id,
                'submitted_on' => $firstResult->created_at,
                'class_test_details' => json_encode($results->map(function ($result) {
                    return [
                        'module_id' => $result->module_id,
                        'submitted_on' => $result->created_at,
                        'marked_by' => $result->marked_by,
                        'class_test_score' => $result->class_test_score,
                        'class_test_details' => $result->class_test_details,
                    ];
                })->toArray()),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $thread = ResultThread::create($metaData);
            Result::whereIn('id', $results->pluck('id'))->delete();

            return $thread;
        }

        return false;
    }

    public function verify(Request $request)
    {

        //Check if Parter has filled WAACSP details
        if (Settings::select('OFFICIAL_EMAIL')->first()->value('OFFICIAL_EMAIL') == NULL || Settings::select('token')->first()->value('token') == NULL) {
            return back()->with('fill', 'You must fill your official email and WAASP token. <a target="_blank" href="/settings/1/edit"><strong> CLICK HERE TO FILL</strong></a>');
        }
        $client = new Client();
        $res = $client->request('POST', 'http://127.0.0.1:8000/api/verify', [
            'form_params' => [
                'participants' => $request->participants,
                'passmark' => $request->passmark,
                'training' => $request->training,
                'token' => $request->token,
                'email' => $request->email,
            ]
        ]);

        $res = json_decode($res->getBody()->getContents());

        return back()->with($res->status, $res->message);
    }

    //return certification status
    private function certification($total, $passmark)
    {
        if ($total >= $passmark) {
            return 'CERTIFIED';
        }
        return 'NOT CERTIFIED';
    }

    public function clearDuplicates($program_id)
    {
        abort(409, 'Legacy result deletion is retired. Duplicate records require review while preserving their submission and marking history.');
    }
}
