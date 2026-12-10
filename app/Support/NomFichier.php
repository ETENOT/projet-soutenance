<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class NomFichier
{
    public static function pourStockage(UploadedFile $fichier): string
    {
        $nomOrigine = str_replace('\\', '/', $fichier->getClientOriginalName());
        $base = pathinfo(basename($nomOrigine), PATHINFO_FILENAME);
        $extension = strtolower($fichier->getClientOriginalExtension() ?: $fichier->guessExtension() ?: '');
        $slug = substr(Str::slug($base) ?: 'fichier', 0, 180);

        return Str::random(6) . '__' . $slug . ($extension !== '' ? '.' . $extension : '');
    }

    public static function affichable(?string $chemin): ?string
    {
        if (! $chemin) {
            return null;
        }

        $nom = basename(str_replace('\\', '/', $chemin));
        $separateur = strpos($nom, '__');

        return $separateur === false ? $nom : substr($nom, $separateur + 2);
    }
}
