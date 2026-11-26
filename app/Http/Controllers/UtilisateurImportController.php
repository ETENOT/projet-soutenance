<?php

// app/Http/Controllers/UtilisateurImportController.php

namespace App\Http\Controllers;

use App\Models\Entreprise;
use App\Models\User;
use App\Services\UtilisateurCsvImporter;
use Illuminate\Http\Request;

/**
 * Import en masse de comptes depuis un fichier CSV (administrateur) :
 *  - « Gestion des utilisateurs » : particuliers, entreprises et formateurs (routes admin.users.import*) ;
 *  - page d'une entreprise : ses membres, qui sont des particuliers (routes admin.entreprises.membres.import*).
 *
 * Toute la logique (validation, création des comptes, rattachement) est dans UtilisateurCsvImporter,
 * qui crée les comptes avec CompteAdminService comme la création manuelle.
 * Droits : routes admin.users.* (module « utilisateurs ») et admin.entreprises.* (module « entreprises »),
 * vérifiés par le middleware DroitAdmin (GET = lecture, POST = gestion).
 */
class UtilisateurImportController extends Controller
{
    // Taille maximale du fichier (Ko) et nombre maximum d'erreurs affichées
    private const TAILLE_MAX_KO = 2048;
    private const MAX_ERREURS_AFFICHEES = 50;

    public function __construct(private UtilisateurCsvImporter $importer)
    {
    }

    // ------------------------------------------------------------------
    // Gestion des utilisateurs
    // ------------------------------------------------------------------

    public function form()
    {
        return view('users.import', ['entreprise' => null]);
    }

    public function traiter(Request $request)
    {
        $this->validerFichier($request);

        $resultat = $this->importer->importerUtilisateurs($request->file('fichier')->getRealPath());

        if ($resultat['erreurs']) {
            return $this->retourErreurs($resultat);
        }

        return redirect()->route('admin.users.index')->with('success', $this->messageSucces($resultat));
    }

    public function modele()
    {
        return $this->telechargerCsv('modele_import_utilisateurs.csv', [
            ['nom', 'email', 'role', 'telephone', 'date_de_naissance', 'entreprise', 'raison_sociale', 'adresse', 'contact_principal', 'secteur_activite'],
            ['Jean Mba', 'jean.mba@exemple.ga', 'particulier', '+24177123456', '15/03/1995', '', '', '', '', ''],
            ['Société Exemple', 'contact@exemple.ga', 'entreprise', '', '', '', 'Société Exemple', 'Libreville, Glass', '+24174123456', 'Banque'],
            ['Awa Ndong', 'awa.ndong@exemple.ga', 'particulier', '+24166123456', '', 'Société Exemple', '', '', '', ''],
            ['Paul Obiang', 'paul.obiang@exemple.ga', 'formateur', '', '', '', '', '', '', ''],
        ]);
    }

    // ------------------------------------------------------------------
    // Membres d'une entreprise
    // ------------------------------------------------------------------

    public function formMembres(Entreprise $entreprise)
    {
        return view('users.import', ['entreprise' => $entreprise]);
    }

    public function traiterMembres(Request $request, Entreprise $entreprise)
    {
        $this->validerFichier($request);

        $resultat = $this->importer->importerMembres($request->file('fichier')->getRealPath(), $entreprise);

        if ($resultat['erreurs']) {
            return $this->retourErreurs($resultat);
        }

        return redirect()->route('admin.entreprises.show', $entreprise)
            ->with('success', $this->messageSucces($resultat, $entreprise));
    }

    public function modeleMembres(Entreprise $entreprise)
    {
        return $this->telechargerCsv('modele_import_membres.csv', [
            ['nom', 'email', 'telephone', 'date_de_naissance'],
            ['Jean Mba', 'jean.mba@exemple.ga', '+24177123456', '15/03/1995'],
            ['Awa Ndong', 'awa.ndong@exemple.ga', '+24166123456', ''],
        ]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    private function validerFichier(Request $request): void
    {
        $request->validate([
            'fichier' => ['required', 'file', 'extensions:csv,txt', 'max:' . self::TAILLE_MAX_KO],
        ], [
            'fichier.required' => 'Choisissez un fichier CSV.',
            'fichier.extensions' => 'Le fichier doit être au format .csv.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 2 Mo.',
        ]);
    }

    // Au moins une erreur : RIEN n'a été enregistré, on réaffiche le formulaire avec la liste des erreurs
    private function retourErreurs(array $resultat)
    {
        return back()
            ->with('error', "Import annulé : aucun compte n'a été créé ni modifié.")
            ->with('import_erreurs', array_slice($resultat['erreurs'], 0, self::MAX_ERREURS_AFFICHEES))
            ->with('import_total_erreurs', count($resultat['erreurs']));
    }

    // « 12 compte(s) créé(s), 3 membre(s) rattaché(s)... Mot de passe temporaire : ... »
    private function messageSucces(array $r, ?Entreprise $entreprise = null): string
    {
        $parties = [];
        if ($r['crees'] > 0) {
            $parties[] = $r['crees'] . ' compte(s) créé(s)';
        }
        if ($r['rattaches'] > 0) {
            $texte = $r['rattaches'] . ' particulier(s) déjà inscrit(s) ajouté(s) comme membre(s)';
            if ($r['transferes'] > 0) {
                $texte .= ' (dont ' . $r['transferes'] . ' ayant quitté leur ancienne entreprise)';
            }
            $parties[] = $texte;
        }
        if ($r['ignores'] > 0) {
            $parties[] = $r['ignores'] . ' adresse(s) déjà inscrite(s) ignorée(s)';
        }

        $message = $parties ? ucfirst(implode(', ', $parties)) . '.' : 'Aucun nouveau compte à créer.';

        if ($entreprise && ($r['crees'] + $r['rattaches']) > 0) {
            $message .= ' Entreprise : « ' . $entreprise->raison_sociale . ' ».';
        }
        if ($r['crees'] > 0) {
            // Même information que la création manuelle d'un compte par l'admin
            $message .= ' Mot de passe temporaire : ' . User::MOT_DE_PASSE_PAR_DEFAUT . ' (à changer à la première connexion).';
        }

        return $message;
    }

    // Fichier modèle à remplir : séparateur « ; » + BOM UTF-8 pour s'ouvrir correctement dans Excel en français
    private function telechargerCsv(string $nomFichier, array $lignes)
    {
        return response()->streamDownload(function () use ($lignes) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            foreach ($lignes as $ligne) {
                fputcsv($sortie, $ligne, ';', '"', '');
            }
            fclose($sortie);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
