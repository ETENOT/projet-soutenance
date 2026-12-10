<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Notification;
use App\Models\Paiement;
use App\Services\PaiementService;
use App\Notifications\InscriptionEnregistree;
use App\Http\Controllers\Concerns\ChoixPaiementAdmin;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use App\Models\PvitTransaction;
use App\Services\PvitPaymentService;
use App\Services\PvitTransactionService;
use Illuminate\Support\Str;

class PaiementController extends Controller
{
    // Fenêtre « Mode de paiement » de l'admin (encaissement complet ou partiel)
    use ChoixPaiementAdmin;

    /**
     * Affiche la page de choix du mode de paiement.
     *
     * IMPORTANT :
     * À ce stade, aucune inscription n'est encore créée.
     * L'utilisateur peut donc cliquer sur "Annuler" sans laisser
     * d'inscription, de paiement ou de notification.
     */
    public function choix(Classe $classe)
    {
        $user = Auth::user();

        // Vérifie si l'utilisateur est déjà inscrit à cette classe.
        if ($classe->inscriptions()
            ->where('user_id', $user->id)
            ->exists()) {

            return redirect()->route('cours.mes')
                ->with('error', 'Vous êtes déjà inscrit à cette classe.');
        }

        // Inscriptions closes : la date de début est atteinte (ou la classe est fermée).
        if (! $classe->inscriptionsOuvertes()) {
            return redirect()->route('cours.show', $classe->cours)
                ->with('error', $classe->motifInscriptionsFermees());
        }

        // Vérifie la capacité actuelle de la classe.
        if ($classe->inscriptions()->count() >= $classe->capacite_max) {
            return redirect()->route('cours.show', $classe->cours)
                ->with('error', 'Cette classe est déjà complète.');
        }

        if ($classe->estDeSession()) return back()->with('error', 'Cette classe est réservée à une entreprise.');

        $classe->load('cours');

        $service = app(PaiementService::class);
        $montant = $service->montantPour($classe, $user);

        return view('paiements.choix', [
            'classe' => $classe,
            'montant' => $montant,
            // Paiement partiel en ligne : au moins la moitié du prix
            'minimumPartiel' => $service->minimumPartielEnLigne((float) $montant),
        ]);
    }

