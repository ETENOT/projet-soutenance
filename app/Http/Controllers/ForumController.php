<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\MessageForum;
use App\Models\User;
use App\Support\NomFichier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\ForumLecture;
use RuntimeException;


// Forum de discussion d'une classe (type groupe WhatsApp).
// Un seul contrôleur pour tous les rôles : l'accès est décidé par Classe::peutAccederForum()
//  - membres : les stagiaires qui ont PAYÉ la classe (liste automatique) ;
//  - modérateurs : le formateur de la classe et l'administrateur (peuvent supprimer tout message).
class ForumController extends Controller
{
    // Nombre de messages chargés à l'ouverture du forum
    private const MESSAGES_INITIAUX = 50;

     /**
     * Nombre de forums avec nouveaux messages (interrogé toutes les 30 s par le menu latéral).
     */
    public function nonLus(): JsonResponse
    {
        return response()->json(['nombre' => MessageForum::nombreForumsNonLus(Auth::user())]);
    }

     /**
     * Liste des forums auxquels l'utilisateur a accès.
     */
    public function index()
    {
        $user = Auth::user();

        $classes = Classe::query()
            ->with('cours')
            // Nombre de membres payés, et nombre de messages NON LUS par cet utilisateur dans chaque forum
            // (attribut $classe->non_lus_count) : 1 requête pour tout, grâce à withCount
            ->withCount([
                'inscriptions as payes_count' => fn ($q) => $q->payees(),
                'messagesForum as non_lus_count' => fn ($q) => $q->nonLusPar($user),
            ])
            // Date du dernier message de chaque forum
            ->withMax('messagesForum', 'created_at')
            // Seulement les forums auxquels l'utilisateur a accès (voir Classe::scopeForumsAccessiblesPar)
            ->forumsAccessiblesPar($user)
            ->orderByDesc('date_debut')
            ->get();

        return view('forum.index', ['classes' => $classes]);
    }

    /**
     * Galerie : toutes les photos postées dans les forums auxquels l'utilisateur a accès
     * (mêmes règles que « Mes forums » : stagiaire payé, formateur de la classe, admin).
     *  - sans paramètre : photos de tous mes forums, de la plus récente à la plus ancienne ;
     *  - ?classe=ID     : seulement les photos du forum de cette classe.
     */
    public function galerie(Request $request)
    {
        $user = Auth::user();

        // Forums accessibles qui contiennent au moins une photo (sert aussi au filtre par classe)
        $classes = Classe::query()
            ->with('cours')
            ->forumsAccessiblesPar($user)
            ->whereHas('messagesForum', fn ($q) => $q->whereNotNull('photo'))
            ->orderByDesc('date_debut')
            ->get();

        // Filtre : on ne l'accepte que s'il vise un forum accessible (sinon on l'ignore)
        $filtre = $request->integer('classe');
        $idsClasses = ($filtre && $classes->contains('id', $filtre))
            ? [$filtre]
            : $classes->pluck('id')->all();

        // Photos paginées par 24 ; le nom de l'auteur et la classe sont chargés en une fois
        $photos = MessageForum::query()
            ->whereNotNull('photo')
            ->whereIn('classe_id', $idsClasses)
            ->with(['user', 'classe.cours'])
            ->orderByDesc('id')
            ->paginate(24)
            ->withQueryString();

        return view('forum.galerie', [
            'photos' => $photos,
            'classes' => $classes,
            'classeFiltre' => in_array($filtre, $idsClasses, true) ? $filtre : null,
        ]);
    }

    /**
     * Page du forum (le contenu des messages est chargé ensuite en Ajax).
     */
    public function show(Classe $classe)
    {
        $user = $this->membre($classe);

        // L'utilisateur ouvre le forum : tout ce qui existe déjà est considéré comme lu
        $this->marquerCommeLu($classe, $user, (int) $classe->messagesForum()->max('id'));

        $classe->load(['cours', 'formateur']);

        // Membres affichés dans le panneau : le formateur puis les stagiaires payés, par ordre alphabétique
        $stagiaires = $classe->inscriptions()
            ->payees()
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter()
            ->sortBy(fn ($u) => mb_strtolower($u->name))
            ->values();

        return view('forum.show', [
            'classe' => $classe,
            'stagiaires' => $stagiaires,
            'estModerateur' => $classe->estModerateurForum($user),
            // Classe fermée = forum en lecture seule (on peut relire, plus écrire)
            'lectureSeule' => $classe->estFermee(),
        ]);
    }

