<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;

class EmailLogController extends Controller
{
    public function index()
    {
        $logs = EmailLog::query()->latest('id')->paginate(50);

        return view('dashboard.admin.email-logs.index', compact('logs'));
    }
}
