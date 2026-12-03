<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class AdminAuth
{
    public function handle($request, Closure $next)
    {
        if (!Auth::guard('admin')->check()) {
            return redirect()->guest(route('admin.login'));
        }
        
        if (!checkRoleHas(['Admin', 'Facilitator', 'Grader'])) {
           
            return back();
        }
        return $next($request);
    }
}
