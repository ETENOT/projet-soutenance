<?php

namespace Database\Seeders;

use App\Models\Categorie;
use Illuminate\Database\Seeder;

class CategorieSeeder extends Seeder
{
    /**
     * Une catégorie par thème du catalogue NEO VISION 2027 (clé "themes" de catalogue_formations.json).
     */
    public function run(): void
    {
        $catalogue = json_decode(file_get_contents(base_path('catalogue_formations.json')), true);

        foreach ($catalogue['themes'] as $theme) {
            Categorie::firstOrCreate(['nom' => $theme['nom']]);
        }
    }
}