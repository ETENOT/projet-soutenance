<?php

namespace Database\Seeders;

use App\Models\Categorie;
use App\Models\Cours;
use Illuminate\Database\Seeder;

class CoursSeeder extends Seeder
{
    /**
     * Prix en FCFA, repris du § 3 « Grille des prix par formation »
     * du document « Base de proposition tarifaire 2027 » (version 0.1 du 01/12/2026).
     *   prix_particulier = colonne « Académique soir (par apprenant) »
     *   prix_entreprise  = colonne « Pro inter (par participant HT) »
     *
     * Seules les formations qui ont ces DEUX prix sont créées : les formations
     * réservées au format professionnel (pas de prix académique) ne sont pas seedées.
     * Clé = code de la formation dans catalogue_formations.json.
     */
    private const PRIX = [
        // 01 · Bureautique & Microsoft 365
        'NV-BUR-01' => ['particulier' => 20000, 'entreprise' => 85000],
        'NV-BUR-02' => ['particulier' => 35000, 'entreprise' => 170000],
        'NV-BUR-03' => ['particulier' => 35000, 'entreprise' => 170000],
        'NV-BUR-04' => ['particulier' => 35000, 'entreprise' => 170000],
        'NV-BUR-05' => ['particulier' => 35000, 'entreprise' => 170000],
        'NV-BUR-06' => ['particulier' => 55000, 'entreprise' => 255000],
        'NV-BUR-07' => ['particulier' => 35000, 'entreprise' => 170000],
        'NV-BUR-08' => ['particulier' => 20000, 'entreprise' => 85000],
        'NV-BUR-09' => ['particulier' => 20000, 'entreprise' => 85000],

        // 02 · Neo-Vision Tech Academy – Cisco
        'NV-CNA-ITN' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-SRWE' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-ENSA' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-ICS' => ['particulier' => 45000, 'entreprise' => 270000],
        'NV-CNA-CYOPS' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-EHK' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-AUTO' => ['particulier' => 210000, 'entreprise' => 1250000],
        'NV-CNA-PY1' => ['particulier' => 90000, 'entreprise' => 535000],
        'NV-CNA-PY2' => ['particulier' => 90000, 'entreprise' => 535000],

        // 03 · Systèmes, Cloud & Linux
        'NV-SYS-01' => ['particulier' => 55000, 'entreprise' => 300000],
        'NV-SYS-06' => ['particulier' => 85000, 'entreprise' => 450000],
        'NV-SYS-07' => ['particulier' => 280000, 'entreprise' => 1500000],

        // 04 · Cybersécurité & solutions de sécurité
        'NV-SEC-03' => ['particulier' => 20000, 'entreprise' => 95000],

        // 05 · Data & intelligence artificielle
        'NV-DAT-01' => ['particulier' => 85000, 'entreprise' => 450000],
        'NV-DAT-02' => ['particulier' => 20000, 'entreprise' => 95000],

        // 07 · Gestion de projet
        'NV-PRJ-04' => ['particulier' => 65000, 'entreprise' => 375000],
        'NV-PRJ-05' => ['particulier' => 65000, 'entreprise' => 375000],
    ];

    /**
     * Les formations du catalogue NEO VISION 2027 (catalogue_formations.json, clé "formations")
     * qui ont un prix particulier ET un prix entreprise dans la grille tarifaire.
     * updateOrCreate sur le titre : on peut relancer le seeder sans créer de doublons.
     */
    public function run(): void
    {
        $catalogue = json_decode(file_get_contents(base_path('catalogue_formations.json')), true);

        $nomParTheme = collect($catalogue['themes'])->pluck('nom', 'code');

        foreach ($catalogue['formations'] as $f) {
            // Pas de prix complet dans la grille → formation non créée
            if (! isset(self::PRIX[$f['code']])) {
                continue;
            }

            $prix = self::PRIX[$f['code']];
            $categorie = Categorie::where('nom', $nomParTheme[$f['theme']])->firstOrFail();

            $cours = Cours::updateOrCreate(
                ['titre' => $f['titre']],
                [
                    'categorie_id' => $categorie->id,
                    // Accroche + durée + certification du catalogue, en une seule description
                    'description' => $f['accroche']
                        . ' Durée : ' . $f['duree_libelle'] . '.'
                        . ($f['certification'] ? ' Certification : ' . $f['certification'] . '.' : ''),
                    'prix_particulier' => $prix['particulier'],
                    'prix_entreprise' => $prix['entreprise'],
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
