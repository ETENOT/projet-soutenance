<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\CompteAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Page « Droits d'accès » : le super-administrateur crée, consulte, modifie et supprime
 * les comptes administrateurs, et choisit leur niveau sur chaque module.
 */
class AdminDroitController extends Controller
{
    private const NIVEAUX = ['aucun', 'lecture', 'gestion'];

    // Liste des comptes administrateurs (le dernier créé en premier)
    public function index(Request $request)
    {
        $this->reserver($request);

        $liste = User::with('role')
            ->whereHas('role', fn ($q) => $q->whereIn('nom', Role::ADMINS));

        // Recherche par nom ou e-mail
        if ($recherche = trim((string) $request->input('q'))) {
            $liste->where(fn ($q) => $q->where('name', 'like', "%{$recherche}%")
                ->orWhere('email', 'like', "%{$recherche}%"));
        }

        // Administrateurs dont les droits se règlent (le super-admin a déjà tout)
        $reglables = fn () => User::whereHas('role', fn ($q) => $q->whereIn('nom', $this->profils()));

        $modules = config('droits.modules');
        $groupes = config('droits.groupes', []);

        // Un module oublié dans les groupes reste visible
        $oublies = array_diff(array_keys($modules), ...array_values($groupes ?: [[]]));
        if ($oublies) {
            $groupes['Autres'] = array_values($oublies);
        }

        $administrateurs = $liste->orderByDesc('id')->paginate(10)->withQueryString();

        // Page devenue vide après une suppression : on revient à la dernière page existante
        if ($administrateurs->isEmpty() && $administrateurs->currentPage() > 1) {
            $request->session()->reflash();   // le message de confirmation est conservé

            return redirect($administrateurs->url($administrateurs->lastPage()));
        }

        return view('droits.index', [
            'administrateurs' => $administrateurs,
            'modules' => $modules,
            'groupes' => $groupes,
            'profils' => config('droits.profils'),
            // Totaux sur toute la base (la recherche ne les change pas)
            'stats' => [
                'total' => User::whereHas('role', fn ($q) => $q->whereIn('nom', Role::ADMINS))->count(),
                'configures' => $reglables()->whereNotNull('droits')->count(),
                'aConfigurer' => $reglables()->whereNull('droits')->count(),
            ],
        ]);
    }

    // Création d'un compte administrateur avec ses droits
    public function store(Request $request, CompteAdminService $comptes)
    {
        $this->reserver($request);
        $donnees = $this->valider($request);

        // Tout ou rien : pas de compte enregistré sans ses droits
        DB::transaction(function () use ($donnees, $comptes) {
            $droits = $donnees['droits'];
            unset($donnees['droits']);

            $comptes->creer($donnees)->forceFill(['droits' => $droits])->save();
        });

        return redirect()->route('admin.droits.index')
            ->with('success', 'Administrateur créé. Mot de passe temporaire : '
                . User::MOT_DE_PASSE_PAR_DEFAUT . ' (à changer à sa première connexion).');
    }

    public function update(Request $request, User $user)
    {
        $this->verifier($request, $user);

        $user->forceFill($this->valider($request, $user))->save();

        // back() : on reste sur la même page de la liste
        return back()->with('success', "Administrateur {$user->name} modifié.");
    }

    public function destroy(Request $request, User $user)
    {
        $this->verifier($request, $user);

        $user->delete();

        return back()->with('success', "Administrateur {$user->name} supprimé.");
    }

    // Suppression des administrateurs cochés dans la liste
    public function destroyMultiple(Request $request)
    {
        $this->reserver($request);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Sélectionnez au moins un administrateur.',
        ]);

        // Seuls les administrateurs autres que le super-admin sont concernés
        $administrateurs = User::whereIn('id', $donnees['ids'])
            ->whereHas('role', fn ($q) => $q->whereIn('nom', $this->profils()))
            ->get();

        if ($administrateurs->isEmpty()) {
            return back()->with('error', 'Aucun des comptes sélectionnés ne peut être supprimé.');
        }

        $administrateurs->each->delete();

        return back()->with('success', "{$administrateurs->count()} administrateur(s) supprimé(s).");
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    // Valide le formulaire (création si $user est null) et retourne les colonnes à enregistrer
    private function valider(Request $request, ?User $user = null): array
    {
        $modules = array_keys(config('droits.modules'));

        $regles = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'profil' => ['required', Rule::in($this->profils())],
        ];
        foreach ($modules as $module) {
            $regles["droits.{$module}"] = ['required', Rule::in(self::NIVEAUX)];
        }

        $request->validate($regles, [
            'name.required' => 'Le nom est obligatoire.',
            'email.required' => 'L\'adresse e-mail est obligatoire.',
            'email.email' => 'L\'adresse e-mail est invalide.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'profil.required' => 'Choisissez un profil.',
            'profil.in' => 'Ce profil ne peut pas être attribué.',
            'droits.*.required' => 'Choisissez un niveau pour chaque module.',
            'droits.*.in' => 'Niveau de droit inconnu.',
        ]);

        $droits = [];
        foreach ($modules as $module) {
            $droits[$module] = $request->input("droits.{$module}");
        }

        return [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'role_id' => Role::where('nom', $request->input('profil'))->value('id'),
            'droits' => $droits,
        ];
    }

    // Profils attribuables : tous les rôles administrateurs sauf le super-admin
    private function profils(): array
    {
        return array_values(array_diff(Role::ADMINS, ['super_admin']));
    }

    // La page est réservée au super-admin
    private function reserver(Request $request): void
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
    }

    // Le compte visé doit être un administrateur autre que le super-admin
    private function verifier(Request $request, User $cible): void
    {
        $this->reserver($request);
        abort_unless($cible->estAdmin(), 404);
        abort_if($cible->estSuperAdmin(), 403, 'Le compte super-administrateur ne se modifie pas ici.');
    }
}