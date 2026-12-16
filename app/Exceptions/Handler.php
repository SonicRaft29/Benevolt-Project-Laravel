<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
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
        $this->renderable(function (InvalidSignatureException $e, $request) {
            if ($request->routeIs('verification.verify') && ! $request->expectsJson()) {
                return response()->view('auth.confirmation', ['lienInvalide' => true], 403);
            }
        });

        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
