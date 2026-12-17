<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\Emails\EmailService;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = resolveAuthUser();
            abort_unless($user && ($user->id == 1 || in_array('admin.email-logs.index', $user->permissions())), 403);

            return $next($request);
        });
    }

    public function edit(EmailLog $emailLog)
    {
        return view('dashboard.admin.email-logs.edit', compact('emailLog'));
    }

    public function update(Request $request, EmailLog $emailLog)
    {
        $emailLog->update($request->validate([
            'subject' => 'required|string|max:255',
            'content' => 'required|string|max:1000000',
        ]));

        return redirect()->route('admin.email-logs.index')->with('message', 'Email content updated.');
    }

    public function resend(EmailLog $emailLog, EmailService $emails)
    {
        if (! filled($emailLog->content)) {
            return back()->with('danger', 'Add email content before resending.');
        }
        foreach ($emailLog->attachments ?? [] as $attachment) {
            $path = $attachment['path'] ?? null;
            if (! $path || (! is_file($path) && ! is_file(public_path($path)))) {
                return back()->with('danger', 'Cannot resend: an original attachment is no longer available.');
            }
        }
        $sent = $emails->sendEmail([
            'type' => 'email_log_resend',
            'recipient' => $emailLog->recipient,
            'subject' => $emailLog->subject,
            'content' => $emailLog->content,
            'priority' => $emailLog->priority,
            'attachments' => array_map(fn ($attachment) => array_merge($attachment, ['delete_after_send' => false]), $emailLog->attachments ?? []),
        ]);

        return back()->with($sent ? 'message' : 'danger', $sent ? 'Email resent. A new delivery log has been created.' : 'Email could not be resent. See the latest delivery log for details.');
    }

    public function index()
    {
        $logs = EmailLog::query()->latest('id')->paginate(50);

        return view('dashboard.admin.email-logs.index', compact('logs'));
    }
}
