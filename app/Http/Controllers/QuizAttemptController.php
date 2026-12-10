<?php

namespace App\Http\Controllers;

use App\Models\Cours;
use App\Models\Quiz;
use App\Models\ReponseQuiz;
use App\Models\ResultatQuiz;
use App\Services\QuizFinalisationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Support\Str;

// Gère le passage d'un quiz d'auto-évaluation côté particulier :
// démarrage/reprise d'une tentative, enregistrement des réponses au fil de l'eau,
// clôture (manuelle ou automatique au bout d'1h), et affichage du résultat/correction.
class QuizAttemptController extends Controller
{
    // Durée maximale d'une tentative, en minutes. Sert à calculer "heure_fin"
    // au moment du démarrage (voir demarrer()).
    private const DUREE_MAX_MINUTES = 60;

    // Laravel injecte automatiquement une instance du service dans $this->finalisation
    // (injection de dépendances) : pas besoin d'écrire "new QuizFinalisationService()".
    // Ce service centralise le calcul de la deadline et du score, pour que la logique
    // soit identique que la clôture vienne d'ici ou de la commande planifiée
    // (voir app/Console/Commands/FinaliserQuizExpires.php).
    public function __construct(private QuizFinalisationService $finalisation)
    {
    }

    /**
     * Affiche la page de passage du quiz pour un cours donné.
     * - S'il existe déjà une tentative en cours (non clôturée) pour ce user+cours, on la reprend.
     * - Si elle existe mais que le temps est dépassé, on la clôture avant d'afficher quoi que ce soit.
     * - Sinon, on en démarre une toute nouvelle.
     */
    public function show(Request $request, Cours $cours)
{
    $user  = $request->user();
    $token = $request->session()->get('visiteur_token');
    $email = $request->session()->get('visiteur_email');

    // Cours sans aucune question : pas de quiz possible. On supprime au passage une éventuelle
    // tentative vide restée en cours (créée avant ce contrôle) pour qu'elle ne bloque rien.
    if (!$cours->questions()->exists()) {
        Quiz::where('cours_id', $cours->id)
            ->when(
                $user,
                fn ($q) => $q->where('user_id', $user->id),
                fn ($q) => $q->whereNull('user_id')->where('visiteur_token', $token)
            )
            ->whereDoesntHave('resultats')
            ->whereDoesntHave('reponses')
            ->delete();

        return redirect()->route('cours.show', $cours)
            ->with('error', "Ce cours n'a pas encore de quiz.");
    }

    // Visiteur qui avait déjà terminé un quiz sans s'inscrire, et qui revient cliquer
    // sur un quiz (le même ou un autre) : on annule l'ancien quiz et on oublie son e-mail.
    // Il devra en saisir un nouveau avant de commencer.
    if (!$user && $this->finalisation->visiteurAResultatEnAttente($token)) {
        $this->finalisation->abandonnerVisiteur($token);
        $request->session()->forget(['visiteur_email', 'visiteur_token']);

        return redirect()->route('quiz.visiteur.email', $cours);
    }

    // Visiteur sans e-mail enregistré : on le demande avant de commencer
    if (!$user && (!$email || !$token)) {
        return redirect()->route('quiz.visiteur.email', $cours);
    }

    $quiz = Quiz::where('cours_id', $cours->id)
        ->when(
            $user,
            fn ($q) => $q->where('user_id', $user->id),
            fn ($q) => $q->whereNull('user_id')->where('visiteur_token', $token)
        )
        ->whereDoesntHave('resultats')
        ->latest('id')
        ->first();

    if ($quiz && $this->finalisation->estExpire($quiz)) {
        $resultat = $this->finalisation->finaliser($quiz);
        return redirect($this->urlApresFin($request, $quiz, $resultat))
            ->with('info', 'Le temps était écoulé, votre quiz a été envoyé automatiquement.');
    }

    if (!$quiz) {
        $autre = $this->finalisation->tentativeEnCours($user, null, $token);
        if ($autre) {
            return redirect()->route('cours.show', $cours)->with('quiz_en_cours', [
                'cours' => $autre->cours->titre,
                'url'   => route('quiz.tentative.show', $autre->cours),
            ]);
        }
        $quiz = $this->demarrer($cours, $user, $email, $token);
    }

        // orderBy('ordre') : réaffiche toujours les questions dans le même ordre que
        // lors du tirage initial, même si l'utilisateur quitte la page et revient plus tard.
        
        $reponses = $quiz->reponses()->with(['question.options'])->orderBy('ordre')->get();

        // Temps restant = deadline (heure_debut + 1h, figée au démarrage) - maintenant.
        // On soustrait deux timestamps : pas de piège de signe ni de décimales avec Carbon 3.
        $secondesRestantes = max(
            0,
            $this->finalisation->limite($quiz)->getTimestamp() - now()->getTimestamp()
        );

        return view('quiz.passer', compact('quiz', 'reponses', 'secondesRestantes'));
    }

