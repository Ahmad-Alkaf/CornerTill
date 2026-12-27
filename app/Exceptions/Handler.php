<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Sentry\Laravel\Integration;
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
        // The message of a database error has the values of the query, for example the name of a
        // customer, and it goes to the server log. The query with "?" is sufficient there.
        $this->reportable(function (QueryException $e) {
            $message = strstr($e->getMessage(), ', SQL: ', true) . ', SQL: ' . $e->getSql() . ')';
            (fn () => $this->message = $message)->call($e);
        });
        // Unhandled errors go to Sentry when SENTRY_LARAVEL_DSN is set
        // (config/sentry.php). Without a DSN this does nothing.
        $this->reportable(function (Throwable $e) {
            Integration::captureUnhandledException($e);
        });
    }

    /** After a 302, a browser sends a PATCH or a DELETE again to the login page, which has only GET and POST. After a 303, it sends a GET. */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        $response = parent::unauthenticated($request, $exception);
        return $response->isRedirect() ? $response->setStatusCode(303) : $response;
    }
}
