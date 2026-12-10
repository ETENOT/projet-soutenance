<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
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
            if ($this->doitRendreUneErreurSure($e)) {
                // On passe par le conteneur plutôt que par la façade Log : ça marche même si
                // l'application plante avant d'avoir fini de démarrer (sinon l'erreur
                // « A facade root has not been set » cache la vraie erreur).
                $this->container->make('log')->error('Erreur lors du traitement de la requête.', ['exception' => $e]);

                return false;
            }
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
        // Page trop lente (limite PHP de 30 s) ou base injoignable : message lisible, même en mode debug
        $this->renderable(function (\Throwable $e, $request) {
            $delaiDepasse = str_contains($e->getMessage(), 'Maximum execution time')
                || str_contains($e->getMessage(), 'server has gone away')
                || str_contains($e->getMessage(), 'Connection timed out');

            if (! $delaiDepasse) {
                return null; // les autres erreurs suivent leur chemin habituel
            }

            // L'exception a déjà été consignée pendant le traitement normal du rapport.

            $message = 'Cette page met trop de temps à répondre. Réessayez dans un instant.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 504);
            }

            return response()->view('errors.500', [], 504);
        });

        $this->renderable(function (Throwable $e, $request) {
            if (! $this->doitRendreUneErreurSure($e)) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() >= 500) {
                Log::error('Erreur lors du traitement de la requête.', ['exception' => $e]);
            }

            $message = 'Une erreur est survenue, la valeur saisie n’a pas pu être enregistrée. Vérifiez les champs et réessayez.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 500);
            }

            // Ouverture d'une page (GET/HEAD) : il n'y a pas de formulaire à réafficher.
            // On laisse Laravel afficher errors/500.blade.php au lieu de rediriger
            // (sinon : message trompeur, voire boucle si la page précédente est celle qui plante).
            if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
                return null;
            }

            // Envoi de formulaire : retour au formulaire avec les valeurs saisies
            return back()->withInput()->withErrors(['erreur' => $message]);
        });
    }

    private function doitRendreUneErreurSure(Throwable $e): bool
    {
        return $e instanceof QueryException
            || ! (
                $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500)
                || $e instanceof HttpResponseException
                || $e instanceof ValidationException
            );
    }
}