    /**
     * Crée une nouvelle tentative : une ligne "quizzes" représentant la session,
     * puis une ligne "reponses_quiz" par question tirée (avec option_id encore vide).
     */
    private function demarrer(Cours $cours, $user, $email, $token): Quiz
    {
        // DB::transaction : si une des insertions plante en cours de route
        // (ex. coupure réseau avec la base), tout est annulé plutôt que de laisser
        // une tentative à moitié créée (quiz sans ses reponses_quiz, par exemple).
        return DB::transaction(function () use ($cours, $user, $email, $token) {
            // On tire les questions de la banque du cours dans un ordre aléatoire
            // (inRandomOrder). Chaque question n'apparaît qu'UNE fois : on lit chaque ligne
            // de la table "questions" une seule fois, il n'y a donc jamais de doublon.
            // Si l'admin a fixé un "noté sur" (cours.note_sur), on ne garde que ce nombre
            // de questions (ex : banque de 30, noté sur 20 -> 20 questions au hasard).
            // Sans "noté sur" (NULL), on garde toute la banque, comme avant.
            // Si la banque contient MOINS de questions que le "noté sur", limit() ne
            // change rien : on prend tout ce qui existe et le barème suit (voir plus bas).
            // On récupère les questions AVANT de créer la ligne "quizzes" car le barème
            // dépend directement du nombre de questions tirées.
            $tirage = $cours->questions()->inRandomOrder();
            if ($cours->note_sur) {
                $tirage->limit($cours->note_sur);
            }
            $questionIds = $tirage->pluck('id');
            
            $quiz = Quiz::create([
                'cours_id' => $cours->id,
                'user_id'        => $user?->id,
                'email_visiteur' => $user ? null : $email,
                'visiteur_token' => $user ? null : $token,
                'date' => now()->toDateString(),
                'heure_debut' => now()->format('H:i:s'),
                // Deadline calculée et figée dès le démarrage (et non recalculée
                // à chaque requête) : c'est elle qui fait foi pour détecter l'expiration.
                'heure_fin' => now()->addMinutes(self::DUREE_MAX_MINUTES)->format('H:i:s'),
                'cours_id' => $cours->id,
                'user_id'        => $user?->id,
                'email_visiteur' => $user ? null : $email,
                'visiteur_token' => $user ? null : $token,
                // Chaque question vaut 1 point -> le barème (le "noté sur X")
                // est simplement le nombre de questions posées pour cette tentative.
                // Ex : 30 questions tirées -> bareme = 30 -> quiz noté sur 30.
                'bareme' => $questionIds->count(),
            ]);

            // Une ligne reponses_quiz par question tirée, avec option_id absent
            // (reste NULL par défaut) : elle sera renseignée au fil de l'eau
            // par repondre(). "ordre" mémorise la position du tirage pour un
            // réaffichage stable en cas de reprise.
            foreach ($questionIds as $ordre => $questionId) {
                ReponseQuiz::create([
                    'quiz_id' => $quiz->id,
                    'question_id' => $questionId,
                    'ordre' => $ordre,
                ]);
            }

            return $quiz;
        });
    }

    /**
     * Enregistre la réponse à UNE question, appelée en AJAX à chaque clic
     * sur une option (voir le fetch() dans passer.blade.php). Ne recharge pas la page,
     * ce qui permet de garder l'état à jour même si l'utilisateur ferme l'onglet
     * juste après sans cliquer sur "Terminer".
     */
    public function repondre(Request $request, Quiz $quiz)
    {
        // Empêche un particulier de modifier la tentative d'un autre utilisateur
        // (protection contre la manipulation de l'URL/des paramètres).
        abort_unless($this->estProprietaire($request, $quiz), 403);

        // Une tentative déjà notée (résultat existant) ne doit plus pouvoir être modifiée.
        abort_if($quiz->resultats()->exists(), 409);

        // Vérification défensive côté serveur : même si le minuteur JS a un décalage
        // ou un bug, c'est ici que la vraie limite est appliquée. Si le temps est
        // dépassé, on clôture immédiatement au lieu d'enregistrer la réponse.
        if ($this->finalisation->estExpire($quiz)) {
            $resultat = $this->finalisation->finaliser($quiz);
            return response()->json(['ok' => false, 'expire' => true, 'redirect' => $this->urlApresFin($request, $quiz, $resultat)]);
        }

        $data = $request->validate([
            'question_id' => 'required|exists:questions,id',
            'option_id' => 'required|exists:options,id',
        ]);

        // firstOrFail() : si question_id ne correspond à aucune ligne reponses_quiz
        // de CETTE tentative (valeur manipulée/invalide), on obtient une 404
        // plutôt que d'enregistrer n'importe quoi.
        $quiz->reponses()->where('question_id', $data['question_id'])
            ->firstOrFail()
            ->update(['option_id' => $data['option_id']]);

        return response()->json(['ok' => true]);
    }

