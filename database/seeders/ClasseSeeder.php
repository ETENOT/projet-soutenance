<?php

namespace Database\Seeders;

use App\Models\Classe;
use App\Models\Cours;
use Illuminate\Database\Seeder;

/**
 * Classes du catalogue. A exécuter après CoursSeeder.
 * Relancer seul (sans doublon) : php artisan db:seed --class=ClasseSeeder
 */
class ClasseSeeder extends Seeder
{
    private const MOIS = [
        1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
        'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre',
    ];

    public function run(): void
    {
        $this->classesDeDepart();
        $this->classesAVenir();
    }

    // Classes aux dates fixes, utilisées pour les tests
    private function classesDeDepart(): void
    {
        $classes = [
            // [titre du cours, nom de la classe, date de début, date de fin]
            ['Word – Initiation', 'Session Octobre 2026', '2026-10-05', '2026-10-09'],
            ['Word – Initiation', 'Session Décembre 2026', '2026-12-07', '2026-12-11'],
            ['Excel – Initiation', 'Session Octobre 2026', '2026-10-12', '2026-10-16'],
            ['PowerPoint – Présentations efficaces', 'Session Octobre 2026', '2026-10-19', '2026-10-23'],
            ['Python Essentials 1', 'Session Novembre 2026', '2026-11-02', '2026-11-20'],
            ['Excel – Intermédiaire', 'Session Novembre 2026', '2026-11-23', '2026-12-04'],
            ['Agilité et Scrum – préparation PSM I', 'Session Décembre 2026', '2026-12-07', '2026-12-11'],
            ['Sensibilisation à la cybersécurité', 'Session Décembre 2026', '2026-12-14', '2026-12-18'],
            // Classe DEJA COMMENCEE (dates relatives à aujourd'hui), pour la carte « Cours en cours ».
            // FormateurSeeder a besoin de ce nom exact.
            ['Windows 11 et bases de l\'informatique', 'Session en cours', today()->subDays(2), today()->addDays(14)],
        ];

        foreach ($classes as [$titre, $nom, $debut, $fin]) {
            $cours = Cours::where('titre', $titre)->firstOrFail();

            $this->creerClasse($cours, $nom, $debut, $fin, 'Libreville');
        }
    }

    // Deux classes À VENIR (inscriptions ouvertes) pour CHAQUE cours du catalogue
    private function classesAVenir(): void
    {
        $lundi = today()->next('Monday');

        foreach (Cours::orderBy('id')->get()->values() as $i => $cours) {
            // Les départs sont répartis sur 6 semaines ; la 2e classe commence 8 semaines après la 1re
            $premiere = $lundi->copy()->addWeeks($i % 6 + 1);

            foreach ([$premiere, $premiere->copy()->addWeeks(8)] as $debut) {
                $this->creerClasse(
                    $cours,
                    'Session ' . self::MOIS[$debut->month] . ' ' . $debut->year,
                    $debut,
                    $debut->copy()->addDays(4),   // du lundi au vendredi
                    Classe::LIEU_PAR_DEFAUT,
                    Classe::LIEU_LIEN_PAR_DEFAUT
                );
            }
        }
    }

    // firstOrCreate : une classe de même nom pour le même cours n'est pas recréée
    private function creerClasse(Cours $cours, string $nom, $debut, $fin, string $lieu, ?string $lien = null): void
    {
        Classe::firstOrCreate(
            ['cours_id' => $cours->id, 'nom' => $nom],
            [
                'capacite_max' => 10,
                'date_debut' => $debut,
                'date_fin' => $fin,
                'heure_debut' => '08:00', // horaires de chaque jour de classe
                'heure_fin' => '12:00',
                'lieu' => $lieu,
                'lieu_lien' => $lien,
            ]
        );
    }
}