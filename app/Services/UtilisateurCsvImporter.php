<?php

// app/Services/UtilisateurCsvImporter.php

namespace App\Services;

use App\Models\Entreprise;
use App\Models\Particulier;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Importe des comptes utilisateurs depuis un fichier CSV, en respectant EXACTEMENT les règles
 * de la création manuelle par l'administrateur (UserController / AdminEntrepriseMembreController) :
 *   - chaque compte est créé par CompteAdminService : mot de passe par défaut
 *     (User::MOT_DE_PASSE_PAR_DEFAUT), à changer à la 1re connexion, e-mail considéré comme vérifié ;
 *   - un particulier a sa ligne dans « particuliers » (téléphone obligatoire, date de naissance facultative) ;
 *   - une entreprise a sa ligne dans « entreprises » (raison sociale, siège, contact principal obligatoires) ;
 *   - un formateur n'a pas de profil ; les comptes ADMINISTRATEURS ne s'importent pas
 *     (ils se créent un par un par le super-admin, avec leur profil de droits) ;
 *   - un particulier n'est membre que d'UNE entreprise : le rattacher à une autre le transfère.
 *
 * Deux modes :
 *   - importerUtilisateurs() : « Gestion des utilisateurs » (tous rôles sauf admin, colonne « role ») ;
 *   - importerMembres()      : page d'une entreprise (uniquement des particuliers, tous membres de CETTE entreprise).
 *
 * Adresse e-mail déjà inscrite :
 *   - si la ligne demande un rattachement à une entreprise et que le compte est un particulier,
 *     il devient membre de cette entreprise (comme « Ajouter des membres ») ;
 *   - sinon la ligne est simplement ignorée (comptée comme doublon), le compte existant n'est pas modifié.
 *
 * Principe « tout ou rien » (comme QuestionCsvImporter) : si UNE ligne est invalide,
 * rien n'est enregistré et toutes les erreurs sont renvoyées avec leur numéro de ligne.
 */
class UtilisateurCsvImporter
{
    // Rôles importables et les mots acceptés dans la colonne « role » (après normalisation, sans accents)
    private const ROLES = [
        'particulier' => ['particulier', 'stagiaire', 'apprenant', 'apprenante'],
        'entreprise'  => ['entreprise', 'societe', 'client_entreprise'],
        'formateur'   => ['formateur', 'formatrice'],
    ];

    // En-têtes reconnus (après normalisation) => champ interne
    private const ENTETES = [
        'nom' => 'name', 'name' => 'name', 'nom_complet' => 'name', 'nom_et_prenom' => 'name', 'nom_prenom' => 'name',
        'email' => 'email', 'e_mail' => 'email', 'mail' => 'email', 'adresse_email' => 'email', 'adresse_e_mail' => 'email', 'courriel' => 'email',
        'role' => 'role', 'type' => 'role', 'type_de_compte' => 'role', 'profil' => 'role',
        'telephone' => 'telephone', 'tel' => 'telephone', 'phone' => 'telephone',
        'date_de_naissance' => 'date_de_naissance', 'date_naissance' => 'date_de_naissance', 'naissance' => 'date_de_naissance',
        'raison_sociale' => 'raison_sociale', 'societe' => 'raison_sociale',
        'adresse' => 'adresse', 'siege' => 'adresse', 'siege_social' => 'adresse',
        'contact_principal' => 'contact_principal', 'contact' => 'contact_principal',
        'secteur_activite' => 'secteur_activite', 'secteur' => 'secteur_activite',
        'entreprise' => 'entreprise', 'membre_de' => 'entreprise', 'entreprise_membre' => 'entreprise',
    ];

    private const REGEX_TELEPHONE = '/^\+[1-9]\d{6,14}$/';

    public function __construct(private CompteAdminService $comptes)
    {
    }

