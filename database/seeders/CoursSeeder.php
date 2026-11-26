<?php

namespace Database\Seeders;

use App\Models\Categorie;
use App\Models\Cours;
use Illuminate\Database\Seeder;

class CoursSeeder extends Seeder
{
    // PRIX PROVISOIRES : le catalogue 2027 indique « Nous consulter » (aucun tarif publié).
    // Les prix sont obligatoires dans l'application : on en calcule un d'après la durée.
    // À corriger dans l'espace admin (ou ici) dès que NEO VISION donne sa grille.
    private const PRIX_HEURE_PARTICULIER = 1800;   // FCFA par heure de formation
    private const COEF_ENTREPRISE = 1.6;           // l'entreprise paie 1,6 × le tarif particulier

    /**
     * Les vraies formations du catalogue NEO VISION 2027 (catalogue_formations.json, clé "formations").
     * updateOrCreate sur le titre : on peut relancer le seeder sans créer de doublons.
     */
    public function run(): void
    {
        $catalogue = json_decode(file_get_contents(base_path('catalogue_formations.json')), true);

        $nomParTheme = collect($catalogue['themes'])->pluck('nom', 'code');

        foreach ($catalogue['formations'] as $f) {
            $categorie = Categorie::where('nom', $nomParTheme[$f['theme']])->firstOrFail();

            $prixParticulier = (int) (round($f['duree_heures'] * self::PRIX_HEURE_PARTICULIER / 5000) * 5000);
            $prixEntreprise = (int) (round($prixParticulier * self::COEF_ENTREPRISE / 5000) * 5000);

            $cours = Cours::updateOrCreate(
                ['titre' => $f['titre']],
                [
                    'categorie_id' => $categorie->id,
                    // Accroche + durée + certification du catalogue, en une seule description
                    'description' => $f['accroche']
                        . ' Durée : ' . $f['duree_libelle'] . '.'
                        . ($f['certification'] ? ' Certification : ' . $f['certification'] . '.' : ''),
                    'prix_particulier' => $prixParticulier,
                    'prix_entreprise' => $prixEntreprise,
                ]
            );

            // Le programme du catalogue devient les chapitres du cours (un point = un chapitre)
            $cours->chapitres()->delete();
            foreach ($f['programme'] as $index => $titreChapitre) {
                $cours->chapitres()->create(['titre' => $titreChapitre, 'ordre' => $index + 1]);
            }
        }
    }
}