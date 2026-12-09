<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Admin;
use App\Models\Program;
use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\FacilitatorTraining;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Intervention\Image\Facades\Image;

class ProfileController extends Controller
{
    public function showFacilitator(Request $request)
    {
        $instructor = DB::table('program_user')->where('program_id', $request->p_id)->where('user_id', resolveAuthUser()->id)->first();
        $facilitator = !empty($instructor) ? User::find($instructor->facilitator_id) : null;

        if (!$instructor || !$facilitator) {
            return back()->with('error', 'No Instructor found!');
        }
        $program = Program::find($request->p_id);
        return view('dashboard.student.profiles.facilitators', compact('facilitator', 'program'));
    }

    // public function showFacilitator($id)
    // {
    //     $facilitators = User::whereRoleId('Facilitator')->whereOffSeasonAvailability(1)->get();
    //     $program = Program::find($id);
    //     return view('dashboard.student.profiles.facilitators', compact('facilitators', 'program'));
    // }

    public function edit($id)
    {
        
        if (checkRoleHas(['Admin']) && $id == resolveAuthUser()->id) {
            $user = Admin::with('trainings')->whereId($id)->first();

            return view('dashboard.admin.profiles.edit', compact('user'));
        } else if(checkRoleHas(['Facilitator','Grader'])) {
            $user = Admin::with('trainings')->whereId($id)->first();

            $other_details = DB::table('program_user')->where('facilitator_id', $user->id);
            $user->students_count = $other_details->count();
            $user->earnings = $other_details->sum('facilitator_earning');

            $programs = FacilitatorTraining::count();

            //get number of users and materials for this faciliator/grader
            $user = resolveAuthUser();
            $details = DB::table('facilitator_trainings')->where('user_id', $user->id);
            $user->programCount = $details->distinct()->count();
            $transactions = DB::table('program_user')->where('facilitator_id', $user->id);
            $user->students_count = $transactions->count();
            $user->earnings = $transactions->sum('facilitator_earning');

            return view('dashboard.admin.profiles.edit_facilitator', compact('programs', 'user'));
        } elseif (checkRoleHas(['Student']) && $id == resolveAuthUser()->id) {
            $user = User::with('trainings')->whereId($id)->first();

            return view('dashboard.student.profiles.edit', compact('user'));
        }
        return back();
    }

    public function update(Request $request, $id)
    {
        $user = resolveAuthUser();
        
        $user->name = $request->name;
        $user->phone = $request->phone;
        $user->gender = $request->gender;
        
        if(empty($user->email)){
            $user->email = $request->email;
        }

        if (checkRoleHas(['Facilitator', 'Grader','Admin'])) {
            $user->off_season_availability = $request->off_season;
            $user->profile = $request->profile;
            $user->phone = $request->phone;

        }else{
            $user->job_title = $request->job_title;
            $user->staffID = $request->staffID;
            $user->phone = $request->phone;
        }

        if (!empty($request->password)) {
            $user->password = bcrypt($request['password']);
        }else{
            $user->password = $user->password;
        }

        if (!empty($request->image)) {
            $imgName = app(\App\Services\UploadService::class)->uploadImage($request->image, 'avatars', 100, 100);
            $user->profile_picture = $imgName;
        }
        
        $user->save();

        return back()->with('message', 'Profile update successful');
    }

    private function validateRequest()
    {
        return tap(request()->validate([
            'name' => 'required',
            'phone' => 'required | numeric | min:9',
            'gender' => 'required',
        ]), function () {
            if (request()->hasFile('profile_picture')) {
                request()->validate([
                    'profile_picture' => 'mimes:jpeg,png,jpg|max:1000',
                ]);
            }
        });
    }

    public function saveFacilitator(Request $request)
    {
        // Check if user already has facilitator
        if (resolveAuthUser()->facilitator_id) {
            return redirect(route('trainings.show', $request['program_id']))->with('error', 'You have already selected a facilitator');
        }
        // Update user with selected facilitator and update facilitator points
        $facilitator = User::find($request['facilitator_id']);
        $program = Program::find($request['program_id']);

        resolveAuthUser()->update(['facilitator_id' => $request['facilitator_id']]);

        $this->creditFacilitator($facilitator, $program);

        // Add Training to facilitator list
        $counter = FacilitatorTraining::whereProgramId($request['program_id'])->whereUserId($request['facilitator_id'])->count();

        if ($counter < 1) {
            FacilitatorTraining::UpdateorCreate([
                'user_id' => $request['facilitator_id'],
                'program_id' => $request['program_id']
            ]);
        }

        // Notify facilitator
        $details = [];
        $data = [
            'type' => 'notify_facilitator',
            'name' => $facilitator->name,
            'email' => $facilitator->email,
            'student_name' => resolveAuthUser()->name,
            'student_email' => resolveAuthUser()->email,
            'student_phone' => resolveAuthUser()->phone,
            'program_name' => $program->p_name,
            'date' => now(),
        ];

        app(\App\Services\Emails\EmailService::class)->sendEmail($data);

        return redirect(route('trainings.show', $program->id))->with('message', 'Facilitator selected succesfully');
    }
}
