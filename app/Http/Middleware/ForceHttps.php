<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Impose HTTPS quand FORCE_HTTPS=true dans le .env (production). En local : ne fait rien.
 *  - une adresse en http:// est redirigée vers la même adresse en https:// ;
 *  - l'en-tête HSTS demande ensuite au navigateur de toujours utiliser HTTPS sur ce site.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next)
    {
        if (! config('app.force_https')) {
            return $next($request);
        }

        if (! $request->isSecure()) {
            // 301 pour une page ; 308 pour un envoi (POST…), qui garde la méthode et les données
            $code = $request->isMethodSafe() ? 301 : 308;

            return redirect()->to('https://' . $request->getHost() . $request->getRequestUri(), $code);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }
}
