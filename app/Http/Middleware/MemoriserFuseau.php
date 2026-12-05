<?php

namespace App\Http\Middleware;

use App\Support\Fuseau;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Retient le fuseau horaire du navigateur sur le compte de l'utilisateur connecté
 * (users.fuseau_horaire), pour les e-mails envoyés hors de sa propre requête.
 * Une seule écriture quand le fuseau change (voyage, autre appareil…).
 */
class MemoriserFuseau
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $fuseau = Fuseau::valide($request->cookie(Fuseau::COOKIE));

        if ($user && $fuseau && $user->fuseau_horaire !== $fuseau) {
            // Requête directe : ne touche pas à updated_at et ne déclenche aucun événement du modèle
            DB::table('users')->where('id', $user->id)->update(['fuseau_horaire' => $fuseau]);
            $user->fuseau_horaire = $fuseau;
            $user->syncOriginalAttribute('fuseau_horaire');
        }

        return $next($request);
    }
}
