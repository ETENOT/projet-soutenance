<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Règles de calcul des tarifs : PROMOTION d'un cours et REMISE d'une inscription.
 *
 * Classe volontairement sans dépendance (ni base de données, ni Eloquent) :
 * les règles sont écrites une seule fois ici, et se testent seules.
 */
final class Tarification
{
    public const MONTANT_MAX_FCFA = 99999999;

    // Pourcentage maximal accepté. 100 % donnerait un paiement de 0 fcfa, cas que le paiement ne gère pas.
    public const POURCENTAGE_MAX = 99;

    /**
     * Pourcentage utilisable : l'entier tel quel s'il est compris entre 1 et 99, sinon 0 (= aucun).
     */
    public static function pourcentage(mixed $valeur): int
    {
        $p = (int) $valeur;

        return ($p >= 1 && $p <= self::POURCENTAGE_MAX) ? $p : 0;
    }

    /**
     * Une promotion est active si elle a un pourcentage valide ET si aujourd'hui est dans sa période.
     * Début et fin sont facultatifs (vides = sans limite) et INCLUS : une promotion qui finit le 31/12
     * est encore valable toute la journée du 31/12.
     */
    public static function promoActive(
        mixed $pourcentage,
        ?DateTimeInterface $debut,
        ?DateTimeInterface $fin,
        ?DateTimeInterface $aujourdhui = null
    ): bool {
        if (self::pourcentage($pourcentage) === 0) {
            return false;
        }

        // Comparaison de jours complets (format Y-m-d) : l'heure n'entre pas en compte
        $jour = ($aujourdhui ?? new DateTimeImmutable('today'))->format('Y-m-d');

        if ($debut && $jour < $debut->format('Y-m-d')) {
            return false;   // pas encore commencée
        }

        if ($fin && $jour > $fin->format('Y-m-d')) {
            return false;   // déjà terminée
        }

        return true;
    }

    /**
     * Opération inverse : retrouve le prix AVANT remise à partir du total déjà remisé (celui figé dans le paiement).
     * Exact quand il n'y avait pas de remise ; sinon à ±1 fcfa près pour les remises usuelles (arrondi du franc).
     */
    public static function avantRemise(float $total, mixed $pourcentage): float
    {
        $p = self::pourcentage($pourcentage);

        return $p === 0 ? $total : (float) round($total * 100 / (100 - $p));
    }

    /**
     * Prix après réduction, arrondi au franc (le FCFA n'a pas de centimes).
     * Pourcentage vide ou invalide : le prix est rendu tel quel.
     */
    public static function appliquer(float $prix, mixed $pourcentage): float
    {
        $p = self::pourcentage($pourcentage);

        if ($p === 0) {
            return $prix;
        }

        // Jamais en dessous de 1 fcfa pour un cours payant : deux réductions cumulées ne doivent pas
        // aboutir à un paiement de 0 fcfa (cas que le paiement ne gère pas)
        $reduit = (float) round($prix * (100 - $p) / 100);

        return $prix > 0 ? max(1.0, $reduit) : $prix;
    }
}