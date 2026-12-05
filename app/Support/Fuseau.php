<?php

namespace App\Support;

use App\Models\User;
use DateTimeZone;
use Throwable;

/**
 * Fuseau horaire d'AFFICHAGE.
 *
 * Toutes les dates sont ENREGISTRÉES en UTC (config/app.php : 'timezone' => 'UTC'), puis converties
 * au moment de l'affichage dans le fuseau de la personne qui regarde la page :
 *  - un stagiaire en France qui termine un quiz à 1 h (heure de Paris) voit « 1 h » ;
 *  - l'admin au Gabon qui regarde le même quiz voit l'heure du Gabon au même instant (« 1 h » aussi
 *    en hiver, Paris et Libreville étant tous deux à UTC+1 ; « 0 h » en été, Paris passant à UTC+2).
 *
 * Le fuseau vient du navigateur (cookie « fuseau » posé par layouts/head-css.blade.php), sinon du
 * dernier fuseau connu de l'utilisateur (users.fuseau_horaire), sinon du fuseau par défaut (Gabon).
 */
class Fuseau
{
    // Fuseau utilisé tant que celui du navigateur n'est pas connu
    public const PAR_DEFAUT = 'Africa/Libreville';

    // Nom du cookie posé en JavaScript (exclu du chiffrement dans EncryptCookies)
    public const COOKIE = 'fuseau';

    /** Fuseau de la personne qui consulte la page en ce moment. */
    public static function courant(): string
    {
        $request = app()->bound('request') ? request() : null;

        return self::valide($request?->cookie(self::COOKIE))
            ?? self::valide(auth()->user()?->fuseau_horaire)
            ?? self::PAR_DEFAUT;
    }

    /**
     * Fuseau d'un utilisateur précis, hors de sa propre requête (e-mail envoyé par une commande,
     * par l'action d'un admin, etc.).
     */
    public static function pour(?User $user): string
    {
        return self::valide($user?->fuseau_horaire) ?? self::PAR_DEFAUT;
    }

    /** Nom de fuseau reconnu par PHP (ex. « Europe/Paris »), sinon null. */
    public static function valide(?string $fuseau): ?string
    {
        if (! is_string($fuseau) || $fuseau === '' || strlen($fuseau) > 64) {
            return null;
        }

        try {
            new DateTimeZone($fuseau);
            return $fuseau;
        } catch (Throwable) {
            return null;   // valeur inventée ou abîmée : ignorée
        }
    }
}
