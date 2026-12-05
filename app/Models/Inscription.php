<?php

// app/Models/Inscription.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Inscription extends Model
{
    protected $fillable = ['date_inscription', 'statut', 'user_id', 'classe_id','taux_presence', 'attestation_eligible',
        'remise_pourcentage', 'remise_motif',   // remise accordée par l'admin à cette inscription
    ];

    protected $casts = [
        'attestation_eligible' => 'boolean',
        'remise_pourcentage' => 'integer',
    ];

    /**
     * Scope "payées" = inscriptions qui DONNENT ACCÈS au cours : paiement reçu en totalité
     * (statut 'valide') OU paiement partiel (statut 'partiel').
     * Utilisé partout pour l'accès : contenus, forum, quiz du formateur, présences, évaluation…
     * Utilisation : Inscription::payees()->... ou $classe->inscriptions()->payees()
     */
    public function scopePayees($query)
    {
        return $query->whereHas('paiement', function ($q) {
            $q->whereIn('statut', Paiement::STATUTS_ACCES);
        });
    }

    /**
     * Scope "soldées" = paiement reçu en TOTALITÉ (reste à payer = 0).
     * Seules ces inscriptions donnent droit à l'attestation de suivi de formation.
     */
    public function scopeSoldees($query)
    {
        return $query->whereHas('paiement', fn ($q) => $q->where('statut', Paiement::STATUT_VALIDE));
    }

    // Scope "partielles" : paiement partiel en cours (reste à payer > 0)
    public function scopePartielles($query)
    {
        return $query->whereHas('paiement', fn ($q) => $q->where('statut', Paiement::STATUT_PARTIEL));
    }

    // Scope "en attente" : aucun paiement enregistré
    public function scopeEnAttenteDePaiement($query)
    {
        return $query->whereDoesntHave('paiement');
    }

    /**
     * Inscription "payée" au sens de l'ACCÈS (même définition que scopePayees) :
     * paiement complet ou partiel. Sert aussi à protéger les suppressions.
     */
    public function estPayee(): bool
    {
        return in_array($this->paiement?->statut, Paiement::STATUTS_ACCES, true);
    }

    // Payée en totalité : donne droit à l'attestation
    public function estSoldee(): bool
    {
        return $this->paiement?->statut === Paiement::STATUT_VALIDE;
    }

    // Payée en partie seulement : attestation bloquée tant que le reste n'est pas réglé
    public function estPartielle(): bool
    {
        return $this->paiement?->statut === Paiement::STATUT_PARTIEL;
    }

    // Reste à payer (0 si soldée ; null si aucun paiement, le montant dû dépend alors du compte)
    public function resteAPayer(): ?float
    {
        return $this->paiement?->reste_a_payer;
    }

    /**
     * Clé du statut de paiement pour l'affichage et les filtres :
     * 'paye' (totalité) | 'partiel' | 'en_attente' (aucun paiement).
     */
    public function statutPaiement(): string
    {
        return match (true) {
            $this->estSoldee() => 'paye',
            $this->estPartielle() => 'partiel',
            default => 'en_attente',
        };
    }

    // Une inscription éligible donne lieu à UNE attestation (créée à la fermeture de la classe)
    public function attestation()
    {
        return $this->hasOne(Attestation::class);
    }

    // La table "inscriptions" a user_id -> belongsTo
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // La table "inscriptions" a classe_id -> belongsTo
    public function classe()
    {
        return $this->belongsTo(Classe::class);
    }

    // Une Inscription donne lieu à UN SEUL Paiement -> hasOne
    public function paiement()
    {
        return $this->hasOne(Paiement::class);
    }

    protected static function booted(): void
    {
        // Toute inscription à une classe de SESSION est rattachée à l'entreprise de la session,
        // quel que soit l'écran admin utilisé. Les inscriptions personnelles gardent null.
        static::creating(function (Inscription $inscription) {
            $classe = $inscription->classe_id ? Classe::with('session', 'cours')->find($inscription->classe_id) : null;

            // Filet de sécurité, quel que soit l'écran : une classe de session n'accepte que
            // les membres de l'entreprise de la session
            if ($classe && $inscription->user_id && ($erreur = $classe->erreurAppartenance(User::findOrFail($inscription->user_id)))) {
                throw ValidationException::withMessages(['user_id' => $erreur]);
            }

            if ($inscription->via_entreprise_id === null) {
                $inscription->via_entreprise_id = $classe?->session?->entreprise_id;
            }

            // Promotion FIGÉE au moment de l'inscription : si la promo se termine avant le paiement,
            // le stagiaire garde le prix promotionnel affiché quand il s'est inscrit (NULL = aucune promo)
            if ($inscription->promo_pourcentage === null && $classe?->cours) {
                $inscription->promo_pourcentage = $classe->cours->promoPourcentage() ?: null;
            }
        });
    }

    public function viaEntreprise() { return $this->belongsTo(Entreprise::class, 'via_entreprise_id'); }
    public function scopePersonnelles($query) { return $query->whereNull('via_entreprise_id'); }

    // Nommé « faitesParEntreprise » et non « viaEntreprise » : un scope du même nom que la relation
    // ferait planter l'appel statique Inscription::viaEntreprise(...)
    public function scopeFaitesParEntreprise($query, ?int $entrepriseId = null)
    {
        return $query->when($entrepriseId,
            fn ($q) => $q->where('via_entreprise_id', $entrepriseId),
            fn ($q) => $q->whereNotNull('via_entreprise_id'));
    }
}