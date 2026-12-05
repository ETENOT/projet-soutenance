<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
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
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Envoi plus gros que la limite du serveur (php.ini : post_max_size) : Laravel n'a pas pu lire
        // la requête (ni session ni jeton CSRF). On répond par un message clair en français :
        // JSON pour les envois en JavaScript (forum), page simple avec un lien « Retour » sinon.
        $this->renderable(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            $max = \App\Support\LimitesEnvoi::maxKo();
            $message = 'Le fichier envoyé est trop volumineux'
                . ($max ? ' : la taille maximale acceptée par le serveur est de ' . \App\Support\LimitesEnvoi::lisible($max) : '')
                . '.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            return response()->view('errors.fichier-trop-volumineux', ['message' => $message], 413);
        });
    }
}
