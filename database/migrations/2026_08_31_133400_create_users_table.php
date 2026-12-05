<?php


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreateUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            //pour enregistrer la date et l'heure auxquelles l'adresse e-mail d'un utilisateur a été vérifiée.
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('google_id')->nullable()->unique();
            // true = le compte a été créé par un administrateur avec le mot de passe par défaut :
            // l'utilisateur doit en choisir un nouveau à sa première connexion.
            // false (par défaut) = inscription normale, ou mot de passe déjà changé.
            $table->boolean('must_change_password')->default(false);

            // Dernier fuseau horaire connu du navigateur (ex. « Africa/Libreville », « Europe/Paris ») :
            // sert à afficher les heures dans les e-mails envoyés hors de la requête de l'utilisateur
            $table->string('fuseau_horaire', 64)->nullable();
            $table->text('avatar')->nullable();
            $table->foreignId('role_id')
                ->constrained('roles')
                // Empêche la suppression d'un rôle s'il est encore utilisé par un utilisateur dans cette table.
                ->restrictOnDelete();
                // Droits propres à un administrateur (null = il suit son profil)
            $table->json('droits')->nullable();

            // 1-1 : un particulier ne peut être rattaché qu'à un seul utilisateur
            $table->foreignId('particulier_id')
                ->nullable()
                ->unique()
                ->constrained('particuliers')
                // Si le particulier est supprimé, "particulier_id" sera automatiquement mis à NULL.
                ->nullOnDelete();

            // 1-n : plusieurs utilisateurs (contacts) peuvent représenter la même entreprise
            $table->foreignId('entreprise_id')
                ->nullable()
                ->constrained('entreprises')
                // Si le entreprise est supprimé, "entreprise_id" sera automatiquement mis à NULL.
                ->nullOnDelete();

            //elle sert à mémoriser la connexion d'un utilisateur.
            $table->rememberToken();
            $table->timestamps();
        });
      
    }
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    // Supprime la table "users" si elle existe.
    // Cette méthode est appelée lorsque l'on annule (rollback)
    // la migration avec : php artisan migrate:rollback
    public function down(): void
    {
        Schema::dropIfExists('users');
    }

    public function progressions(): HasMany
    {
        return $this->hasMany(Progression::class);
    }
}