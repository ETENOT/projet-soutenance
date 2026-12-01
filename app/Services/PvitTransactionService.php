<?php

namespace App\Services;

use App\Models\Paiement;
use App\Models\PvitTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Si PVit confirme le succès, crée ou complète le Paiement de l'inscription
class PvitTransactionService
{
    public function synchroniser(PvitTransaction $transaction): PvitTransaction
    {
        if ($transaction->status !== PvitTransaction::PENDING) {
            return $transaction;
        }

        $etat = app(PvitStatusService::class)->checkStatus($transaction);

        if (! $etat || ! in_array($etat['status'], [PvitTransaction::SUCCESS, PvitTransaction::FAILED], true)) {
            return $transaction->fresh();
        }

        // Somme confirmée inférieure à la somme demandée : on ne valide rien
        if ($etat['status'] === PvitTransaction::SUCCESS
            && $etat['amount'] !== null && $etat['amount'] < $transaction->amount) {
            Log::error('PVit amount mismatch.', ['reference' => $transaction->reference]);

            return $transaction->fresh();
        }

        $paiementService = app(PaiementService::class);

        // Verrou : la page d'attente et la notification peuvent arriver en même temps
        $paiement = DB::transaction(function () use ($transaction, $etat, $paiementService) {
            $t = PvitTransaction::whereKey($transaction->id)->lockForUpdate()->first();

            if (! $t || $t->status !== PvitTransaction::PENDING) {
                return null;
            }

            $t->update(['status' => $etat['status'], 'message' => $etat['message']]);

            if ($etat['status'] !== PvitTransaction::SUCCESS || ! $t->inscription) {
                return null;
            }

            $montant = (float) ($t->payment_amount ?? $t->amount);

            if ($t->inscription->paiement()->exists()) {
                // Paiement partiel déjà enregistré : on ajoute le reste
                $paiement = $paiementService->completerEnLigne(
                    $t->inscription,
                    $montant,
                    $t->reference,
                    $t->pvit_transaction_id,
                    $etat['status'],
                    $etat['message']
                );
            } else {
                // Premier paiement (somme inférieure au prix -> paiement partiel)
                $paiement = $paiementService->enregistrer(
                    $t->inscription,
                    'mobile_money',
                    $t->reference,
                    $t->pvit_transaction_id,
                    $etat['status'],
                    $etat['message'],
                    $montant
                );
            }

            if (! $paiement) {
                // Argent encaissé alors que tout était déjà payé : à régulariser
                Log::error('PVit payment received for an enrolment that is already paid.', [
                    'reference' => $t->reference,
                ]);
            }

            return $paiement;
        });

        // E-mail hors transaction : un souci d'envoi n'annule pas le paiement
        if ($paiement instanceof Paiement) {
            $paiement->wasRecentlyCreated
                ? $paiementService->envoyerEmail($paiement)
                : $paiementService->apresComplement($paiement);
        }

        return $transaction->fresh();
    }
}