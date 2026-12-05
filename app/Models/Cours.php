<?php

// app/Models/Cours.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\Tarification;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cours extends Model
{
    // IMPORTANT : par défaut Laravel met le nom de classe au pluriel
    // pour deviner la table ("Cours" -> il chercherait "cour", ce qui est faux)
    // Donc on force le vrai nom de table ici
    protected $table = 'cours';

    protected $fillable = [
    'titre',
    'categorie_id',
    'description',
    'image',
    'duree',
    'prix_particulier',
    'prix_entreprise',
    'statut',
    'note_sur',   // nombre de questions tirées pour le quiz (NULL = toute la banque)
    'promo_pourcentage',   // promotion : réduction en % (1 à 99), NULL = pas de promotion
    'promo_debut',         // promotion : premier jour (inclus), NULL = sans limite
    'promo_fin',           // promotion : dernier jour (inclus), NULL = sans limite
];

    protected $casts = [
    'promo_debut' => 'date',
    'promo_fin' => 'date',
    ];

    /**
     * PROMOTION : vraie seulement si un pourcentage est défini ET si aujourd'hui est dans la période.
     * Elle s'applique aux deux tarifs (particulier et entreprise).
     */
    public function promoActive(): bool
    {
        return Tarification::promoActive($this->promo_pourcentage, $this->promo_debut, $this->promo_fin, today());
    }

    // Pourcentage de la promotion en cours (0 = aucune) : sert au badge « -20 % » des cartes
    public function promoPourcentage(): int
    {
        return $this->promoActive() ? Tarification::pourcentage($this->promo_pourcentage) : 0;
    }

    // Prix du catalogue, SANS promotion : 'particulier' (défaut) ou 'entreprise'
    public function prixCatalogue(string $tarif = 'particulier'): float
    {
        return (float) ($tarif === 'entreprise' ? $this->prix_entreprise : $this->prix_particulier);
    }

    // Prix À PAYER pour ce tarif : prix du catalogue moins la promotion en cours (arrondi au franc)
    // $pourcentage : promotion figée sur une inscription (null = promotion en cours aujourd'hui)
    public function prixAvecPromo(string $tarif = 'particulier', ?int $pourcentage = null): float
    {
        return Tarification::appliquer($this->prixCatalogue($tarif), $pourcentage ?? $this->promoPourcentage());
    }

    // Un Cours a plusieurs Classes (sessions)
    public function classes()
    {
        return $this->hasMany(Classe::class);
    }

    // Un Cours a plusieurs Quiz
    public function quizzes()
    {
        return $this->hasMany(Quiz::class);
    }

     // Un Cours a plusieurs Questions (banque de questions partagée)
    public function questions()
    {
        return $this->hasMany(Question::class);
    }

    // Un Cours a plusieurs Ressources
    public function resources()
    {
        return $this->hasMany(CoursResource::class, 'cours_id');
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    public function chapitres(): HasMany
    {
        return $this->hasMany(Chapitre::class)->orderBy('ordre');
    }

    // Un Cours reçoit plusieurs Avis
    public function avis()
    {
        return $this->hasMany(Avis::class);
    }

}