    /**
     * Clôture la tentative : soit un clic volontaire sur "Terminer le quiz",
     * soit une soumission automatique du formulaire par le JS quand le minuteur atteint 0.
     */
    public function terminer(Request $request, Quiz $quiz)
    {
        abort_unless($this->estProprietaire($request, $quiz), 403);

        // Si un résultat existe déjà (ex. double clic, ou double soumission du formulaire
        // au moment exact où le minuteur atteint 0), on ne le recrée pas — on réutilise
        // celui qui existe déjà plutôt que de générer un doublon.
        $resultat = $quiz->resultats()->first() ?? $this->finalisation->finaliser($quiz);

        return redirect($this->urlApresFin($request, $quiz, $resultat));
    }

    /**
     * Affiche la note obtenue ainsi que la correction détaillée
     * (bonne réponse en vert, mauvaise réponse choisie en rouge).
     */
    public function resultat(Request $request, ResultatQuiz $resultatQuiz)
    {
        // Un particulier ne doit voir que ses propres résultats, jamais ceux
        // d'un autre utilisateur même en devinant l'id dans l'URL.
        abort_unless($resultatQuiz->user_id === $request->user()->id, 403);

        $reponses = $resultatQuiz->quiz->reponses()->with(['question.options'])->orderBy('ordre')->get();

        return view('quiz.resultat', compact('resultatQuiz', 'reponses'));
    }

    public function annuler(Request $request, Quiz $quiz)
    {
        // Refuse l'annulation si cette tentative n'appartient pas à l'utilisateur connecté.
        abort_unless($this->estProprietaire($request, $quiz), 403);
        // Conserve le cours associé pour rediriger l'utilisateur vers sa page après l'annulation.
        $cours = $quiz->cours;

        if ($quiz->resultats()->exists()) {
            return redirect()->route('cours.show', $cours)
                ->with('error', 'Ce quiz est déjà terminé, il ne peut plus être annulé.');
        }

        // On note AVANT la suppression si c'est un visiteur (non connecté)
        $estVisiteur = !$request->user();

        $quiz->delete(); // reponses_quiz part en cascade (clé étrangère)

        if ($estVisiteur) {
            // Un visiteur qui annule oublie tout : ses quiz anonymes sont supprimés
            // et son e-mail/token quittent la session. Au prochain quiz, il devra
            // ressaisir une adresse e-mail (voir show() -> quiz.visiteur.email).
            $this->finalisation->abandonnerVisiteur($request->session()->get('visiteur_token'));
            $request->session()->forget(['visiteur_email', 'visiteur_token']);
        }

        return redirect()->route('cours.show', $cours)->with('success', 'Le quiz a été annulé.');
    }

    /**
     * Bouton « Annuler quiz en cours » de la pop-up « quiz déjà en cours » (page du cours) :
     * annule le quiz laissé en plan (dans un autre cours), puis lance directement le quiz de $cours.
     * Seules les tentatives NON terminées de la personne elle-même sont supprimées.
     */
    public function remplacer(Request $request, Cours $cours)
    {
        $user  = $request->user();
        $token = $request->session()->get('visiteur_token');

        // tentativeEnCours() finalise au passage une tentative dont le temps est écoulé (elle n'est donc plus « en cours »)
        while ($enCours = $this->finalisation->tentativeEnCours($user, null, $token)) {
            if ((int) $enCours->cours_id === (int) $cours->id) {
                break;   // le quiz en cours est déjà celui de ce cours : on le reprend simplement
            }

            // Garde-fou : jamais la tentative de quelqu'un d'autre, jamais une tentative terminée
            abort_unless($this->estProprietaire($request, $enCours), 403);
            if ($enCours->resultats()->exists()) {
                break;
            }

            $enCours->delete();   // reponses_quiz part en cascade (clé étrangère)
        }

        // Le visiteur garde son e-mail : il enchaîne directement sur le nouveau quiz
        return redirect()->route('quiz.tentative.show', $cours)
            ->with('info', 'Le quiz en cours a été annulé.');
    }

    public function historique(Request $request, Cours $cours)
    {
        $resultats = ResultatQuiz::where('user_id', $request->user()->id)
            ->whereHas('quiz', fn ($q) => $q->where('cours_id', $cours->id))
            ->with('quiz')
            ->latest()
            ->get();

        // Points du graphique de progression (ordre chronologique, en pourcentage)
        $progression = ResultatQuiz::progressionPour($request->user()->id, $cours->id);
        
        return view('quiz.historique', compact('cours', 'resultats', 'progression'));
    }

