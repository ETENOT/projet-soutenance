<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Notification;
use App\Models\Paiement;
use App\Models\PvitTransaction;
use App\Models\User;
use App\Notifications\PaiementConfirme;
use Illuminate\Support\Facades\DB;
use Throwable;
use App\Support\Tarification;

/**
 * Tout ce qui concerne l'enregistrement des paiements.
 *
 * Deux sortes de paiement :
 *  - COMPLET (statut 'valide')  : montant versé = montant total dû, reste à payer = 0 ;
 *  - PARTIEL (statut 'partiel') : montant versé < montant total dû.
 * Les deux donnent accès au cours ; seul le paiement complet donne droit à l'attestation.
 */
class PaiementService
{
    /**
     * Enregistre un paiement direct au comptoir et envoie son e-mail de confirmation.
     * $montantVerse = null => paiement complet ; sinon paiement partiel de ce montant.
     */
    public function enregistrerAuComptoir(Inscription $inscription, ?float $montantVerse = null): ?Paiement
    {
        $paiement = $this->creerAuComptoir($inscription, $montantVerse);

        if ($paiement) {
            $this->envoyerEmail($paiement);
        }

        return $paiement;
    }

    /**
     * Crée le paiement comptoir dans une transaction englobante, sans envoyer l'e-mail.
     * $montantVerse = null => paiement complet.
     */
    public function creerAuComptoir(Inscription $inscription, ?float $montantVerse = null): ?Paiement
    {
        return $this->enregistrer($inscription, 'direct', null, montantVerse: $montantVerse);
    }

    /**
     * Crée le paiement d'une inscription (complet ou partiel), sans doublon pour une inscription.
     * Retourne null si l'inscription avait déjà un paiement.
     *
     * $montantVerse : null (ou >= au total) => paiement complet, statut 'valide' ;
     *                 inférieur au total    => paiement partiel, statut 'partiel'.
     */
    public function enregistrer(
        Inscription $inscription,
        string $mode,
        ?string $reference,
        ?string $operateurTransactionId = null,   // identifiant de l'opération chez PVit (Airtel Money ou Moov Money)
        ?string $operateurStatut = null,          // statut final renvoyé par PVit
        ?string $operateurResultat = null,        // message renvoyé par PVit
        ?float $montantVerse = null
    ): ?Paiement {
        return DB::transaction(function () use (
            $inscription,
            $mode,
            $reference,
            $operateurTransactionId,
            $operateurStatut,
            $operateurResultat,
            $montantVerse
        ) {
            $insc = Inscription::with(['classe.cours', 'user.role'])
                ->lockForUpdate()
                ->findOrFail($inscription->id);

            if ($insc->paiement()->exists()) {
                return null;
            }

            $cours = $insc->classe->cours;
            $total = (float) $this->montantDe($insc);

            // Pas de montant précisé, ou montant qui couvre tout : paiement complet
            $verse = ($montantVerse === null || $montantVerse >= $total) ? $total : $montantVerse;
            $statut = $verse >= $total ? Paiement::STATUT_VALIDE : Paiement::STATUT_PARTIEL;

            // Plus d'argent reçu que le prix (ex. remise accordée entre-temps) : à rembourser
            $operateurResultat = $this->signalerTropPercu((float) $montantVerse - $total, $reference, $operateurResultat);

            $paiement = Paiement::create([
                'montant' => $verse,
                'montant_total' => $total,
                'inscription_id' => $insc->id,
                'mode' => $mode,
                'statut' => $statut,
                'reference' => $reference,
                'operateur_transaction_id' => $operateurTransactionId,
                'operateur_statut' => $operateurStatut,
                'operateur_resultat' => $operateurResultat,
            ]);

            $moyen = $mode === 'direct'
                ? 'au comptoir'
                : 'via ' . (Paiement::MODES[$mode] ?? $mode);

            // Notification de la cloche : le message précise le reste à payer en cas de paiement partiel
            $message = $statut === Paiement::STATUT_VALIDE
                ? 'Paiement confirmé : « ' . $cours->titre . ' » (' . $insc->classe->nom . '), '
                    . $this->fcfa($verse) . ' ' . $moyen . '. Votre inscription est validée.'
                : 'Paiement partiel enregistré : « ' . $cours->titre . ' » (' . $insc->classe->nom . '), '
                    . $this->fcfa($verse) . ' ' . $moyen . '. Reste à payer : ' . $this->fcfa($total - $verse)
                    . '. Vous avez accès au cours ; l\'attestation sera disponible une fois la totalité réglée.';

            Notification::create([
                'user_id' => $insc->user_id,
                'message' => $message,
            ]);

            return $paiement;
        });
    }