    /**
     * Paiement en espèces.
     *
     * L'inscription est créée uniquement lorsque l'utilisateur
     * choisit réellement le paiement en espèces.
     */
        public function especes(Classe $classe)
    {
        $user = Auth::user();

        // Classe réservée à une entreprise : refus avant toute création
        if ($classe->estDeSession()) {
            return back()->with('error', 'Cette classe est réservée à une entreprise.');
        }

        $inscription = DB::transaction(function () use ($classe, $user) {

            // Verrouillage de la classe pour éviter deux inscriptions
            // simultanées qui dépasseraient la capacité.
            $classeVerrouillee = Classe::where('id', $classe->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Vérifie si l'utilisateur est déjà inscrit.
            if ($classeVerrouillee->inscriptions()
                ->where('user_id', $user->id)
                ->exists()) {

                return null;
            }

            // Inscriptions closes (revérifié sous verrou, la date a pu passer entre-temps).
            if (! $classeVerrouillee->inscriptionsOuvertes()) {
                return 'fermee';
            }

            // Vérifie la capacité.
            if ($classeVerrouillee->inscriptions()->count()
                >= $classeVerrouillee->capacite_max) {

                return false;
            }

            // Création de l'inscription.
            $inscription = Inscription::create([
                'user_id' => $user->id,
                'classe_id' => $classeVerrouillee->id,
                'date_inscription' => now(),
            ]);

            // Notification interne d'inscription.
            Notification::create([
                'user_id' => $user->id,
                'message' => 'Inscription enregistrée : « '
                    . $classeVerrouillee->cours->titre
                    . ' », début le '
                    . $classeVerrouillee->date_debut->format('d/m/Y')
                    . '. Paiement en attente de confirmation par l’administration.',
            ]);

            return $inscription;
        });

        if ($inscription === null) {
            return back()->with(
                'error',
                'Vous êtes déjà inscrit à cette classe.'
            );
        }

        if ($inscription === 'fermee') {
            return back()->with('error', $classe->motifInscriptionsFermees());
        }

        if ($inscription === false) {
            return back()->with(
                'error',
                'Cette classe est déjà complète.'
            );
        }

        // Email d'inscription envoyé seulement après le choix
        // du paiement en espèces.
        try {
            $user->notify(
                new InscriptionEnregistree($classe)
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()
            ->route('paiements.statut_paiement')
            ->with(
                'success',
                'Votre inscription est enregistrée. Vous pouvez maintenant régler les frais auprès de l’administration.'
            );
    }

    /**
     * Page de paiement en ligne d'une inscription.
     */
    public function create(Inscription $inscription)
    {
        abort_unless(
            $inscription->user_id === Auth::id(),
            403
        );

        if ($inscription->paiement()->exists()) {
            return redirect()
                ->route('cours.mes')
                ->with(
                    'error',
                    'Cette inscription est déjà payée.'
                );
        }

        $inscription->load('classe.cours');

        $service = app(PaiementService::class);
        $montant = $service->montantDe($inscription);

        return view('paiements.create', [
            'inscription' => $inscription,
            'montant' => $montant,
            // Paiement partiel en ligne : au moins la moitié du prix
            'minimumPartiel' => $service->minimumPartielEnLigne((float) $montant),
        ]);
    }

    /**
     * Paiement en ligne depuis la page « Choix du paiement » (l'inscription n'existe pas encore).
     *
     * Avant la demande de paiement Mobile Money (PVit), le particulier choisit :
     *  - « Payer totalement »    : le montant demandé est le prix complet ;
     *  - « Payer partiellement » : il saisit la somme à payer, qui doit valoir AU MOINS la moitié
     *                               du prix (sinon erreur) ; son inscription sera « paiement partiel ».
     *
     * Il indique aussi son numéro Mobile Money (Airtel ou Moov) : la demande de paiement arrive sur ce téléphone.
     *
     * Le choix est vérifié AVANT de créer l'inscription : une erreur ne laisse aucune inscription.
     * Aucun Paiement local n'est créé avant la confirmation de PVit (voir PvitTransactionService).
     */
    public function payer(Request $request, Classe $classe)
    {
        $user = Auth::user();
        $service = app(PaiementService::class);

        // Somme à demander (prix complet ou partiel), après vérification de la règle de la moitié
        $montant = $this->montantEnLigneDemande($request, (float) $service->montantPour($classe, $user));

        // Numéro Mobile Money (Airtel ou Moov) à débiter (vérifié avant de créer l'inscription)
        $numero = $this->numeroMobileDemande($request);

        if ($classe->estDeSession()) {
            return back()->with('error', 'Cette classe est réservée à une entreprise.');
        }

        /*
         * Création de l'inscription dans une transaction.
         */
        $inscription = DB::transaction(function () use ($classe, $user) {

            $classeVerrouillee = Classe::where('id', $classe->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Si l'utilisateur est déjà inscrit, on réutilise
            // son inscription.
            $existante = $classeVerrouillee->inscriptions()
                ->where('user_id', $user->id)
                ->first();

            if ($existante) {
                return $existante;
            }

            // Nouvelle inscription refusée si la date de début est atteinte.
            if (! $classeVerrouillee->inscriptionsOuvertes()) {
                return 'fermee';
            }

            // Vérification de la capacité.
            if ($classeVerrouillee->inscriptions()->count()
                >= $classeVerrouillee->capacite_max) {

                return false;
            }

            return Inscription::create([
                'user_id' => $user->id,
                'classe_id' => $classeVerrouillee->id,
                'date_inscription' => now(),
            ]);
        });

        if ($inscription === 'fermee') {
            return redirect()->route('cours.show', $classe->cours_id)
                ->with('error', $classe->motifInscriptionsFermees());
        }

        if ($inscription === false) {
            return back()->with(
                'error',
                'Cette classe est déjà complète.'
            );
        }

        // Inscription déjà réglée (complètement ou partiellement) : rien à payer en ligne ici
        if ($inscription->paiement()->exists()) {
            return redirect()->route('paiements.statut_paiement')
                ->with('error', 'Un paiement est déjà enregistré pour cette inscription.');
        }

        $inscription->load('classe.cours');

        /*
         * Maintenant que l'inscription existe réellement,
         * on enregistre la notification et on envoie l'email
         * (seulement si elle vient d'être créée).
         */
        if ($inscription->wasRecentlyCreated) {
            $this->notifierNouvelleInscription($inscription);
        }

        return $this->lancerPaiementMobile($inscription, $montant, $numero);
    }

    /**
     * Paiement en ligne d'une inscription qui existe déjà (page « Statut de mes paiements » →
     * « Payer en ligne »). Même choix total / partiel que payer().
     */
    public function payerInscription(Request $request, Inscription $inscription)
    {
        abort_unless($inscription->user_id === Auth::id(), 403);

        if ($inscription->paiement()->exists()) {
            return redirect()->route('paiements.statut_paiement')
                ->with('error', 'Un paiement est déjà enregistré pour cette inscription.');
        }

        $montant = $this->montantEnLigneDemande(
            $request,
            (float) app(PaiementService::class)->montantDe($inscription)
        );
        $numero = $this->numeroMobileDemande($request);

        $inscription->load('classe.cours');

        return $this->lancerPaiementMobile($inscription, $montant, $numero);
    }

    /**
     * « Payer le reste » : la totalité du reste à payer, en une seule fois.
     * La somme est calculée ici, le client ne peut pas la modifier.
     */
    public function payerReste(Request $request, Inscription $inscription)
    {
        abort_unless($inscription->user_id === Auth::id(), 403);

        $paiement = $inscription->paiement()->first();

        if (! $paiement?->estPartiel()) {
            return redirect()->route('paiements.statut_paiement')
                ->with('error', 'Il n\'y a rien à payer pour cette inscription.');
        }

        $numero = $this->numeroMobileDemande($request);

        $inscription->load('classe.cours');

        return $this->lancerPaiementMobile($inscription, (float) $paiement->reste_a_payer, $numero);
    }

    /**
     * Valide le choix « Payer totalement / Payer partiellement » du particulier et retourne
     * la somme à demander via PVit (Airtel Money ou Moov Money).
     * Paiement partiel : au moins la moitié du prix, et pas plus que le prix.
     * Une somme égale au prix est simplement un paiement complet.
     */
    private function montantEnLigneDemande(Request $request, float $total): float
    {
        $minimum = app(PaiementService::class)->minimumPartielEnLigne($total);

        $data = $request->validate([
            'type_paiement' => ['required', 'in:total,partiel'],
            'montant_partiel' => [
                'nullable',
                'required_if:type_paiement,partiel',
                'numeric',
                'min:1',
                'max:' . \App\Support\Tarification::MONTANT_MAX_FCFA,
            ],
        ], [
            'type_paiement.required' => 'Choisissez de payer totalement ou partiellement.',
            'type_paiement.in' => 'Choisissez de payer totalement ou partiellement.',
            'montant_partiel.required_if' => 'Indiquez la somme que vous souhaitez payer.',
            'montant_partiel.numeric' => 'La somme à payer doit être un nombre.',
            'montant_partiel.min' => 'La somme à payer doit être d’au moins 1 FCFA.',
            'montant_partiel.max' => 'La somme à payer ne peut pas dépasser 99 999 999 FCFA.',
        ]);

        if ($data['type_paiement'] === 'total') {
            return $total;
        }

        $montant = (float) $data['montant_partiel'];

        // Règle : un paiement partiel vaut au moins la moitié du prix de la formation
        if ($montant < $minimum) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'montant_partiel' => 'Vous devez payer au moins la moitié de la formation, soit '
                    . number_format($minimum, 0, ',', ' ') . ' fcfa.',
            ]);
        }

        if ($montant > $total) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'montant_partiel' => 'La somme ne peut pas dépasser le prix de la formation ('
                    . number_format($total, 0, ',', ' ') . ' fcfa).',
            ]);
        }

        return $montant;
    }

    // Numéro Mobile Money saisi, au format local (074123456)
    private function numeroMobileDemande(Request $request): string
    {
        $request->validate([
            'numero_mobile' => ['required', 'string', 'max:20'],
            'operateur' => ['nullable', 'in:AIRTEL_MONEY,MOOV_MONEY'],
        ], [
            'numero_mobile.required' => 'Indiquez votre numéro Mobile Money.',
            'operateur.in' => 'Choisissez Airtel Money ou Moov Money.',
        ]);

        $pvit = app(PvitPaymentService::class);
        $numero = $pvit->normaliserNumero($request->input('numero_mobile'));

        if (! $numero) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_mobile' => 'Numéro non pris en charge : saisissez un numéro Airtel (074, 076, 077) ou Moov (060, 062, 065, 066).',
            ]);
        }

        // Le numéro doit correspondre à la tuile choisie
        $operateur = $request->input('operateur');

        if ($operateur && $operateur !== $pvit->operateurDuNumero($numero)) {
            $nom = $operateur === 'MOOV_MONEY' ? 'Moov Money' : 'Airtel Money';

            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_mobile' => "Ce numéro n'est pas un numéro $nom.",
            ]);
        }

        return $numero;
    }

    // Envoie la demande à PVit puis affiche la page d'attente
    private function lancerPaiementMobile(Inscription $inscription, float $montant, string $numero)
    {
        $pvit = app(PvitPaymentService::class);

        if (! $pvit->estConfigure()) {
            return redirect()->route('paiements.statut_paiement')->with(
                'error',
                'Le paiement en ligne n\'est pas encore configuré. Votre inscription est enregistrée : '
                . 'vous pouvez la régler auprès de l\'administration.'
            );
        }

        // Demande récente encore en cours : on y renvoie (évite un double débit)
        if ($enCours = $this->demandeEnCours($inscription)) {
            return redirect()->route('paiements.attente', $enCours);
        }

        // Le franc CFA n'a pas de centimes
        $montant = (int) round($montant);

        // Test local : petit montant envoyé à PVit, vrai montant enregistré
        $montantEnvoye = app()->environment('local') && (int) config('pvit.test_amount') > 0
            ? (int) config('pvit.test_amount')
            : $montant;

        try {
            $transaction = $pvit->createPayment(
                $montantEnvoye,
                $numero,
                $pvit->operateurDuNumero($numero),
                'Inscr ' . $inscription->id,   // 15 caractères maximum
                trim(substr(preg_replace('/[^A-Za-z0-9 ]+/', ' ', Str::ascii($inscription->classe->cours->titre)), 0, 15)) ?: 'Formation',
                $inscription,
                $montant
            );
        } catch (RuntimeException $e) {
            report($e);

            // Réponse incertaine : la demande est peut-être partie
            if ($enCours = $this->demandeEnCours($inscription)) {
                return redirect()->route('paiements.attente', $enCours);
            }

            return redirect()->route('paiements.statut_paiement')->with(
                'error',
                'La demande de paiement n\'a pas pu être envoyée. Vérifiez votre numéro puis réessayez.'
            );
        }

        return redirect()->route('paiements.attente', $transaction);
    }

    private function demandeEnCours(Inscription $inscription): ?PvitTransaction
    {
        return PvitTransaction::where('inscription_id', $inscription->id)
            ->where('status', PvitTransaction::PENDING)
            ->where('created_at', '>=', now()->subMinutes(3))
            ->latest('id')
            ->first();
    }

    public function attente(PvitTransaction $transaction)
    {
        $this->autoriserTransaction($transaction);
        $transaction->load('inscription.classe.cours');

        return view('paiements.attente', ['transaction' => $transaction]);
    }

    // Appelé en AJAX par la page d'attente
    public function statut(PvitTransaction $transaction)
    {
        $this->autoriserTransaction($transaction);

        $transaction = app(PvitTransactionService::class)->synchroniser($transaction);

        if ($transaction->status === PvitTransaction::SUCCESS) {
            $paiement = $transaction->inscription->paiement()->first();

            session()->flash('success', $paiement?->estPartiel()
                ? 'Paiement partiel confirmé : vous avez accès au cours. Reste à payer : '
                    . number_format($paiement->reste_a_payer, 0, ',', ' ') . ' fcfa.'
                : 'Paiement confirmé. Votre inscription est validée.');

            return response()->json([
                'statut' => 'reussie',
                'redirection' => $paiement?->estPartiel() ? route('paiements.statut_paiement') : route('cours.mes'),
            ]);
        }

        if ($transaction->status === PvitTransaction::FAILED) {
            return response()->json([
                'statut' => 'echouee',
                'message' => 'Le paiement a été refusé ou annulé. Votre inscription reste enregistrée : '
                    . 'vous pouvez réessayer ou la régler auprès de l\'administration.',
            ]);
        }

        return response()->json(['statut' => 'en_attente']);
    }

    private function autoriserTransaction(PvitTransaction $transaction): void
    {
        abort_unless($transaction->inscription?->user_id === Auth::id(), 403);
    }

    /**
     * Enregistre le paiement direct au comptoir. Réservé à l'administrateur.
     * Fenêtre « Mode de paiement » : paiement reçu (complet) ou paiement partiel (somme saisie).
     * C'est aussi ici qu'une inscription « en espèces » restée en attente devient partielle ou payée.
     */
    public function store(Request $request, Inscription $inscription)
    {
        $service = app(PaiementService::class);
        $montantPartiel = $this->montantPartielDemande($request);

        $inscription->loadMissing('user');
        if ($erreur = $this->erreurMontantPartiel($montantPartiel, (float) $service->montantDe($inscription), $inscription->user->name)) {
            return back()->with('error', $erreur);
        }

        $paiement = $service->enregistrerAuComptoir($inscription, $montantPartiel);

        if (! $paiement) {
            return back()->with(
                'error',
                'Un paiement est déjà enregistré pour cette inscription : modifiez sa somme versée.'
            );
        }

        return back()->with(
            'success',
            $paiement->estPartiel()
                ? 'Paiement partiel enregistré ('
                    . number_format($paiement->montant, 0, ',', ' ') . ' fcfa versés, reste '
                    . number_format($paiement->reste_a_payer, 0, ',', ' ') . ' fcfa).'
                : 'Paiement enregistré : l’inscription est maintenant payée.'
        );
    }

    /**
     * L'administrateur modifie la somme versée d'un paiement (« comme bon lui semble ») :
     * entre 1 fcfa et le montant total. Si la somme atteint le total, le paiement devient complet
     * (et l'attestation est délivrée si la classe est déjà fermée et le stagiaire éligible).
     */
    public function update(Request $request, Paiement $paiement)
    {
        $data = $request->validate([
            'montant' => ['required', 'numeric', 'min:1', 'max:' . (float) $paiement->montant_total],
        ], [
            'montant.required' => 'Indiquez la somme versée.',
            'montant.numeric' => 'La somme versée doit être un nombre.',
            'montant.min' => 'La somme versée doit être d\'au moins 1 fcfa.',
            'montant.max' => 'La somme versée ne peut pas dépasser le prix de la formation ('
                . number_format($paiement->montant_total, 0, ',', ' ') . ' fcfa).',
        ]);

        $paiement = app(PaiementService::class)->modifierMontantVerse($paiement, (float) $data['montant']);

        return back()->with(
            'success',
            $paiement->estPartiel()
                ? 'Somme versée mise à jour : ' . number_format($paiement->montant, 0, ',', ' ')
                    . ' fcfa, reste à payer ' . number_format($paiement->reste_a_payer, 0, ',', ' ') . ' fcfa.'
                : 'La formation est maintenant entièrement payée.'
        );
    }

    // Reçu à l'écran (imprimable)
    public function recu(Paiement $paiement)
    {
        $this->autoriserRecu($paiement);
        $paiement->load('inscription.user', 'inscription.classe.cours');
        return view('paiements.recu', ['paiement' => $paiement, 'pdf' => false]);
    }

    // Reçu en PDF (téléchargement)
    public function telechargerRecu(Paiement $paiement)
    {
        $this->autoriserRecu($paiement);
        $paiement->load('inscription.user', 'inscription.classe.cours');
        return Pdf::loadView('paiements.recu', ['paiement' => $paiement, 'pdf' => true])        
            ->download('recu-' . $paiement->numero_recu . '.pdf');
    }

    // Seuls le stagiaire concerné et l'admin peuvent voir un reçu
    private function autoriserRecu(Paiement $paiement): void
    {
        $user = Auth::user();
        $estAdmin = $user->estAdmin();
        abort_unless($estAdmin || $paiement->inscription->user_id === $user->id, 403);
        // Reçu disponible pour un paiement complet ou partiel (il indique alors le reste à payer)
        abort_unless(in_array($paiement->statut, Paiement::STATUTS_ACCES, true), 404);
    }

    /**
     * Notification + email d'une nouvelle inscription.
     */
    private function notifierNouvelleInscription(
        Inscription $inscription
    ): void {

        $inscription->loadMissing(
            'classe.cours',
            'user'
        );

        $user = $inscription->user;
        $classe = $inscription->classe;

        Notification::create([
            'user_id' => $user->id,
            'message' => 'Inscription enregistrée : « '
                . $classe->cours->titre
                . ' », début le '
                . $classe->date_debut->format('d/m/Y')
                . '. Paiement en attente de confirmation.',
        ]);

        try {
            $user->notify(
                new InscriptionEnregistree($classe)
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

}