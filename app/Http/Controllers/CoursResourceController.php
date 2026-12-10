<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Cours;
use App\Models\CoursResource;
use App\Support\NomFichier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

class CoursResourceController extends Controller
{
    /**
     * Extensions des documents acceptés.
     */
    public const EXTENSIONS_DOCUMENTS = [   // public : aussi utilisée par les pages (contrôle avant l'envoi)
        'pdf',
        'doc',
        'docx',
        'ppt',
        'pptx',
        'xls',
        'xlsx',
        'jpg',
        'jpeg',
        'png',
    ];

    /**
     * Extensions des vidéos acceptées.
     */
    public const EXTENSIONS_VIDEOS = [
        'mp4',
        'webm',
        'ogg',
        'mov',
        'avi',
        'mkv',
    ];

    /**
     * Ajouter une ressource au cours.
     */
    public function store(Request $request, Cours $cours)
    {

        // Admin : toujours autorisé. Formateur : seulement pour un cours dont il anime une classe.
        $this->autoriserDepot($cours);

        $data = $request->validate([
            'type' => [
                'required',
                'in:fichier,video,lien',
            ],

            'titre' => [
                'required',
                'string',
                'max:255',
            ],

            'video_source' => [
                'required_if:type,video',
                'nullable',
                'in:upload,url',
            ],

            'fichier' => [
                'required_if:type,fichier',
                'nullable',
                'file',
                'max:512000',
            ],

            'url' => [
                'required_if:type,lien',
                'nullable',
                'url',
                'max:2048',
            ],
        ], [
            'fichier.required_if' => 'Choisissez le document à déposer.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 500 Mo.',
            'url.required_if' => "Indiquez l'adresse (URL) du lien.",
            'url.url' => "L'adresse doit être une URL valide (https://…).",
            'video_source.required_if' => 'Choisissez la source de la vidéo.',
        ]);

        /*
        |--------------------------------------------------------------------------
        | DOCUMENT
        |--------------------------------------------------------------------------
        */

        if ($data['type'] === 'fichier') {

            $fichier = $request->file('fichier');

            $extension = strtolower(
                $fichier->getClientOriginalExtension()
            );

            // Extension refusée : retour au formulaire avec le message (affiché en pop-up), plus de page d'erreur 422
            $this->verifierExtension($extension, self::EXTENSIONS_DOCUMENTS, 'document');

            // Les fichiers restent privés et ne sont servis qu'après vérification des droits.
            $chemin = $this->stockerFichier($fichier, $cours);

            CoursResource::create([
                'cours_id' => $cours->id,
                'type' => 'fichier',
                'titre' => $data['titre'],
                'chemin' => $chemin,
                'url' => null,
                'extension' => $extension,
                'taille' => $fichier->getSize(),
            ]);

            return redirect()
                ->to($this->urlRetour($cours, $request->boolean('fenetre')))
                ->with('success', 'Document ajouté avec succès.');
        }

        /*
        |--------------------------------------------------------------------------
        | VIDÉO
        |--------------------------------------------------------------------------
        */

        if ($data['type'] === 'video') {

            /*
            |--------------------------------------------------------------------------
            | VIDÉO IMPORTÉE
            |--------------------------------------------------------------------------
            */

            if ($data['video_source'] === 'upload') {

                $request->validate([
                    'fichier' => [
                        'required',
                        'file',
                        'max:512000',
                    ],
                ], [
                    'fichier.required' => 'Choisissez le fichier vidéo à importer.',
                    'fichier.max' => 'La vidéo ne doit pas dépasser 500 Mo.',
                ]);

                $fichier = $request->file('fichier');

                $extension = strtolower(
                    $fichier->getClientOriginalExtension()
                );

                $this->verifierExtension($extension, self::EXTENSIONS_VIDEOS, 'vidéo');

                $chemin = $this->stockerFichier($fichier, $cours);

                CoursResource::create([
                    'cours_id' => $cours->id,
                    'type' => 'video',
                    'titre' => $data['titre'],
                    'chemin' => $chemin,
                    'url' => null,
                    'extension' => $extension,
                    'taille' => $fichier->getSize(),
                ]);

                return redirect()
                    ->to($this->urlRetour($cours, $request->boolean('fenetre')))
                    ->with('success', 'Vidéo ajoutée avec succès.');
            }

            /*
            |--------------------------------------------------------------------------
            | VIDÉO EXTERNE
            |--------------------------------------------------------------------------
            */

            if ($data['video_source'] === 'url') {

                $request->validate([
                    'url' => [
                        'required',
                        'url',
                        'max:2048',
                    ],
                ]);

                CoursResource::create([
                    'cours_id' => $cours->id,
                    'type' => 'video',
                    'titre' => $data['titre'],
                    'chemin' => null,
                    'url' => $data['url'],
                    'extension' => null,
                    'taille' => null,
                ]);

                return redirect()
                    ->to($this->urlRetour($cours, $request->boolean('fenetre')))
                    ->with('success','Vidéo externe ajoutée avec succès.'
                    );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | LIEN EXTERNE
        |--------------------------------------------------------------------------
        */

        if ($data['type'] === 'lien') {

            CoursResource::create([
                'cours_id' => $cours->id,
                'type' => 'lien',
                'titre' => $data['titre'],
                'chemin' => null,
                'url' => $data['url'],
                'extension' => null,
                'taille' => null,
            ]);

            return redirect()
                ->to($this->urlRetour($cours, $request->boolean('fenetre')))
                ->with('success', 'Lien ajouté avec succès.');
        }

        abort(
            422,
            'Type de ressource invalide.'
        );
    }

    /**
     * Extension non prise en compte : erreur de validation sur « fichier » (retour au formulaire,
     * message en pop-up) au lieu d'une page d'erreur 422.
     */
    private function verifierExtension(string $extension, array $acceptees, string $genre): void
    {
        if (in_array($extension, $acceptees, true)) {
            return;
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'fichier' => ($extension !== ''
                    ? "L'extension « .{$extension} » n'est pas prise en compte pour un(e) {$genre}."
                    : "Ce fichier n'a pas d'extension : il n'est pas pris en compte.")
                . ' Extensions acceptées : .' . implode(', .', $acceptees) . '.',
        ]);
    }

    /**
     * Supprimer une ressource du cours.
     */
    public function destroy(
        Cours $cours,
        CoursResource $resource
    ) {
        abort_unless(
            $resource->cours_id === $cours->id,
            404
        );

        /*
        |--------------------------------------------------------------------------
        | Suppression du fichier physique
        |--------------------------------------------------------------------------
        */

        if ($resource->chemin) {

            Storage::disk('local')->delete(
                $resource->chemin
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Suppression de la ressource en base
        |--------------------------------------------------------------------------
        */

        $resource->delete();

        return redirect()
            ->route('admin.cours.contenus', $cours)
            ->with(
                'success',
                'Ressource supprimée avec succès.'
            );
    }

    /**
     * Le formateur connecté anime-t-il au moins une classe de ce cours ?
     */
    private function estFormateurDuCours(Cours $cours): bool
    {
        $user = Auth::user();

        return $user
            && $user->role?->nom === 'formateur'
            && Classe::where('formateur_id', $user->id)
                ->where('cours_id', $cours->id)
                ->exists();
    }

    /**
     * Autorise le dépôt d'un support : administrateur, ou formateur du cours.
     */
    private function autoriserDepot(Cours $cours): void
    {
        if (Auth::user()->estAdmin()) {
            return;
        }

        abort_unless(
            $this->estFormateurDuCours($cours),
            403,
            'Vous n\'animez aucune classe de ce cours.'
        );
    }

    /**
     * Où renvoyer l'utilisateur après un dépôt/suppression :
     * l'admin retourne sur la gestion des contenus, le formateur sur sa page de supports.
     */
    private function urlRetour(Cours $cours, bool $fenetre = false): string
    {
        if (Auth::user()->role?->nom === 'formateur') {
            return route(
                'cours.resources.formateur.index',
                $fenetre ? ['cours' => $cours, 'fenetre' => 1] : $cours
            );
        }

        return route('admin.cours.contenus', $cours);
    }

    /**
     * Enregistrer un fichier privé avec un nom reconnaissable dans le dossier du cours.
     */
    private function stockerFichier(
        UploadedFile $fichier,
        Cours $cours
    ): string {
        $chemin = $fichier->storeAs(
            'cours_resources/' . $cours->id,
            NomFichier::pourStockage($fichier),
            'local'
        );

        if ($chemin === false) {
            throw new \RuntimeException('Le fichier de la ressource n’a pas pu être enregistré.');
        }

        return $chemin;
    }

    /**
     * Vérifier que l'utilisateur peut accéder
     * à une ressource du cours.
     */
    private function verifierAcces(
        Cours $cours,
        CoursResource $resource
    ): void {
        abort_unless(
            $resource->cours_id === $cours->id,
            404
        );

        $user = Auth::user();

        /*
        |--------------------------------------------------------------------------
        | ADMINISTRATEUR
        |--------------------------------------------------------------------------
        */

        if ($user->estAdmin()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | FORMATEUR DU COURS
        |--------------------------------------------------------------------------
        | Le formateur doit pouvoir relire ce qu'il dépose, sans être "inscrit payé".
        */

        if ($this->estFormateurDuCours($cours)) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | VÉRIFICATION INSCRIPTION + PAIEMENT
        |--------------------------------------------------------------------------
        */

        $estInscritPaye = $user->inscriptions()
            ->whereHas('classe', function ($query) use ($cours) {
                $query->where(
                    'cours_id',
                    $cours->id
                );
            })
            ->whereHas('paiement')
            ->exists();

        abort_unless(
            $estInscritPaye,
            403,
            'Vous devez être inscrit et avoir payé une classe de ce cours pour accéder à ce contenu.'
        );
    }

    /**
     * Consulter une ressource.
     */
    public function voir(
        Cours $cours,
        CoursResource $resource
    ) {
        $this->verifierAcces(
            $cours,
            $resource
        );

        /*
        |--------------------------------------------------------------------------
        | VIDÉO IMPORTÉE
        |--------------------------------------------------------------------------
        */

        if (
            $resource->type === 'video' &&
            $resource->chemin
        ) {

            return response()->file(
                Storage::disk('local')->path(
                    $resource->chemin
                )
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VIDÉO EXTERNE
        |--------------------------------------------------------------------------
        */

        if (
            $resource->type === 'video' &&
            $resource->url
        ) {

            return redirect()->away(
                $resource->url
            );
        }

        /*
        |--------------------------------------------------------------------------
        | LIEN EXTERNE
        |--------------------------------------------------------------------------
        */

        if (
            $resource->type === 'lien' &&
            $resource->url
        ) {

            return redirect()->away(
                $resource->url
            );
        }

        /*
        |--------------------------------------------------------------------------
        | DOCUMENT
        |--------------------------------------------------------------------------
        */

        if (
            $resource->type === 'fichier' &&
            $resource->chemin
        ) {

            return Storage::disk('local')->response(
                $resource->chemin
            );
        }

        abort(404);
    }

    /**
     * Télécharger une ressource.
     */
    public function download(
        Cours $cours,
        CoursResource $resource
    ) {
        $this->verifierAcces(
            $cours,
            $resource
        );

        abort_unless(
            $resource->chemin,
            404
        );

        return Storage::disk('local')->download(
            $resource->chemin,
            $resource->titre . '.' . $resource->extension
        );
    }
}