    /**
     * Import depuis « Gestion des utilisateurs ».
     *
     * @return array{crees:int, rattaches:int, transferes:int, ignores:int, erreurs:array<int,string>}
     */
    public function importerUtilisateurs(string $chemin): array
    {
        return $this->importer($chemin, null);
    }

    /**
     * Import des membres d'UNE entreprise (page de l'entreprise) : uniquement des particuliers.
     *
     * @return array{crees:int, rattaches:int, transferes:int, ignores:int, erreurs:array<int,string>}
     */
    public function importerMembres(string $chemin, Entreprise $entreprise): array
    {
        return $this->importer($chemin, $entreprise);
    }

    // ------------------------------------------------------------------
    // Déroulement commun : lecture -> analyse (sans écriture) -> enregistrement en une transaction
    // ------------------------------------------------------------------

    private function importer(string $chemin, ?Entreprise $entrepriseCible): array
    {
        $analyse = $this->analyser($this->lireLignes($chemin), $entrepriseCible);

        $resultat = [
            'crees' => 0, 'rattaches' => 0, 'transferes' => 0,
            'ignores' => $analyse['ignores'], 'erreurs' => $analyse['erreurs'],
        ];

        if ($analyse['erreurs']) {
            return $resultat;   // tout ou rien : aucune écriture
        }

        $idsRoles = Role::pluck('id', 'nom');

        // Transaction : si une seule création échoue, tout est annulé (pas d'import à moitié fait)
        DB::transaction(function () use ($analyse, $idsRoles, &$resultat) {
            // Entreprises créées par CE fichier : clé normalisée de la raison sociale => id
            $entreprisesCreees = [];

            // 1) Les comptes ENTREPRISE d'abord : un particulier du même fichier peut en devenir membre
            foreach ($analyse['lignes'] as $ligne) {
                if ($ligne['action'] !== 'creer' || $ligne['role'] !== 'entreprise') {
                    continue;
                }

                $entreprise = Entreprise::create([
                    'raison_sociale' => $ligne['raison_sociale'],
                    'adresse' => $ligne['adresse'],
                    'contact_principal' => $ligne['contact_principal'],
                    'secteur_activite' => $ligne['secteur_activite'],
                ]);
                $entreprisesCreees[$this->cle($ligne['raison_sociale'])] = $entreprise->id;

                $this->comptes->creer([
                    'name' => $ligne['name'],
                    'email' => $ligne['email'],
                    'role_id' => $idsRoles['entreprise'],
                    'entreprise_id' => $entreprise->id,
                ]);
                $resultat['crees']++;
            }

            // 2) Les autres lignes, dans l'ordre du fichier
            foreach ($analyse['lignes'] as $ligne) {
                // Entreprise de rattachement : existante (id) ou créée plus haut dans ce fichier (clé)
                $entrepriseId = $ligne['entreprise_id']
                    ?? ($ligne['entreprise_fichier'] !== null ? $entreprisesCreees[$ligne['entreprise_fichier']] : null);

                if ($ligne['action'] === 'rattacher') {
                    // Particulier déjà inscrit : il devient membre (et quitte son ancienne entreprise)
                    $profil = Particulier::findOrFail($ligne['particulier_id']);
                    if ($profil->entreprise_id !== null && (int) $profil->entreprise_id !== (int) $entrepriseId) {
                        $resultat['transferes']++;
                    }
                    $profil->update(['entreprise_id' => $entrepriseId]);
                    $resultat['rattaches']++;
                    continue;
                }

                if ($ligne['role'] === 'particulier') {
                    $profil = Particulier::create([
                        'telephone' => $ligne['telephone'],
                        'date_de_naissance' => $ligne['date_de_naissance'],
                        'entreprise_id' => $entrepriseId,
                    ]);
                    $this->comptes->creer([
                        'name' => $ligne['name'],
                        'email' => $ligne['email'],
                        'role_id' => $idsRoles['particulier'],
                        'particulier_id' => $profil->id,
                    ]);
                    $resultat['crees']++;
                } elseif ($ligne['role'] === 'formateur') {
                    $this->comptes->creer([
                        'name' => $ligne['name'],
                        'email' => $ligne['email'],
                        'role_id' => $idsRoles['formateur'],
                    ]);
                    $resultat['crees']++;
                }
                // 'entreprise' : déjà créée à l'étape 1
            }
        });

        return $resultat;
    }

