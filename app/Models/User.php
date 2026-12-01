<?php

namespace App\Models;

use App\Notifications\VerifyEmailWithCode;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

// IMPORTANT : on extends Authenticatable (pas Model) car c'est LUI qui se connecte à l'application
//
// "implements MustVerifyEmail" active le middleware 'verified' (déjà enregistré
// dans app/Http/Kernel.php -> Illuminate\Auth\Middleware\EnsureEmailIsVerified).
// hasVerifiedEmail()/markEmailAsVerified() existent déjà sans rien faire de plus :
// elles viennent du trait interne à Illuminate\Foundation\Auth\User (la classe
// "Authenticatable" ci-dessus). Seule sendEmailVerificationNotification() est
// surchargée plus bas pour envoyer notre code à 6 chiffres au lieu du lien signé
// par défaut.
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;
        // Délai minimum entre deux demandes de code : 2 minutes.
    private const RESEND_COOLDOWN_SECONDS = 120;

    // Mot de passe attribué automatiquement aux comptes créés par un administrateur.
    // L'utilisateur est obligé de le changer à sa première connexion (colonne must_change_password).
    public const MOT_DE_PASSE_PAR_DEFAUT = 'Default1234?';

    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',   // compte Google lié (connexion « Continuer avec Google »)
        'must_change_password',
        'avatar',
        'role_id',
        'particulier_id',
        'entreprise_id',
    ];

    // Champs cachés quand on convertit l'utilisateur en JSON/array
    // (évite d'exposer le mot de passe ou le token de connexion "remember me")
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'must_change_password' => 'boolean',   // ← ajouté
        'droits' => 'array',   // absent de $fillable : seule la page des droits l'écrit
    ];

    // La table "utilisateurs" contient la colonne role_id (clé étrangère)
    // => c'est TOUJOURS la table qui a la colonne "xxx_id" qui utilise belongsTo
    // belongsTo = "j'appartiens à..."
    // Permet de faire : $utilisateur->role
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    // Même logique : utilisateurs a particulier_id -> belongsTo
    public function particulier()
    {
        return $this->belongsTo(Particulier::class);
    }

    // Même logique : utilisateurs a entreprise_id -> belongsTo
    public function entreprise()
    {
        return $this->belongsTo(Entreprise::class);
    }

    // Ici on repasse en hasMany car c'est les AUTRES tables (notifications, 
    // inscriptions, resultats_quiz) qui ont utilisateur_id, pas l'inverse
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function inscriptions()
    {
        return $this->hasMany(Inscription::class);
    }

    public function resultatsQuiz()
    {
        return $this->hasMany(ResultatQuiz::class);
    }

    // Les avis sur un formateur que CE stagiaire a donnés (un par classe)
    public function avisFormateurs()
    {
        return $this->hasMany(AvisFormateur::class);
    }

    // Attestations de formation reçues par ce stagiaire
    public function attestations()
    {
        return $this->hasMany(Attestation::class);
    }

    // Les évaluations de formation que CE stagiaire a remplies (une par classe)
    public function evaluationsFormation()
    {
        return $this->hasMany(EvaluationFormation::class);
    }

    // Les classes dont cet utilisateur est le formateur (colonne classes.formateur_id)
    public function classesAnimes()
    {
        return $this->hasMany(Classe::class, 'formateur_id');
    }

        /**
     * Génère un code à 6 chiffres et l'enregistre (haché) dans la table
     * verification_codes, indexée par email — même logique que password_resets.
     * updateOrInsert() écrase l'éventuel code précédent : un seul code actif
     * à la fois par utilisateur.
     */
    public function generateVerificationCode(): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('verification_codes')->updateOrInsert(
            ['email' => $this->email],
            ['code' => Hash::make($code), 'created_at' => now()]
        );

        return $code;
    }

    /**
     * Retourne 'valid', 'expired' (aucun code actif, ou créé il y a plus de
     * 15 min) ou 'invalid' (code actif et non expiré, mais mal saisi) — pour
     * pouvoir donner un message différent selon le cas côté contrôleur.
     */
    public function verificationCodeStatus(string $code): string
    {
        $record = DB::table('verification_codes')->where('email', $this->email)->first();

        if (! $record || Carbon::parse($record->created_at)->addMinutes(5)->isPast()) {
            return 'expired';
        }

        return Hash::check($code, $record->code) ? 'valid' : 'invalid';
    }

    /**
     * Supprime la ligne une fois le code utilisé avec succès.
     */
    public function clearVerificationCode(): void
    {
        DB::table('verification_codes')->where('email', $this->email)->delete();
    }

    /**
     * Remplace la notification native (lien signé) par l'envoi d'un code à 6
     * chiffres. Appelée automatiquement à l'inscription (event Registered,
     * déjà branché dans EventServiceProvider) et au clic sur "Renvoyer le code".
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailWithCode($this->generateVerificationCode()));
    }
    
    /**
     * Nombre de secondes restantes avant de pouvoir redemander un code.
     * Retourne 0 si aucun code n'est en attente, ou si le délai est écoulé.
     *
     * Calculé à partir de created_at (déjà stocké dans verification_codes
     * pour l'expiration à 5 min) : pas besoin d'une colonne dédiée pour ce
     * second délai, plus court, on réutilise la même valeur.
     */
    public function secondsUntilCanResendVerificationCode(): int
    {
        $record = DB::table('verification_codes')->where('email', $this->email)->first();

        if (! $record) {
            return 0;
        }

        $secondsElapsed = Carbon::parse($record->created_at)->diffInSeconds(now());
        $remaining = self::RESEND_COOLDOWN_SECONDS - $secondsElapsed;

        return max(0, $remaining);
    }

        public function avis()
    {
        return $this->hasMany(Avis::class);
    }

    // Vrai si l'utilisateur est inscrit à une classe de ce cours ET a payé (en totalité ou en partie) :
    // un paiement partiel donne les mêmes accès qu'un paiement complet (sauf l'attestation)
    // ------------------------------------------------------------------
    // Droits des administrateurs (profils et modules : voir config/droits.php)
    // ------------------------------------------------------------------

    public function estAdmin(): bool
    {
        return in_array($this->role?->nom, Role::ADMINS, true);
    }

    public function profilAdmin(): ?string
    {
        return $this->estAdmin() ? $this->role->nom : null;
    }

    public function estSuperAdmin(): bool
    {
        return $this->role?->nom === 'super_admin';
    }

    public function libelleProfilAdmin(): ?string
    {
        $profil = $this->profilAdmin();

        return match (true) {
            $profil === null => null,
            $profil === 'super_admin' => config('droits.super_admin.libelle', 'Super-admin'),
            default => config("droits.profils.{$profil}.libelle", $profil),
        };
    }

    // 'aucun', 'lecture' ou 'gestion' pour un module (le super-admin a la gestion partout)
    public function niveauDroit(string $module): string
    {
        $profil = $this->profilAdmin();

        if ($profil === null) {
            return 'aucun';
        }
        if ($profil === 'super_admin') {
            return 'gestion';
        }

        // Rien n'est accordé tant que le super-admin ne l'a pas choisi
        return $this->droits[$module] ?? 'aucun';
    }

    public function profilsAttribuables(): array
    {
        // Seul le super-admin gère les comptes admin, pour que personne ne contourne ses droits
        if ($this->estSuperAdmin()) {
            return ['admin_centre', 'assistant'];
        }

        return [];
    }

    public function peutGererAdmin(self $cible): bool
    {
        if ($this->estSuperAdmin()) {
            return true;
        }

        return ! $cible->estSuperAdmin()
            && $cible->id !== $this->id
            && in_array($cible->profilAdmin(), $this->profilsAttribuables(), true);
    }

    // $user->peut('classes') = au moins la lecture ; $user->peut('classes', 'gestion') = créer/modifier/supprimer
    public function peut(string $module, string $niveau = 'lecture'): bool
    {
        $ordre = ['aucun' => 0, 'lecture' => 1, 'gestion' => 2];

        return $ordre[$this->niveauDroit($module)] >= $ordre[$niveau];
    }

    // Vrai si l'utilisateur est inscrit à une classe de ce cours ET a un paiement validé
    public function aPayeCours(int $coursId): bool
    {
        return $this->inscriptions()
            ->whereHas('classe', fn ($q) => $q->where('cours_id', $coursId))
            ->payees()
            ->exists();
    }
}