<?php

namespace Tests\Unit;

use App\Support\NomFichier;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NomFichierTest extends TestCase
{
    public function test_it_keeps_a_cleaned_original_name_behind_a_random_prefix(): void
    {
        $fichier = UploadedFile::fake()->createWithContent('Éléphant D été.PNG', 'contenu');
        $nom = NomFichier::pourStockage($fichier);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{6}__elephant-d-ete\.png$/', $nom);
        $this->assertSame('elephant-d-ete.png', NomFichier::affichable('cours/images/' . $nom));
    }

    public function test_it_keeps_the_basename_of_legacy_paths_without_a_prefix(): void
    {
        $this->assertSame('ancien-fichier.jpg', NomFichier::affichable('cours/images/ancien-fichier.jpg'));
    }
}
