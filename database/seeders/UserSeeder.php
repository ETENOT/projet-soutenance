<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Role;
use App\Models\Entreprise;
use App\Models\Particulier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Ce seeder crée des comptes de test pour les 3 rôles.
     * En production (APP_ENV=production), seul le super-administrateur est créé, avec ADMIN_EMAIL et
     * ADMIN_PASSWORD du .env : les comptes de test ci-dessous sont publics (dépôt GitHub).
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->superAdminDeProduction();

            return;
        }

        // On récupère les 3 rôles créés par RoleSeeder (doit être exécuté avant celui-ci)
        $roleAdmin = Role::where('nom', 'super_admin')->firstOrFail();
        $roleEntreprise = Role::where('nom', 'entreprise')->firstOrFail();
        $roleParticulier = Role::where('nom', 'particulier')->firstOrFail();
        $roleFormateur = Role::where('nom', 'formateur')->firstOrFail();

        // --- Compte admin (déjà existant, inchangé) ---
        User::create([
            'name' => 'admin',
            'email' => 'admin@themesbrand.com',
            'password' => Hash::make('12345678'),
            'email_verified_at' => now(),
            'role_id' => $roleAdmin->id,
        ]);

        // --- Compte entreprise de test ---
        // Un compte entreprise a besoin d'une ligne dans "entreprises" en plus
        // de sa ligne dans "users" (relation via entreprise_id)
        $entreprise = Entreprise::create([
            'raison_sociale' => 'BICIG',
            'adresse' => 'Boulevard Triomphal, Libreville',
            'contact_principal' => '77242325',
            'secteur_activite' => 'Banque',
        ]);

        User::create([
            'name' => 'BICIG Test',
            'email' => 'entreprise@test.com',
            'password' => Hash::make('12345678'),
            'email_verified_at' => now(),
            'role_id' => $roleEntreprise->id,
            'entreprise_id' => $entreprise->id,
        ]);

        // --- Compte particulier de test ---
        // Même logique : ligne "particuliers" séparée, reliée via particulier_id
        $particulier = Particulier::create([
            'telephone' => '074123456',
            'date_de_naissance' => '1995-06-15',
        ]);

        User::create([
            'name' => 'Particulier Test',
            'email' => 'particulier@test.com',
            'password' => Hash::make('12345678'),
            'email_verified_at' => now(),
            'role_id' => $roleParticulier->id,
            'particulier_id' => $particulier->id,
        ]);

        // --- Compte formateur de test ---
        User::Create([
            'email' => 'formateur@test.com',
            'name' => 'Formateur Test',
            'password' => Hash::make('12345678'),
            // Sans email vérifié, le middleware "verified" bloque l'accès à /dashboard
            'email_verified_at' => now(),
            'role_id' => $roleFormateur->id,
            ]
        );
    }

    // Production : aucun identifiant écrit dans le code
    private function superAdminDeProduction(): void
    {
        $email = (string) config('neovision.admin_email');
        $motDePasse = (string) config('neovision.admin_password');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($motDePasse) < 12) {
            throw new \RuntimeException(
                'Renseignez ADMIN_EMAIL et ADMIN_PASSWORD (12 caractères minimum) dans le .env, '
                . 'puis lancez « php artisan config:clear » et recommencez.'
            );
        }

        User::create([
            'name' => 'Administrateur',
            'email' => $email,
            'password' => Hash::make($motDePasse),
            'email_verified_at' => now(),
            'role_id' => Role::where('nom', 'super_admin')->firstOrFail()->id,
        ]);
    }
}