    /**
     * Messages en JSON (appelé toutes les quelques secondes par la page).
     *  - sans paramètre : les derniers messages ;
     *  - ?apres=ID      : seulement les messages plus récents que ID ;
     *  - ?depuis=ID     : renvoie aussi la liste des ids encore existants depuis ID,
     *                     pour que la page retire les messages supprimés entre-temps.
     */
    public function messages(Request $request, Classe $classe): JsonResponse
    {
        $user = $this->membre($classe);

        $requete = $classe->messagesForum()->with(['user', 'parent.user']);

        if ($request->filled('apres')) {
            $messages = $requete->where('id', '>', (int) $request->query('apres'))->orderBy('id')->get();
        } else {
            // Les 50 derniers, remis dans l'ordre chronologique
            $messages = $requete->orderByDesc('id')->limit(self::MESSAGES_INITIAUX)->get()->reverse()->values();
        }

        // Les messages renvoyés sont affichés à l'écran : on les marque comme lus
        // (on ne marque QUE ceux-là, pas un message arrivé entre-temps et jamais affiché)
        $this->marquerCommeLu($classe, $user, (int) $messages->max('id'));

        $reponse = [
            'messages' => $messages->map(fn ($m) => $this->formater($m, $user, $classe))->values(),
        ];

        if ($request->filled('depuis')) {
            $reponse['ids_existants'] = $classe->messagesForum()
                ->where('id', '>=', (int) $request->query('depuis'))
                ->pluck('id');
        }

        return response()->json($reponse);
    }

    /**
     * Poster un message (texte et/ou photo, éventuellement en réponse à un autre).
     */
    public function store(Request $request, Classe $classe): JsonResponse
    {
        $user = $this->membre($classe);

        if ($classe->estFermee()) {
            return response()->json(['message' => 'La classe est fermée : le forum est en lecture seule.'], 403);
        }

        $data = $request->validate([
            'contenu' => ['nullable', 'string', 'max:2000'],
            // Photo (8 Mo max, vérifié plus bas ; la page la réduit avant l'envoi) ou vidéo (50 Mo max).
            // "mimetypes" contrôle le vrai contenu du fichier, pas seulement son extension.
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime', 'max:51200'],
            // On ne peut répondre qu'à un message de CE forum
            'parent_id' => ['nullable', 'integer', 'exists:messages_forum,id,classe_id,' . $classe->id],
        ], [
            'photo.mimetypes' => "Ce format n'est pas pris en compte : photos JPG, PNG ou WebP, vidéos MP4, WebM ou MOV.",
            'photo.max' => 'Le fichier dépasse 50 Mo.',
        ]);

        // Une photo ne doit pas dépasser 8 Mo (seules les vidéos vont jusqu'à 50 Mo)
        $fichier = $request->file('photo');
        if ($fichier && str_starts_with((string) $fichier->getMimeType(), 'image/') && $fichier->getSize() > 8 * 1024 * 1024) {
            return response()->json(['message' => 'La photo dépasse 8 Mo.'], 422);
        }

        $contenu = trim($data['contenu'] ?? '');

        if ($contenu === '' && ! $request->hasFile('photo')) {
            return response()->json(['message' => 'Écrivez un message ou ajoutez une photo.'], 422);
        }

        // Disque "local" = privé : la photo n'est lisible que via ForumController::photo (membres uniquement)
        $chemin = null;
        if ($request->hasFile('photo')) {
            $fichier = $request->file('photo');
            $chemin = $fichier->storeAs('forum/' . $classe->id, NomFichier::pourStockage($fichier), 'local');

            if ($chemin === false) {
                throw new RuntimeException("Le fichier du message n'a pas pu être enregistré.");
            }
        }

        $message = MessageForum::create([
            'classe_id' => $classe->id,
            'user_id' => $user->id,
            'parent_id' => $data['parent_id'] ?? null,
            'contenu' => $contenu !== '' ? $contenu : null,
            'photo' => $chemin,
        ]);

        $message->load(['user', 'parent.user']);

        return response()->json($this->formater($message, $user, $classe), 201);
    }

