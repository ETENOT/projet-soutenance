<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Cours;
use App\Models\Inscription;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\InscriptionEnregistree;
use App\Services\PaiementService;
use App\Http\Controllers\Concerns\ChoixPaiementAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\Tarification;

/**
 * Gestion des inscriptions (administrateur) : liste filtrable, création, fiche, modification, suppression.
 *
 * Statut de paiement d'une inscription (voir Inscription::statutPaiement()) :
 *  - "payé"             : paiement reçu en totalité (statut "valide", reste à payer = 0) ;
 *  - "paiement partiel" : une partie seulement est versée (statut "partiel") ;
 *  - "en attente"       : aucun paiement enregistré.
 * Les inscriptions saisies par l'administration sont réglées au comptoir, en totalité ou en partie.
 */
class AdminInscriptionController extends Controller
{
    // Fenêtre « Mode de paiement » : paiement reçu ou partiel
    use ChoixPaiementAdmin;

    // Valeurs acceptées par le filtre "statut du paiement" (tout le reste est ignoré)
    private const STATUTS_PAIEMENT = ['en_attente', 'partiel', 'paye'];

    // Seuls les particuliers peuvent être inscrits à une classe (jamais un compte entreprise)
    private const ROLES_INSCRIPTIBLES = ['particulier'];

