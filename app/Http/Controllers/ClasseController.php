<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Categorie;
use App\Models\Cours;
use App\Models\User;
use App\Models\Inscription;
use App\Models\Particulier;
use App\Models\Role;
use App\Services\ClasseClotureService;
use App\Services\CompteAdminService;
use App\Services\PaiementService;
use App\Support\Tarification;
use App\Http\Controllers\Concerns\ChoixPaiementAdmin;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class ClasseController extends Controller
{
    // Fenêtre « Mode de paiement » de l'admin : paiement reçu (complet) ou paiement partiel
    use ChoixPaiementAdmin;

    // États et regroupements acceptés par la liste admin (tout le reste est ignoré)
    private const ETATS = ['en_cours', 'a_venir', 'terminee'];
    private const GROUPES = ['formation', 'formateur', 'etat', 'categorie', 'lieu'];

    public function toutes(Request $request)
    {
        $aujourdhui = today()->toDateString();

        // Validation des nouveaux filtres : une date incorrecte, une période à l'envers ou un
        // nombre négatif renvoie un message d'erreur au lieu d'une page cassée.
        $request->validate([
        'categorie' => ['nullable', 'integer', 'exists:categories,id'],
        'date_du' => ['nullable', 'date'],
        // Les comparaisons "après le début" et "supérieur au minimum" n'ont de sens que si
        // la borne correspondante est saisie : sinon la règle échoue sur un champ vide.
        'date_au' => array_filter([
            'nullable', 'date',
            $request->filled('date_du') ? 'after_or_equal:date_du' : null,
        ]),
        'inscrits_min' => ['nullable', 'integer', 'min:0'],
        'inscrits_max' => array_filter([
            'nullable', 'integer', 'min:0',
            $request->filled('inscrits_min') ? 'gte:inscrits_min' : null,
        ]),
        'jours_exclus' => ['nullable', 'array'],
        'jours_exlus' => ['date_format:Y-m-d', 'distinct'],
    ], [
        // Messages en français (le fichier de langue n'a pas ces textes)
        'date_du.date'           => 'La date de début de période est invalide.',
        'date_au.date'           => 'La date de fin de période est invalide.',
        'date_au.after_or_equal' => 'La date de fin de période doit être postérieure ou égale à la date de début.',
        'inscrits_min.integer'   => 'Le nombre minimum d\'inscrits doit être un nombre entier.',
        'inscrits_min.min'       => 'Le nombre minimum d\'inscrits ne peut pas être négatif.',
        'inscrits_max.integer'   => 'Le nombre maximum d\'inscrits doit être un nombre entier.',
        'inscrits_max.min'       => 'Le nombre maximum d\'inscrits ne peut pas être négatif.',
        'inscrits_max.gte'       => 'Le nombre maximum d\'inscrits doit être supérieur ou égal au minimum.',
    ]);

        // Les classes d'ENTREPRISE (rattachées à une session) se gèrent dans « Sessions » : cette liste ne montre que les classes publiques
        $query = Classe::publiques()->with(['cours.categorie', 'formateur'])->withCount('inscriptions');

        if ($recherche = trim((string) $request->input('q'))) {
            $query->where(function ($q) use ($recherche) {
                $q->where('nom', 'like', "%{$recherche}%")
                ->orWhere('lieu', 'like', "%{$recherche}%")
                ->orWhereHas('cours', fn ($c) => $c->where('titre', 'like', "%{$recherche}%"));
            });
        }

        if ($request->filled('cours_id')) {
            $query->where('cours_id', $request->input('cours_id'));
        }

        // --- Formateur : un id précis, ou "aucun" pour les classes pas encore affectées ---
        // (la case rapide "Sans formateur" du menu Filtres équivaut à formateur_id=aucun)
        if ($request->input('formateur_id') === 'aucun') {
            $query->whereNull('formateur_id');
        } elseif ($request->filled('formateur_id')) {
            $query->where('formateur_id', (int) $request->input('formateur_id'));
        }

        // --- Lieu (valeur exacte choisie dans la liste) ---
        if ($request->filled('lieu')) {
            $query->where('lieu', $request->input('lieu'));
        }

        // --- Catégorie : c'est une colonne du COURS, on filtre donc à travers la relation ---
        if ($request->filled('categorie')) {
            $query->whereHas('cours.categorie', fn ($categorie) => $categorie->whereKey($request->input('categorie')));
        }

        // --- Période : on garde les classes qui se déroulent (au moins un jour) dans l'intervalle ---
        if ($request->filled('date_du')) {
            $query->whereDate('date_fin', '>=', $request->input('date_du'));
        }
        if ($request->filled('date_au')) {
            $query->whereDate('date_debut', '<=', $request->input('date_au'));
        }

        // --- Nombre d'inscrits (même définition que la colonne "Inscrits" : toutes les inscriptions) ---
        // has('inscriptions', '>=', N) compte les inscriptions de chaque classe directement en SQL
        if ($request->filled('inscrits_min')) {
            $query->has('inscriptions', '>=', (int) $request->input('inscrits_min'));
        }
        if ($request->filled('inscrits_max')) {
            $query->has('inscriptions', '<=', (int) $request->input('inscrits_max'));
        }

        // --- Statut (plusieurs possibles, comme dans Odoo : cocher "En cours" ET "À venir" = l'un OU l'autre) ---
        // "etat" peut aussi arriver en simple texte (anciens liens) : (array) le transforme en tableau.
        $etats = array_values(array_intersect((array) $request->input('etat', []), self::ETATS));
        if ($etats) {
            $query->where(function ($q) use ($etats) {
                foreach ($etats as $etat) {
                    $q->orWhere(fn ($w) => $w->avecEtat($etat));
                }
            });
        }

        // --- Filtres rapides du menu "Filtres" ---
        if ($request->boolean('completes')) {
            $query->whereRaw('(select count(*) from inscriptions where inscriptions.classe_id = classes.id) >= classes.capacite_max');
        }
        if ($request->boolean('incompletes')) {
            $query->whereRaw('(select count(*) from inscriptions where inscriptions.classe_id = classes.id) < classes.capacite_max');
        }
        if ($request->boolean('avec_formateur')) {
            $query->whereNotNull('formateur_id');
        }
        if ($request->boolean('sans_formateur')) {
            $query->whereNull('formateur_id');
        }

        // --- Regroupement (comme "Regrouper par" d'Odoo) ---
        $groupe = in_array($request->input('groupe'), self::GROUPES, true) ? $request->input('groupe') : null;
        $comptesGroupes = collect();
        $cleGroupe = null;

        if ($groupe) {
            // Clé de groupe d'une classe (la même sert à ordonner l'affichage et à compter)
            $cleGroupe = match ($groupe) {
                'formation' => fn (Classe $c) => (string) $c->cours_id,
                'formateur' => fn (Classe $c) => (string) ($c->formateur_id ?? 'aucun'),
                'etat'      => fn (Classe $c) => $c->etat,
                'categorie' => fn (Classe $c) => (string) ($c->cours?->categorie?->nom ?? ''),
                'lieu'      => fn (Classe $c) => (string) $c->lieu,
            };

            // Nombre de classes par groupe sur TOUT le résultat filtré (pas seulement la page courante)
            $comptesGroupes = (clone $query)->get()->countBy($cleGroupe);

            // Les classes d'un même groupe doivent se suivre : on trie d'abord sur la clé de groupe
            $aujourdhui = today()->toDateString();
            match ($groupe) {
                'formation' => $query->orderBy(Cours::select('titre')->whereColumn('cours.id', 'classes.cours_id')),
                'formateur' => $query->orderByRaw('formateur_id is null')
                    ->orderBy(User::select('name')->whereColumn('users.id', 'classes.formateur_id')),
                'categorie' => $query->orderBy(Categorie::select('nom')->whereIn(
                    'categories.id',
                    Cours::select('categorie_id')->whereColumn('cours.id', 'classes.cours_id')
                )),
                'lieu'      => $query->orderBy('lieu'),
                // en cours, puis à venir, puis terminées (une classe fermée est terminée)
                'etat'      => $query->orderByRaw(
                    'case when fermee_le is not null then 2'
                    . ' when date_debut <= ? and date_fin >= ? then 0'
                    . ' when date_debut > ? then 1 else 2 end',
                    [$aujourdhui, $aujourdhui, $aujourdhui]
                ),
            };
        }

        // La dernière classe créée apparaît en premier (puis, à égalité, la plus récente par date de début)
        $classes = $query->orderByDesc('id')->paginate(10)->withQueryString();
        //la liste n'a plus besoin que du nombre d'inscrits ; la page de gestion charge le reste
         $classes->getCollection()->load('inscriptions');

        return view('classes.liste', [
            'classes' => $classes,
            'groupe' => $groupe,
            'cleGroupe' => $cleGroupe,
            'comptesGroupes' => $comptesGroupes,
            'etatsChoisis' => $etats,
            'tousLesCours' => Cours::orderBy('titre')->get(['id', 'titre']),
            'tousLesFormateurs' => $this->formateurs(),
            'toutesLesCategories' => Categorie::orderBy('nom')->get(),
            'tousLesLieux' => Classe::publiques()->distinct()->orderBy('lieu')->pluck('lieu'),
            'stats' => [
                'en_cours'   => Classe::publiques()->avecEtat('en_cours')->count(),
                'a_venir'    => Classe::publiques()->avecEtat('a_venir')->count(),
                'terminees'  => Classe::publiques()->avecEtat('terminee')->count(),
                'formations' => Classe::publiques()->distinct()->count('cours_id'),
            ],
        ]);
    }

    /**
     * Actions groupées sur les classes cochées dans la liste.
     * Actions : affecter_formateur | retirer_formateur | fermer | supprimer.
     * Chaque classe est traitée séparément : celles qui ne peuvent pas l'être sont ignorées
     * et expliquées dans le message, les autres sont traitées normalement.
     */
    public function actionsGroupees(Request $request, ClasseClotureService $service, ?Cours $cours = null)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'integer',
                $cours
                    ? Rule::exists('classes', 'id')->where('cours_id', $cours->id)
                    : 'exists:classes,id',
            ],
            'action' => ['required', Rule::in(['affecter_formateur', 'retirer_formateur', 'fermer', 'supprimer'])],
            // Le formateur est obligatoire seulement pour "affecter", et doit avoir le rôle formateur
            'formateur_id' => [
                'required_if:action,affecter_formateur',
                'nullable',
                Rule::exists('users', 'id')->where('role_id', Role::where('nom', 'formateur')->value('id')),
            ],
        ], [
            'ids.required' => 'Sélectionnez au moins une classe.',
            'action.required' => 'Choisissez une action à appliquer.',
            'formateur_id.required_if' => 'Choisissez le formateur à affecter.',
        ]);

        $reussies = 0;
        $ignorees = [];   // explications pour les classes non traitées

        $classes = Classe::whereIn('id', $data['ids']);
        if ($cours) {
            $classes->where('cours_id', $cours->id);
        }

        foreach ($classes->get() as $classe) {
            switch ($data['action']) {

                case 'affecter_formateur':
                case 'retirer_formateur':
                    // Une classe fermée est figée : on ne change plus son formateur
                    if ($classe->estFermee()) {
                        $ignorees[] = "« {$classe->cours?->titre} — {$classe->nom} » : classe déjà fermée";
                        break;
                    }
                    $classe->update([
                        'formateur_id' => $data['action'] === 'affecter_formateur' ? $data['formateur_id'] : null,
                    ]);
                    $reussies++;
                    break;

                case 'fermer':
                    // Même service que le bouton "Fermer" de la page de gestion : il fige les taux de présence
                    try {
                        $service->fermer($classe, Auth::user());
                        $reussies++;
                    } catch (DomainException $e) {
                        $ignorees[] = "« {$classe->cours?->titre} — {$classe->nom} » : " . $e->getMessage();
                    }
                    break;

                case 'supprimer':
                    // Protection : on ne supprime pas en masse une classe qui a des inscriptions PAYÉES
                    // (le paiement serait supprimé avec elle). Il faut la gérer individuellement.
                    if ($classe->inscriptions()->has('paiement')->exists()) {
                        $ignorees[] = "« {$classe->cours?->titre} — {$classe->nom} » : contient des inscriptions payées";
                        break;
                    }
                    $classe->delete();
                    $reussies++;
                    break;
            }
        }

        $libelles = [
            'affecter_formateur' => 'affectée(s) au formateur',
            'retirer_formateur' => 'sans formateur désormais',
            'fermer' => 'fermée(s)',
            'supprimer' => 'supprimée(s)',
        ];

        // back() : on revient sur la liste avec les mêmes filtres
        $retour = back();
        if ($reussies > 0) {
            $retour->with('success', "{$reussies} classe(s) {$libelles[$data['action']]}.");
        }
        if ($ignorees) {
            $retour->with('error', 'Non traitée(s) : ' . implode(' ; ', $ignorees) . '.');
        }

        return $retour;
    }

    /**
     * Les classes d'un cours s'affichent dans la liste générale des classes (filtrée sur ce cours),
     * où se trouvent aussi les fenêtres « Ajouter une classe » et « Modifier » :
     * les anciennes pages dédiées renvoient vers cette liste.
     */
    public function index(Cours $cours)
    {
        return redirect()->route('admin.classes.index', ['cours_id' => $cours->id]);
    }

    public function create(Cours $cours)
    {
        return redirect()->route('admin.classes.index', ['cours_id' => $cours->id]);
    }

    // L'ancienne fiche d'une classe est remplacée par la page « Gérer la classe »
    public function show(Cours $cours, Classe $classe)
    {
        abort_unless((int) $classe->cours_id === (int) $cours->id, 404);

        return redirect()->route('admin.cours.classes.gerer', [$cours, $classe]);
    }

    // Comptes ayant le rôle "formateur" : liste proposée dans les formulaires de classe.
    private function formateurs()
    {
        return User::whereHas('role', fn ($q) => $q->where('nom', 'formateur'))
            ->orderBy('name')
            ->get();
    }

    private function validationRules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'capacite_max' => ['required', 'integer', 'min:1', 'max:255'],
            // le lieu de la formation (colonne "lieu" de la table classes)
            'lieu' => ['required', 'string', 'max:255'],
            // lien Google Maps (facultatif) et photo du lieu (facultative)
            'lieu_lien' => ['nullable', 'url', 'max:500'],
            'lieu_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'date_debut' => ['required', 'date'],
            // la date de fin ne peut pas précéder la date de début
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
        ] + Classe::reglesHoraires() + [   // heure_debut / heure_fin de chaque jour de classe
            // Formateur facultatif, mais s'il est fourni ce doit être un utilisateur au rôle "formateur"
            // (on interdit d'affecter un particulier ou un admin comme formateur).
            'formateur_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('role_id', Role::where('nom', 'formateur')->value('id')),
            ],
        ];
    }

    /**
     * Valide le formulaire et range la photo du lieu sur le disque public.
     * À la modification, une nouvelle photo remplace l'ancienne (qui est supprimée) ;
     * sans nouvelle photo, l'ancienne est conservée.
     */
    private function donneesValidees(Request $request, ?Classe $classe = null): array
    {
        $data = $request->validate($this->validationRules(), Classe::messagesHoraires());

        if ($request->hasFile('lieu_image')) {
            if ($classe?->lieu_image) {
                Storage::disk('public')->delete($classe->lieu_image);
            }
            $data['lieu_image'] = $request->file('lieu_image')->store('classes/lieux', 'public');
        } else {
            unset($data['lieu_image']);
        }

        return $data;
    }

    public function store(Request $request, Cours $cours)
    {
        $request->merge([
            'capacite_max' => $request->input('capacite_max', 10),
            'lieu' => $request->input('lieu', Classe::LIEU_PAR_DEFAUT),
            'lieu_lien' => $request->input('lieu_lien') ?: Classe::LIEU_LIEN_PAR_DEFAUT,
        ]);

        // Les jours non comptabilisés saisis à la création doivent être validés eux aussi :
        // sinon validate() les retire de $data et ils ne sont jamais enregistrés.
        $data = $request->validate($this->validationRules() + [
            'jours_exclus' => ['nullable', 'array'],
            'jours_exclus.*' => ['nullable', 'date'],
        ], Classe::messagesHoraires());

        // Les jours exclus ne sont pas une colonne de "classes" : on les sépare avant la création
        $joursExclus = $data['jours_exclus'] ?? [];
        unset($data['jours_exclus']);
        // Les jours exclus doivent être des jours ouvrés de la période (et pas tous les jours)
        if ($erreur = Classe::erreurJoursExclus($joursExclus, $data['date_debut'], $data['date_fin'])) {
            return back()->withInput()->withErrors(['jours_exclus' => $erreur]);
        }

        // session_id n'est pas « fillable » : on le met de côté et on l'affecte explicitement plus bas
        $sessionId = $data['session_id'] ?? null;
        unset($data['session_id']);

        // Anti-doublon AVANT toute écriture : si la MÊME classe (cours, session, nom, dates) existe déjà
        // (double clic, 2e envoi du formulaire, rechargement de la page...), on ne la recrée pas.
        $existe = $cours->classes()
            ->where('session_id', $sessionId)        // where(..., null) => « IS NULL » pour une classe publique
            ->where('nom', $data['nom'])
            ->whereDate('date_debut', $data['date_debut'])
            ->whereDate('date_fin', $data['date_fin'])
            ->exists();

        if (! $existe) {
            if ($request->hasFile('lieu_image')) {
                $data['lieu_image'] = $request->file('lieu_image')->store('classes/lieux', 'public');
            } else {
                unset($data['lieu_image']);
            }

            // UNE seule création, dans une transaction avec les jours exclus
            DB::transaction(function () use ($cours, $data, $sessionId, $joursExclus) {
                // cours_id forcé depuis l'URL, jamais depuis le formulaire (sécurité)
                $classe = $cours->classes()->make($data);
                $classe->session_id = $sessionId;   // l'évènement « saved » recalcule les dates de la session
                $classe->save();
                $classe->synchroniserJoursExclus($joursExclus);
            });
        }

        return redirect()->route('admin.classes.index')
            ->with('success', 'Classe créée avec succès.');
    }

    // Les informations de la classe se modifient dans la fenêtre « Modifier » de la liste des classes,
    // les inscrits et les jours non comptabilisés dans « Gérer la classe » : on y renvoie l'admin.
    public function edit(Cours $cours, Classe $classe)
    {
        abort_unless((int) $classe->cours_id === (int) $cours->id, 404);

        return redirect()->route('admin.cours.classes.gerer', [$cours, $classe]);
    }

    public function update(Request $request, Cours $cours, Classe $classe)
    {
        $data = $this->donneesValidees($request, $classe);

        // Ce formulaire n'envoie PAS les jours non comptabilisés (ils ont leur propre formulaire,
        // voir updateJoursExclus) : on ne touche donc surtout pas à la liste enregistrée ici.
        unset($data['jours_exclus']);

        if (array_key_exists('session_id', $data)) {
            $classe->session_id = $data['session_id'];
            unset($data['session_id']);
        }

        $classe->update($data);

        return back()->with('success', 'Classe modifiée avec succès.');
    }

    // Enregistre les jours à NE PAS compter dans le taux de présence (formulaire dédié de la page de la classe).
    // La liste envoyée REMPLACE l'ancienne. Modifiable à tout moment tant que la classe n'est pas fermée.
    public function updateJoursExclus(Request $request, Cours $cours, Classe $classe)
    {
        // back() : on revient sur la page « Gérer la classe » ; la fenêtre des jours se rouvre en cas d'erreur
        $retour = back()->with('reouvrir', $classe->id . ':jours');

        // Une classe fermée est figée (taux déjà calculés)
        if ($classe->estFermee()) {
            return $retour->with('error', 'La classe est fermée : les jours non comptabilisés ne peuvent plus être modifiés.');
        }

        $data = $request->validate([
            'jours_exclus' => ['nullable', 'array'],
            'jours_exclus.*' => ['date_format:Y-m-d', 'distinct'],
        ]);

        $dates = $data['jours_exclus'] ?? [];

        // Jours de cours de la période (pas de dimanche, pas hors période), et pas tous les jours
        if ($erreur = Classe::erreurJoursExclus($dates, $classe->date_debut, $classe->date_fin)) {
            return back()->withInput()->withErrors(['jours_exclus' => $erreur]);
        }

        $classe->synchroniserJoursExclus($dates);

        // On RELIT la base pour confirmer ce qui a vraiment été enregistré
        $attendus = count(array_unique($dates));
        $enregistres = $classe->joursExclus()->count();

        if ($enregistres !== $attendus) {
            return $retour->with('error', "Seuls {$enregistres} jour(s) non comptabilisé(s) sur {$attendus} ont été enregistrés.");
        }

        return $retour->with('success', "Jours non comptabilisés enregistrés : {$enregistres}. Les taux de présence sont recalculés.");
    }

    public function destroy(Cours $cours, Classe $classe)
    {
        $classe->delete();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Classe supprimée avec succès.');
    }

    /**
     * Fermer une classe (l'administrateur ET le formateur de la classe peuvent le faire).
     * Calcule et fige les taux de présence : voir ClasseClotureService.
     */
    public function fermer(Cours $cours, Classe $classe, ClasseClotureService $service)
    {
        // La classe doit bien appartenir au cours de l'URL
        abort_unless($classe->cours_id === $cours->id, 404);

        try {
            $service->fermer($classe, Auth::user());
        } catch (DomainException $e) {
            return redirect()->route('admin.classes.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.classes.index')
            ->with('success', 'La classe est fermée. Les taux de présence et les attestations ont été calculés.');
    }

    /**
     * "Reporter sessions d'une classe" — décale uniquement les dates,
     * séparé de update() pour rester fidèle au diagramme.
     */
    public function reporter(Request $request, Cours $cours, Classe $classe)
    {
        $data = $request->validate([
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
        ]);

        $classe->update($data);

        // Un jour exclu qui sort de la nouvelle période n'a plus de sens : on le retire
        $classe->purgerJoursExclusHorsPeriode();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Sessions reportées avec succès.');
    }

    /**
     * Ajout manuel d'un ou plusieurs utilisateurs (hors flux d'inscription/paiement classique).
     * Avant l'envoi, l'admin a choisi dans la fenêtre « Mode de paiement » :
     *  - « Paiement reçu »    : chaque inscription est payée en totalité (reste à payer = 0) ;
     *  - « Paiement partiel » : chaque inscription reçoit un paiement partiel de la MÊME somme
     *                           (modifiable ensuite inscrit par inscrit).
     */
    public function ajouterUtilisateur(Request $request, Cours $cours, Classe $classe, PaiementService $paiementService)
    {
        $data = $request->validate([
            'user_ids' => ['bail', 'required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            // Remise facultative accordée à TOUS les utilisateurs ajoutés (classe publique uniquement)
            'remise_pourcentage' => ['nullable', 'integer', 'between:0,' . Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'user_ids.required' => "Vous n'avez pas choisi d'utilisateur à ajouter",
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 0 et ' . Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        // Classe d'entreprise : jamais de remise individuelle (formation facturée à l'entreprise)
        $remise = $classe->estDeSession() || empty($data['remise_pourcentage']) ? null : (int) $data['remise_pourcentage'];
        $motifRemise = $remise ? ($data['remise_motif'] ?? null) : null;

        // Classe d'entreprise (session) : l'entreprise règle la formation, l'inscription est donc
        // automatiquement « Payé » (pas de choix reçu / partiel).
        // Classe publique : null = paiement complet ; sinon somme versée par chaque particulier sélectionné
        $montantPartiel = $classe->estDeSession() ? null : $this->montantPartielDemande($request);

        if ($classe->estFermee()) {
            return back()->with('error', 'La classe est fermée : on ne peut plus y ajouter d\'utilisateur.');
        }

        // Seuls les particuliers peuvent être inscrits dans une classe (jamais un compte entreprise)
        $pasParticuliers = User::whereIn('id', $data['user_ids'])
            ->whereDoesntHave('role', fn ($q) => $q->where('nom', 'particulier'))
            ->pluck('name');
        if ($pasParticuliers->isNotEmpty()) {
            return back()->with('reouvrir', $classe->id . ':inscrits')
                ->with('error', 'Seuls les particuliers peuvent être inscrits à une classe : ' . $pasParticuliers->implode(', ') . '.');
        }

        $inscritsIds = $classe->inscriptions()->pluck('user_id');
        $nouveauxIds = collect($data['user_ids'])->diff($inscritsIds);

        // Vérifie la capacité en tenant compte uniquement des nouveaux inscrits.
        if ($inscritsIds->count() + $nouveauxIds->count() > $classe->capacite_max) {
            return back()->with('reouvrir', $classe->id . ':inscrits')
                ->with('error', 'Impossible d\'ajouter ces utilisateurs : la capacité maximale de la classe serait dépassée.');
        }

        // Classe de session : seuls les membres de l'entreprise de la session peuvent être ajoutés
        if ($classe->estDeSession()) {
            foreach (User::whereIn('id', $nouveauxIds)->get() as $candidat) {
                if ($erreur = $classe->erreurAppartenance($candidat)) {
                     return back()->with('reouvrir', $classe->id . ':inscrits')->with('error', $erreur);
                }
            }
        }

        // Paiement partiel : la somme doit rester inférieure au prix de CHAQUE particulier
        // (vérifié AVANT de créer la moindre inscription : tout passe, ou rien)
        foreach (User::whereIn('id', $nouveauxIds)->get() as $candidat) {
            // Prix À PAYER : promotion en cours et remise saisie comprises
            $total = (float) $paiementService->montantPour($classe, $candidat, $remise);
            if ($erreur = $this->erreurMontantPartiel($montantPartiel, $total, $candidat->name)) {
                return back()->with('reouvrir', $classe->id . ':inscrits')->with('error', $erreur);
            }
        }

        foreach ($nouveauxIds as $userId) {
            [$inscription, $paiement] = DB::transaction(function () use ($userId, $classe, $paiementService, $montantPartiel, $remise, $motifRemise) {
                $inscription = Inscription::firstOrCreate(
                    ['user_id' => $userId, 'classe_id' => $classe->id],
                    ['date_inscription' => now(), 'remise_pourcentage' => $remise, 'remise_motif' => $motifRemise]
                );

                // Paiement complet (null) ou partiel de la somme saisie
                return [$inscription, $paiementService->creerAuComptoir($inscription, $montantPartiel)];
            });

            if ($paiement) {
                $paiementService->envoyerEmail($paiement);
            }
        }

        // On revient sur la page « Gérer la classe »
        return back()->with('reouvrir', $classe->id . ':inscrits')
            ->with('success', $classe->estDeSession()
                ? 'Membres ajoutés à la classe : paiement réglé par l\'entreprise, statut « Payé ».'
                : ($montantPartiel === null
                ? 'Utilisateurs ajoutés à la classe avec un paiement reçu.'
                : 'Utilisateurs ajoutés à la classe avec un paiement partiel de '
                    . number_format($montantPartiel, 0, ',', ' ') . ' fcfa chacun.')
                . ($remise ? " Remise de {$remise} % appliquée." : ''));
    }

    /**
     * Classe de SESSION (entreprise) : crée un nouveau collaborateur, le rattache à l'entreprise de la session
     * et l'inscrit à la classe, en une seule fois. Il apparaît donc aussi dans la liste des membres de
     * l'entreprise (menu « Gestion des entreprises »), sans devoir l'y créer d'abord.
     * Même règles que l'ajout classique : classe ouverte, places disponibles. La formation étant réglée
     * par l'entreprise, le paiement est enregistré automatiquement comme « Payé » (tarif entreprise, reste 0).
     */
    public function creerMembre(Request $request, Cours $cours, Classe $classe, PaiementService $paiementService, CompteAdminService $comptes)
    {
        abort_unless((int) $classe->cours_id === (int) $cours->id, 404);
        abort_unless($classe->estDeSession(), 404);   // une classe publique n'a pas d'entreprise

        if ($classe->estFermee()) {
            return back()->with('error', 'La classe est fermée : on ne peut plus y ajouter de membre.');
        }
        if ($classe->inscriptions()->count() >= $classe->capacite_max) {
            return back()->with('reouvrir', $classe->id . ':nouveau')
                ->with('error', 'La classe est complète : retirez un inscrit pour libérer une place.');
        }

        // « +241 77 12 34 56 » devient « +24177123456 » avant de vérifier le format international
        if ($request->filled('telephone')) {
            $request->merge(['telephone' => preg_replace('/[\s.\-()]/', '', $request->input('telephone'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'telephone' => ['required', 'string', 'max:20', 'regex:/^\+[1-9]\d{6,14}$/'],
            'date_de_naissance' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'email.unique' => 'Cette adresse e-mail est déjà utilisée : ajoutez la personne depuis « Ajouter des utilisateurs ».',
            'telephone.required' => 'Le téléphone est obligatoire.',
            'telephone.regex' => 'Le téléphone doit être au format international, par exemple +24177123456.',
            'date_de_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur.',
        ]);

        $entreprise = $classe->session->entreprise;

        // Tout ou rien : profil, compte, rattachement et inscription sont créés ensemble
        [$user, $paiement] = DB::transaction(function () use ($data, $entreprise, $classe, $comptes, $paiementService) {
            $profil = Particulier::create([
                'telephone' => $data['telephone'],
                'date_de_naissance' => $data['date_de_naissance'] ?? null,
                'entreprise_id' => $entreprise->id,
            ]);

            $user = $comptes->creer([
                'name' => $data['name'],
                'email' => $data['email'],
                'role_id' => Role::where('nom', 'particulier')->value('id'),
                'particulier_id' => $profil->id,
            ]);

            $inscription = Inscription::firstOrCreate(
                ['user_id' => $user->id, 'classe_id' => $classe->id],
                ['date_inscription' => now()]
            );

            // Classe d'entreprise : paiement complet automatique (statut « Payé »)
            return [$user, $paiementService->creerAuComptoir($inscription)];
        });

        if ($paiement) {
            $paiementService->envoyerEmail($paiement);
        }

        return back()->with('success', "{$user->name} a été créé, ajouté à « {$entreprise->raison_sociale} » et inscrit à la classe (paiement réglé par l'entreprise, statut « Payé »). "
            . 'Mot de passe temporaire : ' . User::MOT_DE_PASSE_PAR_DEFAUT . ' (à changer à sa première connexion).');
    }

    /**
     * Liste (JSON) des utilisateurs qu'on peut encore inscrire dans la classe :
     * uniquement des particuliers (ni admin, ni formateur, ni entreprise), pas déjà inscrits. Tous d'un coup (500 au maximum) :
     * la page les filtre ensuite par nom ou e-mail sans rappeler le serveur.
     */
    public function candidats(Cours $cours, Classe $classe)
    {
        // Même règle que la page de modification : membres de l'entreprise pour une classe de session
        $utilisateurs = $this->requeteCandidats($classe)
            ->limit(500)
            ->get(['users.id', 'users.name', 'users.email']);

        return response()->json($utilisateurs);
    }

    // Page « Gérer la classe » : inscrits (paiement, retrait, ajout) et jours non comptabilisés
    public function gerer(Request $request, Cours $cours, Classe $classe)
    {
        abort_unless((int) $classe->cours_id === (int) $cours->id, 404);

        $request->validate([
            'date_du' => ['nullable', 'date'],
            'date_au' => array_filter(['nullable', 'date', $request->filled('date_du') ? 'after_or_equal:date_du' : null]),
        ], [
            'date_au.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
        ]);

        $classe->load([
            'cours', 'formateur', 'session', 'joursExclus',
            'inscriptions' => fn ($q) => $q->orderByDesc('id')->with('user', 'paiement'),
        ]);

        // Recherche et filtres sur les inscrits (les statistiques gardent le total de la classe)
        $inscriptions = $classe->inscriptions;

        if ($recherche = Str::lower(trim((string) $request->input('q')))) {
            $inscriptions = $inscriptions->filter(fn ($i) => Str::contains(Str::lower(($i->user?->name ?? '') . ' ' . ($i->user?->email ?? '')), $recherche));
        }

        // Paiement : payé en totalité / paiement partiel / impayé (aucune case ou toutes = tous)
        $paiements = array_values(array_intersect(['paye', 'partiel', 'impaye'], (array) $request->input('paiement', [])));
        if (count($paiements) > 0 && count($paiements) < 3) {
            $inscriptions = $inscriptions->filter(function ($i) use ($paiements) {
                // statutPaiement() : 'paye' | 'partiel' | 'en_attente' -> on renomme en 'impaye' pour le filtre
                $statut = $i->statutPaiement() === 'en_attente' ? 'impaye' : $i->statutPaiement();
                return in_array($statut, $paiements, true);
            });
        }

        if ($request->filled('date_du')) {
            $inscriptions = $inscriptions->filter(fn ($i) => $i->created_at && $i->created_at->toDateString() >= $request->input('date_du'));
        }
        if ($request->filled('date_au')) {
            $inscriptions = $inscriptions->filter(fn ($i) => $i->created_at && $i->created_at->toDateString() <= $request->input('date_au'));
        }

        return view('classes.gerer', ['cours' => $cours, 'classe' => $classe, 'inscriptions' => $inscriptions->values()]);
    }

    /**
     * Requête des utilisateurs qu'on peut encore inscrire dans la classe (partagée par edit() et candidats()) :
     *  - classe de session  -> seulement les membres actuels de l'entreprise de la session ;
     *  - classe publique    -> tout le monde sauf les admins et les formateurs ;
     *  - dans les deux cas  -> sans ceux qui sont déjà inscrits.
     */
    private function requeteCandidats(Classe $classe)
    {
        $requete = $classe->estDeSession()
            ? $classe->candidatsSession()
            : User::whereHas('role', fn ($q) => $q->where('nom', 'particulier'))->orderBy('name');

        return $requete->whereNotIn('users.id', $classe->inscriptions()->pluck('user_id'));
    }

    public function retirerUtilisateur(Cours $cours, Classe $classe, User $user)
    {
        if ($classe->estFermee()) {
            return back()->with('error', 'La classe est fermée : on ne peut plus en retirer d\'utilisateur.');
        }

        Inscription::where('classe_id', $classe->id)->where('user_id', $user->id)->delete();

        // Après le retrait, on reste sur la page « Gérer la classe »
        return back()->with('reouvrir', $classe->id . ':inscrits')
            ->with('success', 'Utilisateur retiré de la classe.');
    }

    /**
     * Modifie (ou retire, champ vide) la remise d'un inscrit depuis la page « Gérer la classe ».
     * Mêmes règles que dans la gestion des inscriptions : refusée si l'inscription est payée en totalité
     * ou appartient à une classe d'entreprise ; avec un paiement partiel, le reste à payer est recalculé
     * et le nouveau prix doit rester supérieur au montant déjà versé.
     */
    public function modifierRemise(Request $request, Cours $cours, Classe $classe, Inscription $inscription, PaiementService $paiementService)
    {
        // L'inscription doit bien appartenir à cette classe, et la classe à ce cours
        abort_unless((int) $classe->cours_id === (int) $cours->id && (int) $inscription->classe_id === (int) $classe->id, 404);

        // Même règle que la remise groupée : classe fermée = plus de modification
        if ($classe->estFermee()) {
            return back()->with('error', 'La classe est fermée : les inscrits ne sont plus modifiables.');
        }

        $data = $request->validate([
            'remise_pourcentage' => ['nullable', 'integer', 'between:1,' . Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 1 et ' . Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        $remise = isset($data['remise_pourcentage']) ? (int) $data['remise_pourcentage'] : null;
        $motif = $remise ? ($data['remise_motif'] ?? null) : null;
        $inscription->load('user', 'classe', 'paiement');
        $nom = $inscription->user?->name ?? 'cet inscrit';

        if ((int) $inscription->remise_pourcentage === (int) $remise && $inscription->remise_motif === $motif) {
            return back()->with('success', "Aucun changement : {$nom} a déjà cette remise.");
        }

        if ($erreur = $paiementService->erreurRemise($inscription, $remise)) {
            return back()->with('error', $nom . ' : ' . $erreur);
        }

        $paiementService->appliquerRemise($inscription, $remise, $motif);

        return back()->with('success', $remise
            ? "Remise de {$remise} % appliquée à {$nom}."
            : "Remise retirée pour {$nom}.");
    }

    /**
     * Actions groupées sur les inscrits cochés de la page « Gérer la classe » : retirer | payer | remise.
     * « ids » contient des identifiants d'INSCRIPTION ; seules celles de cette classe sont traitées.
     * « payer » passe par la fenêtre « Mode de paiement » : paiement reçu ou partiel (même somme pour tous).
     */
    public function actionsInscrits(Request $request, Cours $cours, Classe $classe, PaiementService $paiementService)
    {
        abort_unless((int) $classe->cours_id === (int) $cours->id, 404);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['retirer', 'payer', 'remise'])],
            // Action « remise » : pourcentage (vide = retirer la remise) et motif
            'remise_pourcentage' => ['nullable', 'integer', 'between:1,' . Tarification::POURCENTAGE_MAX],
            'remise_motif' => ['nullable', 'string', 'max:150'],
        ], [
            'ids.required' => 'Sélectionnez au moins un inscrit.',
            'remise_pourcentage.integer' => 'La remise doit être un nombre entier (en %).',
            'remise_pourcentage.between' => 'La remise doit être comprise entre 1 et ' . Tarification::POURCENTAGE_MAX . ' %.',
            'remise_motif.max' => 'Le motif de la remise ne peut pas dépasser 150 caractères.',
        ]);

        if ($classe->estFermee()) {
            return back()->with('error', 'La classe est fermée : les inscrits ne sont plus modifiables.');
        }

        // Remise groupée : chaque inscription est contrôlée séparément (payée en totalité, classe
        // d'entreprise, prix sous le montant déjà versé -> ignorée avec son motif)
        if ($data['action'] === 'remise') {
            if ($classe->estDeSession()) {
                return back()->with('error', "Classe d'entreprise : la formation est réglée par l'entreprise, pas de remise individuelle.");
            }

            $remise = isset($data['remise_pourcentage']) ? (int) $data['remise_pourcentage'] : null;
            $inscriptions = Inscription::with('user', 'classe', 'paiement')
                ->where('classe_id', $classe->id)          // seulement les inscrits de CETTE classe
                ->whereIn('id', $data['ids'])
                ->get();

            if ($inscriptions->isEmpty()) {
                return back()->with('error', "Aucun des inscrits sélectionnés n'appartient à cette classe : rechargez la page.");
            }

            $messages = $paiementService->messagesRemiseGroupee(
                $paiementService->appliquerRemiseGroupee($inscriptions, $remise, $data['remise_motif'] ?? null),
                $remise
            );
            $retour = back();
            foreach (array_filter($messages) as $type => $texte) {
                $retour->with($type, $texte);
            }

            return $retour;
        }

        // Somme partielle choisie dans la fenêtre « Mode de paiement » (null = paiement complet)
        $montantPartiel = $data['action'] === 'payer' ? $this->montantPartielDemande($request) : null;

        $reussies = 0;
        $ignorees = 0;

        if ($data['action'] === 'retirer') {
            // Même suppression que retirerUtilisateur(), pour plusieurs inscriptions de CETTE classe
            $reussies = Inscription::where('classe_id', $classe->id)->whereIn('id', $data['ids'])->delete();
        } else {
            $inscriptions = Inscription::with('paiement', 'user')
                ->where('classe_id', $classe->id)
                ->whereIn('id', $data['ids'])
                ->get();

            // Vérifie d'abord la somme partielle pour tous les inscrits concernés (tout ou rien)
            foreach ($inscriptions->whereNull('paiement') as $inscription) {
                $total = (float) $paiementService->montantDe($inscription);
                if ($erreur = $this->erreurMontantPartiel($montantPartiel, $total, $inscription->user?->name ?? 'cet inscrit')) {
                    return back()->with('error', $erreur);
                }
            }

            foreach ($inscriptions as $inscription) {
                if ($inscription->paiement) {
                    $ignorees++;   // déjà un paiement (complet ou partiel) : sa somme se modifie ligne par ligne
                    continue;
                }
                $paiementService->enregistrerAuComptoir($inscription, $montantPartiel) ? $reussies++ : $ignorees++;
            }
        }

        $libelle = $data['action'] === 'retirer'
            ? 'retiré(s) de la classe'
            : ($montantPartiel === null ? 'payé(s)' : 'enregistré(s) avec un paiement partiel');

        // Pas de "reouvrir" ici : la page se recharge simplement, aucune fenêtre ne doit se rouvrir
        $retour = back();
        if ($reussies > 0) {
            $retour->with('success', "{$reussies} inscrit(s) {$libelle}.");
        }
        if ($ignorees > 0) {
            $retour->with('error', "{$ignorees} inscription(s) ignorée(s) : un paiement existe déjà (modifiez sa somme depuis sa ligne).");
        }

        return $retour;
    }
}