    /**
     * Partie « analyse » : vérifie chaque ligne sans rien écrire en base.
     * Renvoie les lignes prêtes à enregistrer, le nombre de doublons ignorés et les erreurs.
     *
     * @param array<int,array<int,?string>> $lignes  lignes du CSV (la 1re = en-têtes)
     */
    public function analyser(array $lignes, ?Entreprise $entrepriseCible = null): array
    {
        $resultat = ['lignes' => [], 'ignores' => 0, 'erreurs' => []];
        $modeMembres = $entrepriseCible !== null;

        // Lignes totalement vides ignorées (fréquent en fin de fichier Excel)
        $lignes = array_filter($lignes, fn ($l) => collect($l)->contains(fn ($c) => trim((string) $c) !== ''));
        if (! $lignes) {
            $resultat['erreurs'][] = 'Le fichier est vide.';
            return $resultat;
        }

        // En-têtes retirés SANS réindexer, pour garder les vrais numéros de ligne
        $numeroEntete = array_key_first($lignes);
        $colonnes = $this->lireEntetes($lignes[$numeroEntete]);
        unset($lignes[$numeroEntete]);

        foreach (['name' => 'nom', 'email' => 'email'] as $champ => $libelle) {
            if (! isset($colonnes[$champ])) {
                $resultat['erreurs'][] = "Colonne « {$libelle} » introuvable dans la première ligne.";
            }
        }
        if ($modeMembres && ! isset($colonnes['telephone'])) {
            $resultat['erreurs'][] = 'Colonne « telephone » introuvable dans la première ligne.';
        }
        if (! $lignes) {
            $resultat['erreurs'][] = 'Le fichier ne contient aucun utilisateur (seulement la ligne des en-têtes).';
        }
        if ($resultat['erreurs']) {
            return $resultat;
        }

        // Données de référence chargées UNE fois (pas une requête par ligne)
        $comptesExistants = User::with(['role', 'particulier'])->get(['id', 'email', 'role_id', 'particulier_id'])
            ->keyBy(fn (User $u) => mb_strtolower($u->email));
        $indexEntreprises = $this->indexEntreprises();

        // Raisons sociales des entreprises créées par ce fichier (mode utilisateurs uniquement)
        $entreprisesDuFichier = [];
        if (! $modeMembres) {
            foreach ($lignes as $ligne) {
                // (une ligne entreprise dont l'e-mail existe déjà sera ignorée : elle ne crée donc rien)
                $emailLigne = mb_strtolower($this->valeur($ligne, $colonnes, 'email'));
                if ($this->role($this->valeur($ligne, $colonnes, 'role')) === 'entreprise' && ! isset($comptesExistants[$emailLigne])) {
                    $raison = $this->valeur($ligne, $colonnes, 'raison_sociale');
                    if ($raison !== '') {
                        $cle = $this->cle($raison);
                        $entreprisesDuFichier[$cle] = ($entreprisesDuFichier[$cle] ?? 0) + 1;
                    }
                }
            }
        }

        $emailsVus = [];

        foreach ($lignes as $numero => $ligne) {
            $ligneAffichee = $numero + 1;   // numéro comme dans Excel
            // Fermeture classique avec « & » : une fn fléchée copierait $resultat et perdrait les erreurs
            $erreur = function (string $m) use (&$resultat, $ligneAffichee) {
                $resultat['erreurs'][] = "Ligne {$ligneAffichee} : {$m}";
            };

            // --- Rôle ---
            if ($modeMembres) {
                $role = 'particulier';   // un membre d'entreprise est toujours un particulier
            } else {
                $texteRole = $this->valeur($ligne, $colonnes, 'role');
                // Colonne absente ou vide : particulier (cas le plus fréquent)
                $role = $texteRole === '' ? 'particulier' : $this->role($texteRole);
                if ($role === 'admin') {
                    $erreur("les comptes administrateurs ne s'importent pas : créez-les un par un dans « Gestion des utilisateurs ».");
                    continue;
                }
                if ($role === null) {
                    $erreur("rôle « {$texteRole} » inconnu (utilisez particulier, entreprise ou formateur).");
                    continue;
                }
            }

            // --- Nettoyage des valeurs (mêmes normalisations que les formulaires) ---
            $donnees = [
                'name' => $this->valeur($ligne, $colonnes, 'name'),
                'email' => mb_strtolower($this->valeur($ligne, $colonnes, 'email')),
                'telephone' => $this->telephone($this->valeur($ligne, $colonnes, 'telephone')),
                'date_de_naissance' => $this->valeur($ligne, $colonnes, 'date_de_naissance'),
                'raison_sociale' => $this->valeur($ligne, $colonnes, 'raison_sociale'),
                'adresse' => $this->valeur($ligne, $colonnes, 'adresse'),
                'contact_principal' => $this->telephone($this->valeur($ligne, $colonnes, 'contact_principal')),
                'secteur_activite' => $this->valeur($ligne, $colonnes, 'secteur_activite'),
            ];

            // --- E-mail en double DANS le fichier ---
            if ($donnees['email'] !== '' && isset($emailsVus[$donnees['email']])) {
                $erreur("l'adresse « {$donnees['email']} » apparaît déjà ligne {$emailsVus[$donnees['email']]}.");
                continue;
            }
            $emailsVus[$donnees['email']] = $ligneAffichee;

            // Date : JJ/MM/AAAA (Excel français) ou AAAA-MM-JJ acceptées, enregistrée en AAAA-MM-JJ
            if ($donnees['date_de_naissance'] !== '') {
                $date = $this->date($donnees['date_de_naissance']);
                if ($date === null) {
                    $erreur("date de naissance « {$donnees['date_de_naissance']} » invalide (format attendu : JJ/MM/AAAA).");
                    continue;
                }
                $donnees['date_de_naissance'] = $date;
            }

            // --- Entreprise de rattachement (particulier uniquement) ---
            $entrepriseId = null;
            $entrepriseFichier = null;
            if ($modeMembres) {
                $entrepriseId = $entrepriseCible->id;
            } elseif ($role === 'particulier') {
                $texteEntreprise = $this->valeur($ligne, $colonnes, 'entreprise');
                if ($texteEntreprise !== '') {
                    $cle = $this->cle($texteEntreprise);
                    $enBase = $indexEntreprises[$cle] ?? [];
                    $dansFichier = $entreprisesDuFichier[$cle] ?? 0;

                    if (count($enBase) + $dansFichier === 0) {
                        $erreur("entreprise « {$texteEntreprise} » introuvable (raison sociale exacte ou identifiant).");
                        continue;
                    }
                    if (count($enBase) + $dansFichier > 1) {
                        $erreur("plusieurs entreprises s'appellent « {$texteEntreprise} » : indiquez plutôt son identifiant.");
                        continue;
                    }
                    if ($enBase) {
                        $entrepriseId = $enBase[0];
                    } else {
                        $entrepriseFichier = $cle;
                    }
                }
            }

            // --- Compte déjà inscrit avec cette adresse ---
            $existant = $comptesExistants[$donnees['email']] ?? null;
            if ($existant) {
                $veutRattacher = $entrepriseId !== null || $entrepriseFichier !== null;

                if (! $veutRattacher) {
                    $resultat['ignores']++;   // déjà inscrit : on ne modifie pas son compte
                    continue;
                }
                if ($existant->role?->nom !== 'particulier' || ! $existant->particulier_id) {
                    $erreur("« {$donnees['email']} » est déjà inscrit mais n'est pas un particulier : il ne peut pas être membre d'une entreprise.");
                    continue;
                }

                // Déjà membre de CETTE entreprise : rien à faire
                if ($entrepriseId !== null && (int) $existant->particulier?->entreprise_id === (int) $entrepriseId) {
                    $resultat['ignores']++;
                    continue;
                }

                $resultat['lignes'][] = [
                    'action' => 'rattacher',
                    'role' => 'particulier',
                    'particulier_id' => $existant->particulier_id,
                    'entreprise_id' => $entrepriseId,
                    'entreprise_fichier' => $entrepriseFichier,
                ];
                continue;
            }

            // --- Validation : mêmes règles et messages que la création manuelle ---
            $validation = Validator::make($donnees, $this->regles($role), $this->messages());
            if ($validation->fails()) {
                $erreur(implode(' ', $validation->errors()->all()));
                continue;
            }

            $resultat['lignes'][] = [
                'action' => 'creer',
                'role' => $role,
                'name' => $donnees['name'],
                'email' => $donnees['email'],
                'telephone' => $donnees['telephone'] ?: null,
                'date_de_naissance' => $donnees['date_de_naissance'] ?: null,
                'raison_sociale' => $donnees['raison_sociale'] ?: null,
                'adresse' => $donnees['adresse'] ?: null,
                'contact_principal' => $donnees['contact_principal'] ?: null,
                'secteur_activite' => $donnees['secteur_activite'] ?: null,
                'entreprise_id' => $entrepriseId,
                'entreprise_fichier' => $entrepriseFichier,
            ];
        }

        return $resultat;
    }