    // Liste des cours où le particulier a passé au moins un quiz,
    // du cours au quiz le plus récent au plus ancien, avec le nombre de quiz par cours.
    public function historiqueCours(Request $request)
    {
        $cours = Cours::query()
            ->join('quizzes', 'quizzes.cours_id', '=', 'cours.id')
            ->join('resultats_quiz', 'resultats_quiz.quiz_id', '=', 'quizzes.id')
            ->where('resultats_quiz.user_id', $request->user()->id)
            ->select('cours.*')
            ->selectRaw('COUNT(resultats_quiz.id) as nombre_quiz')
            ->selectRaw('MAX(resultats_quiz.created_at) as dernier_quiz_le')
            ->groupBy('cours.id')
            ->orderByDesc('dernier_quiz_le')
            ->get();

        return view('quiz.historique-cours', compact('cours'));
    }

    // Propriétaire = utilisateur connecté, OU visiteur dont le token de session correspond
    private function estProprietaire(Request $request, Quiz $quiz): bool
    {
        $user = $request->user();
        if ($user) {
            return $quiz->user_id === $user->id;
        }

        $token = (string) $request->session()->get('visiteur_token');
        return $quiz->user_id === null
            && $quiz->visiteur_token !== null
            && $token !== ''
            && hash_equals($quiz->visiteur_token, $token);
    }

    // Où aller une fois le quiz fini : résultat pour un connecté, invitation à s'inscrire pour un visiteur
    private function urlApresFin(Request $request, Quiz $quiz, ResultatQuiz $resultat): string
    {
        return $request->user()
            ? route('quiz.resultat', $resultat)
            : route('quiz.visiteur.termine', $quiz);
    }

    // Étape 1 visiteur : saisie obligatoire de l'e-mail avant de commencer
    public function emailVisiteur(Request $request, Cours $cours)
    {
        if ($request->user() || !$cours->questions()->exists()) {
            return redirect()->route('quiz.tentative.show', $cours);
        }
        return view('quiz.visiteur-email', [
            'cours' => $cours,
            'dureeMinutes' => self::DUREE_MAX_MINUTES,
            // « Noté sur » = nombre de questions tirées au sort dans la banque du cours
            'nbQuestions' => (int) $cours->note_sur,
        ]);
    }

    public function enregistrerEmailVisiteur(Request $request, Cours $cours)
    {
        if ($request->user()) {
            return redirect()->route('quiz.tentative.show', $cours);
        }

        $data  = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = mb_strtolower(trim($data['email']));

        // Adresse déjà inscrite : on reste sur la page et on explique clairement quoi faire
        if (User::where('email', $email)->exists()) {
            // Après la connexion, la personne revient directement au quiz de ce cours
            $request->session()->put('url.intended', route('quiz.tentative.show', $cours));

            return back()
                ->withInput()
                ->withErrors(['email' => 'Cette adresse e-mail est déjà utilisée par un compte. Connectez-vous pour passer le quiz, ou saisissez une autre adresse.']);
        }

        // Nouvelle adresse => nouvelle identité de visiteur (les anciennes tentatives sont abandonnées)
        if ($request->session()->get('visiteur_email') !== $email || !$request->session()->has('visiteur_token')) {
            $request->session()->put('visiteur_token', Str::random(40));
        }
        $request->session()->put('visiteur_email', $email);

        return redirect()->route('quiz.tentative.show', $cours);
    }

    // Étape finale visiteur : quiz terminé. La note est visible, mais la correction détaillée
    // (bonnes/mauvaises réponses) reste réservée aux utilisateurs inscrits.
    public function termineVisiteur(Request $request, Quiz $quiz)
    {
        // Un utilisateur connecté n'a rien à faire ici : on le renvoie vers le cours
        if ($request->user()) {
            return redirect()->route('cours.show', $quiz->cours);
        }

        // Seul le visiteur qui a passé ce quiz (token de session identique) peut voir la page
        abort_unless($this->estProprietaire($request, $quiz), 403);

        // Quiz pas encore clôturé : on le renvoie le terminer
        if (!$quiz->resultats()->exists()) {
            return redirect()->route('quiz.tentative.show', $quiz->cours);
        }

        return view('quiz.visiteur-termine', [
            'cours'  => $quiz->cours,
            'email'  => $quiz->email_visiteur,
            // Score déjà calculé et enregistré par QuizFinalisationService::finaliser()
            // dans resultats_quiz : on le lit simplement, sans rien recalculer.
            'score'  => $quiz->resultats()->value('score'),
            // Barème = nombre de questions posées (noté sur X)
            'bareme' => $quiz->bareme,
            // On ne transmet volontairement NI les réponses NI les options correctes :
            // la correction reste inaccessible côté visiteur.
            'reussi' => $quiz->bareme > 0
                && ((float) $quiz->resultats()->value('score')) * 2 >= $quiz->bareme,
        ]);
    }
}