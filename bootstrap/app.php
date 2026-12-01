<?php

use App\Http\Controllers\FileUploadController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Un archivo que supera post_max_size llega sin cuerpo y ValidatePostSize lanza
        // PostTooLargeException. Como middleware global corre antes de la sesión, así que
        // solo cabe la página 413. En el grupo web, después de StartSession, el error se
        // puede devolver al formulario como mensaje; y antes de PreventRequestForgery (el
        // CSRF del grupo web; ValidateCsrfToken es un alias obsoleto que no lo quita),
        // porque el _token también se pierde con el cuerpo y la respuesta sería un 419.
        $middleware->remove(ValidatePostSize::class);
        $middleware->web(
            remove: [PreventRequestForgery::class, SubstituteBindings::class],
            append: [ValidatePostSize::class, PreventRequestForgery::class, SubstituteBindings::class],
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->expectsJson() || ! $request->routeIs('upload.csv')) {
                return null;
            }

            return redirect()->route('upload.form')
                ->withErrors(['csv_file' => FileUploadController::FILE_TOO_LARGE_MESSAGE]);
        });
    })->create();