    /**
     * L'administrateur modifie la somme versée d'un paiement (paiement partiel en général).
     *  - montant = total  => le paiement devient complet ('valide') ;
     *  - montant < total  => il reste (ou redevient) partiel.
     * Si l'inscription devient soldée et que la classe est déjà fermée, l'attestation est
     * générée et envoyée tout de suite (si le stagiaire y est éligible).
     *
     * Le montant doit être compris entre 1 et le montant total (vérifié par le contrôleur).
     */
    public function modifierMontantVerse(Paiement $paiement, float $nouveauMontant): Paiement
    {
        $resultat = DB::transaction(function () use ($paiement, $nouveauMontant) {
            $p = Paiement::with('inscription.classe.cours')->lockForUpdate()->findOrFail($paiement->id);

            $etaitSolde = $p->statut === Paiement::STATUT_VALIDE;
            $total = (float) $p->montant_total;
            $verse = min($nouveauMontant, $total);
            $statut = $verse >= $total ? Paiement::STATUT_VALIDE : Paiement::STATUT_PARTIEL;

            $p->update(['montant' => $verse, 'statut' => $statut]);

            $cours = $p->inscription->classe->cours;
            Notification::create([
                'user_id' => $p->inscription->user_id,
                'message' => $statut === Paiement::STATUT_VALIDE
                    ? 'Votre formation « ' . $cours->titre . ' » est maintenant entièrement payée ('
                        . $this->fcfa($verse) . '). Votre attestation de suivi de formation vous sera délivrée.'
                    : 'Votre paiement pour « ' . $cours->titre . ' » a été mis à jour : ' . $this->fcfa($verse)
                        . ' versés, reste à payer ' . $this->fcfa($total - $verse) . '.',
            ]);

            // [paiement à jour, vient-il de devenir soldé ?]
            return [$p, ! $etaitSolde && $statut === Paiement::STATUT_VALIDE];
        });

        [$paiementAJour, $devientSolde] = $resultat;

        if ($devientSolde) {
            $this->envoyerEmail($paiementAJour);
            $this->delivrerAttestationSiPossible($paiementAJour->inscription);
        }

        return $paiementAJour;
    }