    // Règles par rôle : reprises de UserController::valider() et AdminEntrepriseMembreController
    private function regles(string $role): array
    {
        $regles = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],   // l'unicité est vérifiée à part (doublons)
        ];

        if ($role === 'particulier') {
            $regles['telephone'] = ['required', 'string', 'max:20', 'regex:' . self::REGEX_TELEPHONE];
            $regles['date_de_naissance'] = ['nullable', 'date', 'before_or_equal:today'];
        }

        if ($role === 'entreprise') {
            $regles['raison_sociale'] = ['required', 'string', 'max:255'];
            $regles['adresse'] = ['required', 'string', 'max:255'];
            $regles['contact_principal'] = ['required', 'string', 'max:20', 'regex:' . self::REGEX_TELEPHONE];
            $regles['secteur_activite'] = ['nullable', 'string', 'max:255'];
        }

        return $regles;
    }

    private function messages(): array
    {
        return [
            'name.required' => 'le nom et le prénom sont obligatoires.',
            'email.required' => "l'adresse e-mail est obligatoire.",
            'email.email' => "l'adresse e-mail n'est pas valide.",
            'telephone.required' => 'le téléphone est obligatoire pour un particulier.',
            'telephone.regex' => 'le téléphone doit être au format international, par exemple +24177123456.',
            'date_de_naissance.before_or_equal' => 'la date de naissance ne peut pas être dans le futur.',
            'raison_sociale.required' => 'la raison sociale est obligatoire pour une entreprise.',
            'adresse.required' => 'le siège social (colonne « adresse ») est obligatoire pour une entreprise.',
            'contact_principal.required' => 'le contact principal est obligatoire pour une entreprise.',
            'contact_principal.regex' => 'le contact principal doit être au format international, par exemple +24177123456.',
            'max' => 'la valeur de « :attribute » est trop longue.',
        ];
    }

    // ------------------------------------------------------------------
    // Outils de lecture et de normalisation
    // ------------------------------------------------------------------

    // Associe chaque en-tête reconnu à son numéro de colonne
    private function lireEntetes(array $entetes): array
    {
        $colonnes = [];
        foreach ($entetes as $index => $entete) {
            $champ = self::ENTETES[$this->cle((string) $entete)] ?? null;
            if ($champ !== null && ! isset($colonnes[$champ])) {
                $colonnes[$champ] = $index;
            }
        }

        return $colonnes;
    }

    // Valeur d'une cellule, nettoyée (chaîne vide si la colonne n'existe pas)
    private function valeur(array $ligne, array $colonnes, string $champ): string
    {
        return isset($colonnes[$champ]) ? trim((string) ($ligne[$colonnes[$champ]] ?? '')) : '';
    }

    // « Stagiaire » -> particulier ; « admin » -> admin (refusé plus haut) ; inconnu -> null
    private function role(string $texte): ?string
    {
        $cle = $this->cle($texte);
        // Tous les profils administrateurs (Role::ADMINS : super_admin, admin_centre, assistant)
        // sont reconnus ici pour afficher le bon message (« ne s'importent pas ») au lieu de « rôle inconnu »
        $profilsAdmin = array_map(fn ($r) => $this->cle($r), \App\Models\Role::ADMINS);
        if (in_array($cle, ['admin', 'administrateur', 'administratrice'], true) || in_array($cle, $profilsAdmin, true)) {
            return 'admin';
        }
        foreach (self::ROLES as $role => $synonymes) {
            if (in_array($cle, $synonymes, true)) {
                return $role;
            }
        }

        return null;
    }

    // « +241 77 12 34 56 » -> « +24177123456 » ; « 0024177... » -> « +24177... » ;
    // « 24177123456 » (le « + » supprimé par Excel) -> « +24177123456 »
    private function telephone(string $numero): string
    {
        $numero = preg_replace('/[\s.\-()]/', '', $numero);
        if (str_starts_with($numero, '00')) {
            $numero = '+' . substr($numero, 2);
        } elseif ($numero !== '' && ctype_digit($numero) && ! str_starts_with($numero, '0')) {
            $numero = '+' . $numero;
        }

        return $numero;
    }

    // JJ/MM/AAAA, JJ-MM-AAAA, JJ.MM.AAAA ou AAAA-MM-JJ -> AAAA-MM-JJ ; null si la date n'existe pas
    private function date(string $texte): ?string
    {
        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!' . $format, $texte);
            } catch (\Throwable) {
                continue;   // ce format ne correspond pas : on essaie le suivant
            }
            // createFromFormat accepte « 31/02 » en le reportant au mois suivant : on revérifie
            if ($date && $date->format($format) === $texte) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    // Raison sociale normalisée => liste des ids (plusieurs si homonymes) ; l'id seul est aussi accepté
    private function indexEntreprises(): array
    {
        $index = [];
        foreach (Entreprise::select('id', 'raison_sociale')->get() as $entreprise) {
            $index[$this->cle((string) $entreprise->raison_sociale)][] = $entreprise->id;
            $index[(string) $entreprise->id] = [$entreprise->id];
        }

        return $index;
    }

    // « Société Générale » -> « societe_generale » (comparaison sans accents ni majuscules)
    private function cle(string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($texte))), '_');
    }

    // Lit le fichier : BOM, encodage (UTF-8 ou Windows-1252 d'Excel) et séparateur ; , ou tabulation
    // (même lecture que QuestionCsvImporter)
    private function lireLignes(string $chemin): array
    {
        $contenu = (string) file_get_contents($chemin);
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu);

        if (! mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        // Séparateur = celui qui apparaît le plus dans la première ligne
        $premiere = strtok($contenu, "\r\n") ?: '';
        $separateurs = [';' => substr_count($premiere, ';'), ',' => substr_count($premiere, ','), "\t" => substr_count($premiere, "\t")];
        arsort($separateurs);
        $separateur = array_key_first($separateurs);

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);

        $lignes = [];
        // dernier paramètre '' : pas de caractère d'échappement (obsolète en PHP 8.4+)
        while (($ligne = fgetcsv($flux, 0, $separateur, '"', '')) !== false) {
            $lignes[] = $ligne;
        }
        fclose($flux);

        return $lignes;
    }
}