    /**
     * Liste des inscriptions : TOUJOURS du plus récent au plus ancien, quels que soient les filtres.
     */
    public function index(Request $request, PaiementService $paiementService)
    {
        $request->validate([
            'cours' => ['nullable', 'integer', 'exists:cours,id'],
            'classe' => ['nullable', 'integer', 'exists:classes,id'],
            'date_du' => ['nullable', 'date'],
            'date_au' => array_filter([
                'nullable', 'date',
                $request->filled('date_du') ? 'after_or_equal:date_du' : null,
            ]),
        ], [
            'cours.exists' => 'Ce cours n\'existe pas.',
            'classe.exists' => 'Cette classe n\'existe pas.',
            'date_du.date' => 'La date de début de période est invalide.',
            'date_au.date' => 'La date de fin de période est invalide.',
            'date_au.after_or_equal' => 'La date de fin de période doit être postérieure ou égale à la date de début.',
        ]);

        $query = Inscription::with(['user.role', 'classe.cours', 'paiement']);

        // --- Recherche par nom ou e-mail de l'utilisateur inscrit ---
        if ($recherche = trim((string) $request->input('q'))) {
            $query->whereHas('user', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$recherche}%")
                ->orWhere('email', 'like', "%{$recherche}%")));
        }

        // --- Filtre par cours (via la classe) ---
        if ($request->filled('cours')) {
            $query->whereHas('classe', fn ($q) => $q->where('cours_id', $request->integer('cours')));
        }

        // --- Filtre par classe ---
        if ($request->filled('classe')) {
            $query->where('classe_id', $request->integer('classe'));
        }

        // --- Filtre par date d'inscription ---
        if ($request->filled('date_du')) {
            $query->whereDate('date_inscription', '>=', $request->input('date_du'));
        }
        if ($request->filled('date_au')) {
            $query->whereDate('date_inscription', '<=', $request->input('date_au'));
        }

        // --- Filtre par statut du paiement (tout cocher = pas de filtre) ---
        $statuts = array_values(array_intersect((array) $request->input('statut_paiement', []), self::STATUTS_PAIEMENT));
        if (count($statuts) > 0 && count($statuts) < count(self::STATUTS_PAIEMENT)) {
            // OU entre les statuts cochés : payé en totalité / partiel / sans paiement
            $query->where(function ($q) use ($statuts) {
                if (in_array('paye', $statuts, true)) {
                    $q->orWhere(fn ($w) => $w->soldees());
                }
                if (in_array('partiel', $statuts, true)) {
                    $q->orWhere(fn ($w) => $w->partielles());
                }
                if (in_array('en_attente', $statuts, true)) {
                    $q->orWhere(fn ($w) => $w->enAttenteDePaiement());
                }
            });
        }

        $inscriptions = $query
            ->orderByDesc('date_inscription')   // du plus récent au plus ancien...
            ->orderByDesc('id')                 // ...et, le même jour, la dernière créée en premier
            ->paginate(10)
            ->withQueryString();

        // Prix actuel de la classe pour chaque inscription (prix particulier ou entreprise selon le compte) :
        // sert aux colonnes Montant versé / Reste de la liste quand l'inscription n'est pas encore payée
        $inscriptions->getCollection()->each(
            fn (Inscription $i) => $i->montant_du = $paiementService->montantDe($i)
        );

        // Classes proposées dans la fenêtre d'ajout / de modification : celles encore ouvertes aux
        // inscriptions + celles des inscriptions affichées (pour pouvoir modifier une inscription
        // dont la classe a déjà commencé)
        $classesForm = $this->classesOuvertes()
            ->concat(
                Classe::with('cours:id,titre,prix_particulier,prix_entreprise,promo_pourcentage,promo_debut,promo_fin')
                    ->withCount('inscriptions')
                    ->whereIn('id', $inscriptions->pluck('classe_id'))
                    ->get()
            )
            ->unique('id')
            ->sortBy('date_debut')
            ->values();

        return view('inscriptions.index', [
            'inscriptions' => $inscriptions,
            'statutsChoisis' => $statuts,
            'coursListe' => Cours::orderBy('titre')->get(['id', 'titre']),
            'classesListe' => Classe::with('cours:id,titre')->orderBy('nom')->get(['id', 'nom', 'cours_id']),
            'utilisateurs' => $this->utilisateursInscriptibles(),
            'classesForm' => $classesForm,
            // Totaux sur toute la base (pas seulement la page affichée, ni les filtres)
            'stats' => [
                'total' => Inscription::count(),
                'payees' => Inscription::soldees()->count(),
                'partielles' => Inscription::partielles()->count(),
                'en_attente' => Inscription::enAttenteDePaiement()->count(),
            ],
        ]);
    }

    /**
     * L'inscription manuelle se fait dans la fenêtre « Créer une inscription » de la liste :
     * l'ancienne page dédiée renvoie vers cette liste.
     */
    public function create()
    {
        return redirect()->route('admin.inscriptions.index');
    }

    /**
     * Enregistre l'inscription (mêmes règles que l'inscription faite par l'utilisateur :
     * pas de doublon, classe ouverte aux inscriptions, capacité respectée).
     * L'inscription est réglée au comptoir : paiement reçu (complet) ou paiement partiel.
     * Classe d'entreprise (session) : réglée par l'entreprise, donc automatiquement « Payé ».
     */
    public function store(Request $request, PaiementService $paiementService)
    {
        // null = paiement complet ; sinon somme versée (paiement partiel)
        $montantPartiel = $this->montantPartielDemande($request);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            // « aujourd'hui » dans le fuseau de l'admin (pas en UTC : entre 0 h et 1 h au Gabon, ce serait encore la veille)
            'date_inscription' => ['required', 'date', 'before_or_equal:' . now()->heureLocale()->toDateString()],
            // Remise facultative accordée à cette inscription (en %), avec son motif
            'remise_pourcentage' => ['nullable', 'integer', 'between:0,' . Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'user_id.required' => 'Choisissez l\'utilisateur à inscrire.',
            'classe_id.required' => 'Choisissez une classe.',
            'date_inscription.required' => 'La date d\'inscription est obligatoire.',
            'date_inscription.before_or_equal' => 'La date d\'inscription ne peut pas être dans le futur.',
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 0 et ' . Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        $user = User::with('role')->findOrFail($data['user_id']);

        if (! in_array($user->role?->nom, self::ROLES_INSCRIPTIBLES, true)) {
            return back()->withInput()->withErrors([
                'user_id' => 'Seuls les particuliers peuvent être inscrits à une classe.',
            ]);
        }

        // Transaction + verrou sur la classe : deux inscriptions simultanées ne dépassent pas la capacité
        $resultat = DB::transaction(function () use ($data, $user, $paiementService, &$montantPartiel) {
            $classe = Classe::with('cours')->whereKey($data['classe_id'])->lockForUpdate()->firstOrFail();

            if ($erreur = $this->erreurPlace($classe, $user)) {
                return $erreur;
            }

            // Classe d'entreprise : paiement complet automatique, quel que soit le choix envoyé
            if ($classe->estDeSession()) {
                $montantPartiel = null;
            }

            // Remise individuelle : jamais sur une classe d'entreprise (déjà facturée au tarif entreprise)
            $remise = $classe->estDeSession() ? null : ($data['remise_pourcentage'] ?? null);
            $motifRemise = $remise ? ($data['remise_motif'] ?? null) : null;

            // Paiement partiel : la somme doit rester inférieure au prix À PAYER (promotion et remise comprises)
            if ($erreur = $this->erreurMontantPartiel($montantPartiel, (float) $paiementService->montantPour($classe, $user, $remise), $user->name)) {
                return $erreur;
            }

            $inscription = Inscription::create([
                'user_id' => $user->id,
                'classe_id' => $classe->id,
                'date_inscription' => $data['date_inscription'],
                'remise_pourcentage' => $remise,
                'remise_motif' => $motifRemise,
            ]);

            $paiement = $paiementService->creerAuComptoir($inscription, $montantPartiel);

            return [$inscription, $paiement];
        });

        if (is_string($resultat)) {
            // L'erreur de somme partielle s'affiche sous le champ de la somme, les autres sous la classe
            $champ = $montantPartiel !== null && str_starts_with($resultat, 'La somme partielle') ? 'montant_partiel' : 'classe_id';
            return back()->withInput()->withErrors([$champ => $resultat]);
        }

        $paiement = $resultat[1] ?? null;
        $resultat = $resultat[0];
        if ($paiement) {
            $paiementService->envoyerEmail($paiement);
        }

        $resultat->loadMissing('classe.cours');
        Notification::create([
            'user_id' => $user->id,
            'message' => 'Inscription enregistrée : « ' . $resultat->classe->cours->titre . ' », début le '
                . $resultat->classe->date_debut->format('d/m/Y') . '.'
                . ($paiement?->estPartiel() ? ' Paiement partiel enregistré au comptoir.' : ' Paiement confirmé au comptoir.')
                . ($resultat->remise_pourcentage ? ' Remise de ' . $resultat->remise_pourcentage . ' % appliquée.' : ''),
        ]);

        // Email hors transaction : un échec d'envoi n'annule pas l'inscription
        try {
            $user->notify(new InscriptionEnregistree($resultat->classe));
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.inscriptions.index')
            ->with('success', 'Inscription enregistrée pour ' . $user->name . '.');
    }

    /**
     * La fiche (fenêtre « Voir ») et la modification (fenêtre « Modifier ») d'une inscription
     * sont dans la liste des inscriptions : les anciennes pages dédiées renvoient vers cette liste,
     * filtrée sur le nom de l'inscrit.
     */
    public function show(Inscription $inscription)
    {
        return $this->versLaListe($inscription);
    }

    public function edit(Inscription $inscription)
    {
        return $this->versLaListe($inscription);
    }

    private function versLaListe(Inscription $inscription)
    {
        $inscription->loadMissing('user');

        return redirect()->route('admin.inscriptions.index', array_filter(['q' => $inscription->user?->name]));
    }

    /**
     * Modifie la classe et/ou la date d'inscription (l'utilisateur ne change pas).
     * Inscription payée : seule une classe du même cours est acceptée ; classe déjà commencée : pas de transfert.
     */
    public function update(Request $request, Inscription $inscription)
    {
        $data = $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            // « aujourd'hui » dans le fuseau de l'admin (pas en UTC : entre 0 h et 1 h au Gabon, ce serait encore la veille)
            'date_inscription' => ['required', 'date', 'before_or_equal:' . now()->heureLocale()->toDateString()],
            // Remise : SANS ces deux règles, Laravel retire les champs de $data et la remise n'est jamais vue
            'remise_pourcentage' => ['nullable', 'integer', 'between:0,' . \App\Support\Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'classe_id.required' => 'Choisissez une classe.',
            'date_inscription.required' => 'La date d\'inscription est obligatoire.',
            'date_inscription.before_or_equal' => 'La date d\'inscription ne peut pas être dans le futur.',
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 1 et ' . \App\Support\Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        $inscription->load('user', 'classe.cours', 'paiement');
        $changeDeClasse = (int) $data['classe_id'] !== $inscription->classe_id;
                // Remise : le champ n'est envoyé que s'il est modifiable (désactivé dans la fenêtre quand l'inscription
        // est payée en totalité). Sans changement de remise, rien n'est touché.
        $remiseEnvoyee = $request->exists('remise_pourcentage');
        $nouvelleRemise = $data['remise_pourcentage'] ?? null;
        $nouveauMotif = $nouvelleRemise ? ($data['remise_motif'] ?? null) : null;
        $remiseChange = $remiseEnvoyee
            && ((int) $nouvelleRemise !== (int) $inscription->remise_pourcentage || $nouveauMotif !== $inscription->remise_motif);

        

        // Contrôle AVANT toute modification : inscription soldée = refus ; paiement partiel = le nouveau prix
        // doit rester supérieur au montant déjà versé
        if ($remiseChange && ($erreurRemise = app(PaiementService::class)->erreurRemise($inscription, $nouvelleRemise))) {
            return back()->withInput()->withErrors(['remise_pourcentage' => $erreurRemise]);
        }

        // Une inscription ne passe jamais d'une classe publique à une classe de session (ni l'inverse) :
        // on désinscrit puis on réinscrit depuis la session de l'entreprise
        $nouvelleEstDeSession = Classe::whereKey($data['classe_id'])->whereNotNull('session_id')->exists();
        if ($inscription->classe->estDeSession() || $nouvelleEstDeSession) {
            return back()->withInput()->withErrors([
                'classe_id' => "Une inscription liée à une session d'entreprise ne peut pas être déplacée : désinscrivez puis réinscrivez le membre depuis la session.",
            ]);
        }

        if ($changeDeClasse) {
            if ($inscription->classe->etat !== 'a_venir') {
                return back()->withInput()->withErrors([
                    'classe_id' => 'La classe actuelle a déjà commencé : l\'inscription ne peut plus être déplacée.',
                ]);
            }

            // Verrou + vérifications sur la NOUVELLE classe (doublon, ouverte, capacité)
            $erreur = DB::transaction(function () use ($data, $inscription) {
                $nouvelle = Classe::with('cours')->whereKey($data['classe_id'])->lockForUpdate()->firstOrFail();

                if ($inscription->estPayee() && $nouvelle->cours_id !== $inscription->classe->cours_id) {
                    return 'Inscription payée : choisissez une classe du même cours (« ' . $inscription->classe->cours->titre . ' »).';
                }

                if ($erreur = $this->erreurPlace($nouvelle, $inscription->user)) {
                    return $erreur;
                }

                $inscription->update([
                    'classe_id' => $nouvelle->id,
                    'date_inscription' => $data['date_inscription'],
                ]);

                Notification::create([
                    'user_id' => $inscription->user_id,
                    'message' => 'Votre inscription a été déplacée vers la classe « ' . $nouvelle->nom . ' » (« '
                        . $nouvelle->cours->titre . ' »), début le ' . $nouvelle->date_debut->format('d/m/Y') . '.',
                ]);

                return null;
            });

            if ($erreur) {
                return back()->withInput()->withErrors(['classe_id' => $erreur]);
            }
        } else {
            $inscription->update(['date_inscription' => $data['date_inscription']]);
        }

                // Enregistre la remise ; avec un paiement partiel, le total du paiement (donc le reste à payer) est recalculé
        if ($remiseChange) {
            app(PaiementService::class)->appliquerRemise($inscription, $nouvelleRemise, $nouveauMotif);
        }
        return redirect()->route('admin.inscriptions.index')->with('success', 'Inscription modifiée.');
    }

    /**
     * Supprime une inscription. Si elle est payée, son paiement est supprimé avec elle
     * (cascade en base) : la liste demande donc une confirmation renforcée.
     */
    public function destroy(Inscription $inscription)
    {
        $this->supprimer($inscription);

        return redirect()->route('admin.inscriptions.index')->with('success', 'Inscription supprimée.');
    }

    /**
     * Supprime la REMISE d'une inscription, sans toucher à l'inscription.
     * Utilisée depuis « Gestion des inscriptions » et depuis « Gérer la classe » (retour à la page d'origine).
     * Mêmes garde-fous qu'une modification de remise (PaiementService::erreurRemise()) :
     * impossible si l'inscription est payée en totalité (il faudrait réclamer la différence).
     * Paiement partiel : le total du paiement est recalculé sans la remise, le reste à payer augmente.
     */
    public function supprimerRemise(Inscription $inscription, PaiementService $paiementService)
    {
        $nom = $inscription->user?->name ?? 'cet inscrit';

        // Rien à supprimer (0 % ou vide = pas de remise)
        if (! $inscription->remise_pourcentage) {
            return back()->with('error', "L'inscription de {$nom} n'a pas de remise.");
        }

        // null = « sans remise » : on vérifie que ce retrait est permis
        if ($erreur = $paiementService->erreurRemise($inscription, null)) {
            return back()->with('error', $erreur);
        }

        // Retire la remise (et son motif) ; recalcule le total du paiement partiel s'il y en a un
        $paiementService->appliquerRemise($inscription, null, null);

        return back()->with('success', "Remise de {$nom} supprimée.");
    }

    /**
     * Suppression multiple des inscriptions cochées dans la liste.
     * Les inscriptions PAYÉES sont ignorées (même protection que la suppression multiple des
     * utilisateurs) : elles se suppriment une par une, en connaissance de cause.
     */
    public function destroyMultiple(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:inscriptions,id'],
        ], [
            'ids.required' => 'Sélectionnez au moins une inscription.',
        ]);

        $supprimees = 0;
        $ignorees = [];

        foreach (Inscription::with('user', 'paiement', 'classe.cours')->whereIn('id', $data['ids'])->get() as $inscription) {
            if ($inscription->estPayee()) {
                $ignorees[] = $inscription->user->name . ' (payée)';
                continue;
            }

            $this->supprimer($inscription);
            $supprimees++;
        }

        $retour = back();
        if ($supprimees > 0) {
            $retour->with('success', "{$supprimees} inscription(s) supprimée(s).");
        }
        if ($ignorees) {
            $retour->with('error', 'Non supprimée(s) : ' . implode(', ', $ignorees) . '.');
        }

        return $retour;
    }

    /**
     * Remise appliquée (ou retirée) sur les inscriptions cochées dans la liste.
     * Chaque inscription est contrôlée une par une (PaiementService::erreurRemise()) : les inscriptions
     * payées en totalité, celles d'une classe d'entreprise ou celles dont le prix passerait sous le montant
     * déjà versé sont ignorées, avec leur motif dans le message d'erreur ; les autres reçoivent la remise.
     */
    public function remiseMultiple(Request $request, PaiementService $paiementService)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:inscriptions,id'],
            // Vide = retirer la remise des inscriptions cochées
            'remise_pourcentage' => ['nullable', 'integer', 'between:0,' . Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'ids.required' => 'Sélectionnez au moins une inscription.',
            'ids.*.exists' => "Une des inscriptions sélectionnées n'existe plus : rechargez la page.",
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 1 et ' . Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        $remise = isset($data['remise_pourcentage']) ? (int) $data['remise_pourcentage'] : null;

        $inscriptions = Inscription::with('user', 'classe', 'paiement')->whereIn('id', $data['ids'])->get();
        $resultat = $paiementService->appliquerRemiseGroupee($inscriptions, $remise, $data['remise_motif'] ?? null);

        $messages = $paiementService->messagesRemiseGroupee($resultat, $remise);
        $retour = back();
        foreach (array_filter($messages) as $type => $texte) {
            $retour->with($type, $texte);
        }

        return $retour;
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    /**
     * Vérifie qu'on peut inscrire $user à $classe (à appeler sous verrou de la classe).
     * Retourne le message d'erreur, ou null si tout est bon.
     */
    private function erreurPlace(Classe $classe, User $user): ?string
    {
        if ($classe->inscriptions()->where('user_id', $user->id)->exists()) {
            return $user->name . ' est déjà inscrit à cette classe.';
        }

        // Côté admin, une classe déjà commencée (en cours) accepte encore des inscriptions ;
        // seules les classes terminées ou fermées sont refusées
        if ($classe->estFermee() || $classe->etat === 'terminee') {
            return 'Cette classe est terminée ou fermée : on ne peut plus y inscrire de nouveaux participants.';
        }

        if ($classe->inscriptions()->count() >= $classe->capacite_max) {
            return 'Cette classe est déjà complète.';
        }

        // Classe de session : réservée aux membres de l'entreprise de la session
        if ($erreur = $classe->erreurAppartenance($user)) {
            return $erreur;
        }

        return null;
    }

    /**
     * Supprime l'inscription et prévient l'utilisateur dans sa cloche.
     */
    private function supprimer(Inscription $inscription): void
    {
        $inscription->loadMissing('classe.cours');

        DB::transaction(function () use ($inscription) {
            Notification::create([
                'user_id' => $inscription->user_id,
                'message' => 'Votre inscription à « ' . $inscription->classe->cours->titre . ' » ('
                    . $inscription->classe->nom . ') a été annulée par l\'administration.',
            ]);

            $inscription->delete();
        });
    }

    // Particuliers et entreprises, par ordre alphabétique (liste du formulaire de création)
    private function utilisateursInscriptibles()
    {
        return User::whereHas('role', fn ($q) => $q->whereIn('nom', self::ROLES_INSCRIPTIBLES))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /**
     * Classes proposées dans les formulaires : classes publiques ni terminées ni fermées,
     * avec leur nombre d'inscrits. $incluse = la classe actuelle (toujours listée à l'édition) ;
     * $coursId = restreint à un cours (inscription déjà payée).
     */
    private function classesOuvertes(?Classe $incluse = null, ?int $coursId = null)
    {
        return Classe::with('cours:id,titre,prix_particulier,prix_entreprise,promo_pourcentage,promo_debut,promo_fin')
            ->withCount('inscriptions')
            ->where(function ($q) use ($incluse) {
                // Classes publiques NON terminées : ni fermées, ni avec une date de fin dépassée
                $q->where(fn ($w) => $w->whereNull('session_id')->nonTerminees());
                if ($incluse) { $q->orWhere('id', $incluse->id); }
            })
            ->when($coursId, fn ($q) => $q->where('cours_id', $coursId))
            ->orderBy('date_debut')
            ->get();
    }
}