    /**
     * Ajoute un versement en ligne à un paiement partiel (bouton « Payer le reste »).
     * Retourne null si l'inscription n'a pas de paiement partiel.
     */
    public function completerEnLigne(
        Inscription $inscription,
        float $montantVerse,
        string $reference,
        ?string $operateurTransactionId = null,
        ?string $operateurStatut = null,
        ?string $operateurResultat = null
    ): ?Paiement {
        return DB::transaction(function () use (
            $inscription,
            $montantVerse,
            $reference,
            $operateurTransactionId,
            $operateurStatut,
            $operateurResultat
        ) {
            $paiement = Paiement::with('inscription.classe.cours')
                ->where('inscription_id', $inscription->id)
                ->lockForUpdate()
                ->first();

            if (! $paiement || ! $paiement->estPartiel()) {
                return null;
            }

            $total = (float) $paiement->montant_total;
            $somme = (float) $paiement->montant + $montantVerse;
            $verse = min($somme, $total);
            $statut = $verse >= $total ? Paiement::STATUT_VALIDE : Paiement::STATUT_PARTIEL;

            // Plus d'argent reçu que le prix : à rembourser par l'administration
            $operateurResultat = $this->signalerTropPercu($somme - $total, $reference, $operateurResultat);

            $paiement->update([
                'montant' => $verse,
                'statut' => $statut,
                'mode' => 'mobile_money',
                'reference' => $reference,
                'operateur_transaction_id' => $operateurTransactionId,
                'operateur_statut' => $operateurStatut,
                'operateur_resultat' => $operateurResultat,
            ]);

            $titre = $paiement->inscription->classe->cours->titre;

            Notification::create([
                'user_id' => $paiement->inscription->user_id,
                'message' => $statut === Paiement::STATUT_VALIDE
                    ? 'Votre formation « ' . $titre . ' » est maintenant entièrement payée ('
                        . $this->fcfa($verse) . ').'
                    : 'Versement reçu pour « ' . $titre . ' ». Reste à payer : '
                        . $this->fcfa($total - $verse) . '.',
            ]);

            return $paiement;
        });
    }

    // Après un versement complémentaire : e-mail, puis attestation si tout est réglé
    public function apresComplement(Paiement $paiement): void
    {
        $this->envoyerEmail($paiement);

        if ($paiement->statut === Paiement::STATUT_VALIDE) {
            $this->delivrerAttestationSiPossible($paiement->inscription);
        }
    }

