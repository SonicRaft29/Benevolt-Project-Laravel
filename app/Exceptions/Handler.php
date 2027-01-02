<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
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
            //
        });

        // Nombre hors limites ou mal formé refusé par PostgreSQL : la ressource demandée n'existe pas.
        $this->map(\Illuminate\Database\QueryException::class, fn (\Illuminate\Database\QueryException $e) => in_array($e->getCode(), ['22003', '22P02'], true)
            ? new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Ressource introuvable.', $e) : $e);
    }
}