    /**
     * Supprimer un message : son auteur, ou un modérateur (formateur de la classe / admin).
     */
    public function destroy(Classe $classe, MessageForum $message): JsonResponse
    {
        $user = $this->membre($classe);

        // Le message doit appartenir à ce forum
        abort_unless($message->classe_id === $classe->id, 404);

        abort_unless(
            $message->user_id === $user->id || $classe->estModerateurForum($user),
            403,
            'Vous ne pouvez pas supprimer ce message.'
        );

        // On supprime aussi le fichier photo pour ne pas laisser de fichier orphelin
        if ($message->photo) {
            Storage::disk('local')->delete($message->photo);
        }

        $message->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Affiche une photo du forum (réservé aux membres : les photos ne sont jamais publiques).
     */
    public function photo(Classe $classe, MessageForum $message)
    {
        $this->membre($classe);

        abort_unless($message->classe_id === $classe->id && $message->photo, 404);

        // response()->file() gère les requêtes « Range » : indispensable pour lire / avancer dans une vidéo
        return response()->file(Storage::disk('local')->path($message->photo));
    }

    /**
     * Galerie d'UN forum, en JSON (ouverte depuis le bouton « Galerie » de la page du forum).
     * Les médias arrivent par lots de 24, du plus récent au plus ancien :
     *  - sans paramètre : les 24 plus récents ;
     *  - ?avant=ID      : les 24 suivants (plus anciens que ID) ; « suivant » vaut NULL à la fin.
     */
    public function galerieClasse(Request $request, Classe $classe): JsonResponse
    {
        $this->membre($classe);   // même contrôle d'accès que le forum lui-même

        $parLot = 24;

        $requete = $classe->messagesForum()->whereNotNull('photo')->with('user');

        if ($request->filled('avant')) {
            $requete->where('id', '<', (int) $request->query('avant'));
        }

        // On en demande un de plus que le lot : s'il existe, c'est qu'il reste des médias à charger
        $photos = $requete->orderByDesc('id')->limit($parLot + 1)->get();
        $resteDesPhotos = $photos->count() > $parLot;
        $photos = $photos->take($parLot);

        return response()->json([
            // Nombre total de médias du forum (affiché en haut du panneau)
            'total' => $classe->messagesForum()->whereNotNull('photo')->count(),
            'medias' => $photos->map(fn ($m) => [
                'id' => $m->id,
                'url' => route('forum.photo', [$classe, $m]),
                'est_video' => $m->est_video,
                'auteur' => $m->user->name,
                'date' => $m->created_at->heureLocale()->format('d/m/Y H:i'),
            ])->values(),
            'suivant' => $resteDesPhotos ? $photos->last()->id : null,
        ]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    // Vérifie que l'utilisateur connecté est membre du forum (403 sinon) et le renvoie.
    private function membre(Classe $classe): User
    {
        $user = Auth::user();

        abort_unless(
            $classe->peutAccederForum($user),
            403,
            'Vous n\'avez pas accès au forum de cette classe.'
        );

        return $user;
    }

    // Enregistre que $user a lu le forum jusqu'au message $jusquaId (0 = rien à enregistrer).
    private function marquerCommeLu(Classe $classe, User $user, int $jusquaId): void
    {
        if ($jusquaId > 0) {
            ForumLecture::marquerLuJusqua($user->id, $classe->id, $jusquaId);
        }
    }

    // Transforme un message en tableau JSON pour la page (le texte est brut : la page l'affiche sans HTML).
    private function formater(MessageForum $m, User $viewer, Classe $classe): array
    {
        $parent = $m->parent;

        return [
            'id' => $m->id,
            'auteur' => $m->user->name,
            // Pastille "Formateur" à côté du nom du formateur de la classe
            'est_formateur' => $m->user_id === $classe->formateur_id,
            'mien' => $m->user_id === $viewer->id,
            'contenu' => $m->contenu,
            'photo_url' => $m->photo ? route('forum.photo', [$classe, $m]) : null,
            // true = le fichier joint est une vidéo (la page affiche alors un lecteur au lieu d'une image)
            'est_video' => $m->est_video,
            // "14:32" aujourd'hui, "09/10 14:32" sinon
            'date' => $m->created_at->heureLocale()->isToday() ? $m->created_at->heureLocale()->format('H:i') : $m->created_at->heureLocale()->format('d/m H:i'),
            'peut_supprimer' => $m->user_id === $viewer->id || $classe->estModerateurForum($viewer),
            // Citation du message d'origine (NULL si pas une réponse ou si l'original a été supprimé)
            'parent' => $parent ? [
                'id' => $parent->id,
                'auteur' => $parent->user->name,
                'extrait' => $parent->contenu
                ? mb_strimwidth($parent->contenu, 0, 80, '…')
                : ($parent->est_video ? '🎬 Vidéo' : '📷 Photo'),
            ] : null,
        ];
    }
}