<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            $status = $e instanceof HttpExceptionInterface
                ? $e->getStatusCode()
                : ($e instanceof HttpResponseException ? $e->getResponse()->getStatusCode() : null);

            if ($status !== 403) {
                return;
            }

            /** @var Request|null $request */
            $request = request();
            $user = $request?->user() ?? auth()->guard('admin')->user();

            // Keep access denials visible in the existing database error log.
            // Record request context, but never capture submitted form data.
            logger()->error('HTTP 403 Forbidden', [
                'status' => 403,
                'reason' => $e->getMessage(),
                'method' => $request?->method(),
                'path' => $request?->path(),
                'route' => $request?->route()?->getName(),
                'referer' => $request?->headers->get('referer'),
                'user_id' => $user?->getAuthIdentifier(),
                'ip' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
            ]);
        });
    }
}
