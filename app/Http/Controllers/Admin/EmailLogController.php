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
        ], recordLog: false);

        return back()->with($sent ? 'message' : 'danger', $sent ? 'Email resent.' : 'Email could not be resent. Please try again.');
    }

    public function destroy(EmailLog $emailLog)
    {
        $emailLog->delete();

        return redirect()->route('admin.email-logs.index')->with('message', 'Email log deleted.');
    }

    public function clear()
    {
        EmailLog::query()->delete();

        return redirect()->route('admin.email-logs.index')->with('message', 'All email logs cleared.');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:pending,sent,failed,simulated',
            'provider' => 'nullable|string|max:100',
            'type' => 'nullable|string|max:255',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
        ]);
        $query = EmailLog::query();
        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('recipient', 'like', $search)
                ->orWhere('delivery_recipient', 'like', $search)->orWhere('subject', 'like', $search));
        }
        foreach (['status', 'provider', 'type'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        $logs = $query->latest('id')->paginate(50)->withQueryString();
        $providers = EmailLog::whereNotNull('provider')->distinct()->orderBy('provider')->pluck('provider');
        $types = EmailLog::whereNotNull('type')->distinct()->orderBy('type')->pluck('type');

        return view('dashboard.admin.email-logs.index', compact('logs', 'filters', 'providers', 'types'));
    }
}
