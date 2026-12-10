<?php

namespace Tests\Unit;

use App\Http\Controllers\CoursController;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\TestCase;

class CoursPrixValidationTest extends TestCase
{
    public function test_course_prices_reject_overflow_negative_and_text_values(): void
    {
        $methode = new ReflectionMethod(CoursController::class, 'validationRules');
        $regles = $methode->invoke(new CoursController());
        unset($regles['categorie_id']);
        $messages = [
            'prix_particulier.numeric' => 'Le prix particulier doit être un nombre.',
            'prix_particulier.min' => 'Le prix particulier ne peut pas être négatif.',
            'prix_particulier.max' => 'Le prix ne peut pas dépasser 99 999 999 FCFA.',
        ];

        $cas = [
            ['999999999999999', 'prix_particulier.max'],
            ['-1', 'prix_particulier.min'],
            ['texte', 'prix_particulier.numeric'],
        ];

        foreach ($cas as [$valeur, $erreurAttendue]) {
            $validation = Validator::make([
                'titre' => 'Cours test',
                'categorie_id' => 1,
                'prix_particulier' => $valeur,
                'prix_entreprise' => 1000,
            ], $regles, $messages);

            $this->assertTrue($validation->fails(), 'La valeur doit être refusée : ' . $valeur);
            $message = $validation->errors()->first('prix_particulier');
            $this->assertSame($messages[$erreurAttendue], $message);
            $this->assertStringNotContainsString('SQL', $message);
        }
    }
}
