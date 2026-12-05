<?php

namespace App\Support;

/**
 * Taille maximale d'un envoi acceptée par PHP (php.ini : upload_max_filesize et post_max_size).
 * Au-delà, le fichier n'arrive jamais à Laravel : la page le refuse donc AVANT l'envoi
 * (layouts/controle-fichiers.blade.php), et Handler affiche une page claire si cela arrive quand même.
 */
class LimitesEnvoi
{
    /** Plus petite des deux limites PHP, en kilo-octets (null = aucune limite). */
    public static function maxKo(): ?int
    {
        $limites = array_filter([
            self::versKo((string) ini_get('upload_max_filesize')),
            self::versKo((string) ini_get('post_max_size')),
        ], fn ($ko) => $ko > 0);

        return $limites ? min($limites) : null;
    }

    /** « 2M » -> 2048, « 1G » -> 1048576, « 512K » -> 512, « 8388608 » -> 8192 */
    public static function versKo(string $valeur): int
    {
        $valeur = trim($valeur);
        if ($valeur === '') {
            return 0;
        }

        $nombre = (float) $valeur;
        return (int) match (strtoupper(substr($valeur, -1))) {
            'G' => $nombre * 1024 * 1024,
            'M' => $nombre * 1024,
            'K' => $nombre,
            default => $nombre / 1024,   // octets
        };
    }

    /** « 2 Mo », « 500 Ko »… pour les messages */
    public static function lisible(int $ko): string
    {
        return $ko >= 1024
            ? rtrim(rtrim(number_format($ko / 1024, 1, ',', ' '), '0'), ',') . ' Mo'
            : $ko . ' Ko';
    }
}