    /**
     * Envoie l'e-mail de confirmation du paiement (complet ou partiel).
     */
    public function envoyerEmail(Paiement $paiement): void
    {
        try {
            $paiement->inscription
                ->user
                ->notify(new PaiementConfirme($paiement));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Montant total dû pour une inscription existante.
     */
    public function montantDe(Inscription $inscription)
    {
        $inscription->loadMissing('classe.cours', 'classe.session', 'user.role');

        // Inscription faite via une entreprise (classe de session) : tarif entreprise
        // (avec la promotion du cours, mais jamais de remise individuelle)
        if ($inscription->via_entreprise_id) {
            return $inscription->classe->cours->prixAvecPromo('entreprise', $inscription->promo_pourcentage ?? 0);
        }

        // Inscription personnelle : la remise accordée à CETTE inscription s'ajoute à la promotion du cours
        return $this->montantPour($inscription->classe, $inscription->user, $inscription->remise_pourcentage, $inscription->promo_pourcentage ?? 0);
    }

    /**
     * Montant total dû par $user pour $classe, AVANT que l'inscription existe
     * (même règle que montantDe) : tarif entreprise pour un compte entreprise ou une
     * classe de session, tarif particulier sinon.
     *
     * Calcul en deux temps, toujours dans cet ordre :
     *   1. la PROMOTION du cours, si elle est en cours (pourcentage sur le prix du catalogue) ;
     *   2. la REMISE de l'inscription ($remise, en %), appliquée sur le prix déjà promotionnel
     *      (les deux se cumulent). Jamais de remise sur une classe de session : l'entreprise
     *      est facturée au tarif entreprise.
     */
    public function montantPour(Classe $classe, User $user, ?int $remise = null, ?int $promo = null): float
    {
        $classe->loadMissing('cours');
        $user->loadMissing('role');

        $tarifEntreprise = $user->role?->nom === 'entreprise' || $classe->session_id;
        // $promo : promotion figée sur l'inscription (0 = aucune) ; null = promotion en cours aujourd'hui
        $prix = $classe->cours->prixAvecPromo($tarifEntreprise ? 'entreprise' : 'particulier', $promo);

        return $classe->session_id ? $prix : Tarification::appliquer($prix, $remise);
    }

        /**
     * Contrôle (sans rien modifier) d'un changement de remise sur une inscription EXISTANTE.
     * Rend le message d'erreur à afficher, ou null si le changement est possible :
     *   - aucun paiement : possible (la remise jouera à l'encaissement) ;
     *   - payée en totalité : refusée (il faudrait rembourser la différence) ;
     *   - paiement partiel : possible si le nouveau prix reste SUPÉRIEUR à ce qui est déjà versé.
     */
    public function erreurRemise(Inscription $inscription, ?int $remise): ?string
    {
        // Classe d'entreprise (session) : facturée à l'entreprise au tarif entreprise, jamais de remise individuelle
        $inscription->loadMissing('classe', 'paiement');
        if ($inscription->via_entreprise_id || $inscription->classe?->estDeSession()) {
            return "Classe d'entreprise : la formation est réglée par l'entreprise, pas de remise individuelle.";
        }

        // Paiement Mobile Money en cours : le stagiaire est en train de payer l'ANCIEN prix, changer la remise
        // maintenant créerait un trop-perçu. Au-delà de 30 minutes, une demande sans réponse ne bloque plus.
        $paiementEnCours = PvitTransaction::where('inscription_id', $inscription->id)
            ->where('status', PvitTransaction::PENDING)
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();

        if ($paiementEnCours) {
            return 'Un paiement Mobile Money est en cours pour cette inscription : attendez sa confirmation avant de modifier la remise.';
        }

        $paiement = $inscription->paiement;

        // Rien n'est payé : aucune contrainte
        if (! $paiement) {
            return null;
        }

        // Soldée : on ne touche plus au prix (sinon il faudrait rembourser ou réclamer la différence)
        if ($paiement->statut === Paiement::STATUT_VALIDE) {
            return 'Inscription payée en totalité : la remise ne peut plus être modifiée (il faudrait rembourser la différence).';
        }

        // Paiement partiel : le nouveau prix doit rester supérieur au montant déjà versé
        $nouveauTotal = $this->totalAvecRemise($inscription, $remise);
        $verse = (float) $paiement->montant;

        if ($nouveauTotal <= $verse) {
            return 'Avec cette remise, le prix (' . number_format($nouveauTotal, 0, ',', ' ') . ' fcfa) ne dépasserait plus '
                . 'le montant déjà versé (' . number_format($verse, 0, ',', ' ') . ' fcfa) : choisissez une remise plus faible.';
        }

        return null;
    }

    /**
     * Enregistre la remise sur l'inscription et, s'il existe un paiement partiel, recalcule son total
     * (le reste à payer baisse d'autant). À appeler APRÈS erreurRemise().
     */
    public function appliquerRemise(Inscription $inscription, ?int $remise, ?string $motif): void
    {
        // Transaction : la remise et le total du paiement changent ensemble, ou pas du tout
        DB::transaction(function () use ($inscription, $remise, $motif) {
            // Le nouveau total se calcule AVANT de changer la remise stockée (il part de l'ancienne)
            $nouveauTotal = $inscription->paiement ? $this->totalAvecRemise($inscription, $remise) : null;

            $inscription->update([
                'remise_pourcentage' => $remise,
                'remise_motif' => $remise ? $motif : null,   // pas de remise = pas de motif
            ]);

            // Paiement partiel : le montant versé ne change pas, seul le total (donc le reste) change
            if ($nouveauTotal !== null) {
                $inscription->paiement->update(['montant_total' => $nouveauTotal]);
            }
        });
    }

    /**
     * Remise appliquée à PLUSIEURS inscriptions d'un coup (gestion des inscriptions et gestion des classes).
     * Chaque inscription est contrôlée séparément avec erreurRemise() : celles qui passent reçoivent la remise,
     * les autres sont ignorées avec leur motif (payée en totalité, classe d'entreprise, prix inférieur au versé…).
     * $remise null = retirer la remise.
     *
     * Rend ['appliquees' => nombre, 'inchangees' => nombre, 'ignorees' => ['Nom : motif', ...]].
     */
    public function appliquerRemiseGroupee(iterable $inscriptions, ?int $remise, ?string $motif): array
    {
        $motif = $remise ? ($motif ?: null) : null;   // pas de remise = pas de motif
        $resultat = ['appliquees' => 0, 'inchangees' => 0, 'ignorees' => []];

        foreach ($inscriptions as $inscription) {
            $inscription->loadMissing('user', 'classe', 'paiement');
            $nom = $inscription->user?->name ?? 'Compte supprimé';

            // Déjà exactement cette remise (et ce motif) : rien à faire, pas une erreur
            if ((int) $inscription->remise_pourcentage === (int) $remise && $inscription->remise_motif === $motif) {
                $resultat['inchangees']++;
                continue;
            }

            if ($erreur = $this->erreurRemise($inscription, $remise)) {
                $resultat['ignorees'][] = $nom . ' : ' . $erreur;
                continue;
            }

            $this->appliquerRemise($inscription, $remise, $motif);
            $resultat['appliquees']++;
        }

        return $resultat;
    }

    /**
     * Messages flash (succès / erreur) du résultat de appliquerRemiseGroupee(), communs aux deux pages.
     * Rend ['success' => ?string, 'error' => ?string].
     */
    public function messagesRemiseGroupee(array $resultat, ?int $remise): array
    {
        $action = $remise ? "remise de {$remise} % appliquée" : 'remise retirée';

        $succes = $resultat['appliquees'] > 0
            ? ucfirst($action) . ' à ' . $resultat['appliquees'] . ' inscription(s).'
            : null;
        if ($resultat['inchangees'] > 0) {
            $succes = trim(($succes ?? '') . ' ' . $resultat['inchangees'] . ' inscription(s) avaient déjà cette remise.');
        }

        $erreur = $resultat['ignorees']
            ? count($resultat['ignorees']) . ' inscription(s) ignorée(s) — ' . implode(' ; ', $resultat['ignorees'])
            : null;

        return ['success' => $succes, 'error' => $erreur];
    }

    // Nouveau total d'une inscription qui a un paiement : prix figé avant remise, puis nouvelle remise
    private function totalAvecRemise(Inscription $inscription, ?int $remise): float
    {
        $base = Tarification::avantRemise((float) $inscription->paiement->montant_total, $inscription->remise_pourcentage);

        return Tarification::appliquer($base, $remise);
    }

    /**
     * Minimum à verser pour un paiement partiel EN LIGNE : la moitié du prix (arrondie au franc supérieur).
     */
    public function minimumPartielEnLigne(float $total): float
    {
        return (float) ceil($total / 2);
    }

    /**
     * Après qu'une inscription est devenue soldée : si la classe est déjà fermée et que le stagiaire
     * est éligible (présence suffisante), on génère et envoie son attestation.
     * Hors transaction : un souci d'e-mail ou de PDF ne doit pas annuler le paiement.
     */
    private function delivrerAttestationSiPossible(Inscription $inscription): void
    {
        $inscription->loadMissing('classe');

        if (! $inscription->attestation_eligible || ! $inscription->classe->estFermee()) {
            return;
        }

        try {
            $service = app(AttestationService::class);
            $service->envoyer($service->generer($inscription));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Trop-perçu : trace dans le journal ET dans le paiement (colonne operateur_resultat), pour remboursement.
     * Rend le message de l'opérateur, complété s'il y a un trop-perçu.
     */
    private function signalerTropPercu(float $tropPercu, ?string $reference, ?string $message): ?string
    {
        if ($tropPercu <= 0) {
            return $message;
        }

        logger()->error('Trop-perçu sur un paiement.', ['reference' => $reference, 'trop_percu' => $tropPercu]);

        return trim($message . ' [Trop-perçu à rembourser : ' . $this->fcfa($tropPercu) . ']');
    }

    // 25000 -> "25 000 fcfa"
    private function fcfa($montant): string
    {
        return number_format((float) $montant, 0, ',', ' ') . ' fcfa';
    }
}
