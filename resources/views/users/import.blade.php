{{--
    Import de comptes depuis un fichier CSV (UtilisateurImportController).
    Une seule vue pour les deux cas :
      - $entreprise = null : « Gestion des utilisateurs » (particuliers, entreprises, formateurs) ;
      - $entreprise        : membres de cette entreprise (particuliers uniquement).
--}}
@extends('layouts.master')

@section('title')
    {{ $entreprise ? 'Importer des membres' : 'Importer des utilisateurs' }}
@endsection

@section('content')
    @php
        // Adresses du formulaire et du modèle selon le cas
        $routeEnvoi = $entreprise ? route('admin.entreprises.membres.import.store', $entreprise) : route('admin.users.import.store');
        $routeModele = $entreprise ? route('admin.entreprises.membres.import.modele', $entreprise) : route('admin.users.import.modele');
        $routeRetour = $entreprise ? route('admin.entreprises.show', $entreprise) : route('admin.users.index');
    @endphp

    @component('components.breadcrumb')
        @slot('li_1')
            @if ($entreprise)
                <a href="{{ route('admin.entreprises.show', $entreprise) }}">{{ $entreprise->raison_sociale }}</a>
            @else
                <a href="{{ route('admin.users.index') }}">Gestion des utilisateurs</a>
            @endif
        @endslot
        @slot('title')
            {{ $entreprise ? 'Importer des membres (CSV)' : 'Importer des utilisateurs (CSV)' }}
        @endslot
    @endcomponent

    {{-- Erreurs de l'import : le fichier est refusé en entier tant qu'une ligne est invalide --}}
    @if (session('import_erreurs'))
        <div class="alert alert-danger">
            <strong>{{ session('import_total_erreurs') }} erreur(s) dans le fichier</strong> — corrigez-les puis réimportez :
            <ul class="mb-0 mt-2">
                @foreach (session('import_erreurs') as $erreur)
                    <li>{{ $erreur }}</li>
                @endforeach
            </ul>
            @if (session('import_total_erreurs') > count(session('import_erreurs')))
                <div class="mt-2 text-muted">… et {{ session('import_total_erreurs') - count(session('import_erreurs')) }} autre(s).</div>
            @endif
        </div>
    @endif

    <div class="row">
        {{-- ===== Formulaire d'envoi ===== --}}
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Fichier à importer</h5></div>
                <div class="card-body">
                    {{-- enctype obligatoire pour envoyer un fichier --}}
                    <form action="{{ $routeEnvoi }}" method="POST" enctype="multipart/form-data">
                        @csrf

                        <div class="mb-3">
                            <label for="fichier" class="form-label">Fichier CSV (2 Mo max)</label>
                            <input type="file" name="fichier" id="fichier" accept=".csv,.txt" data-extensions="csv,txt" data-taille-max-ko="2048"
                                   class="form-control @error('fichier') is-invalid @enderror" required>
                            @error('fichier')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Rappel de la règle des comptes créés par l'administrateur --}}
                        <div class="alert alert-info py-2 small">
                            <i class="ri-lock-password-line me-1"></i>
                            Chaque compte créé reçoit le mot de passe par défaut
                            <strong>{{ \App\Models\User::MOT_DE_PASSE_PAR_DEFAUT }}</strong>, à changer à sa première connexion.
                            Son adresse e-mail est considérée comme vérifiée.
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-success"><i class="ri-file-upload-line me-1"></i>Importer</button>
                            <a href="{{ $routeModele }}" class="btn btn-soft-primary">
                                <i class="ri-download-2-line me-1"></i>Télécharger le modèle
                            </a>
                            <a href="{{ $routeRetour }}" class="btn btn-light">Retour</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- ===== Format attendu ===== --}}
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Format du fichier</h5></div>
                <div class="card-body">
                    <p>La première ligne contient les en-têtes. Une ligne = un compte.</p>

                    @if ($entreprise)
                        {{-- ----- Membres d'une entreprise ----- --}}
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle">
                                <thead class="table-light">
                                    <tr><th>nom</th><th>email</th><th>telephone</th><th>date_de_naissance</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td>Jean Mba</td><td>jean.mba@exemple.ga</td><td>+24177123456</td><td>15/03/1995</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <ul class="mb-0">
                            <li>Chaque ligne crée un <strong>particulier</strong>, automatiquement membre de « {{ $entreprise->raison_sociale }} ».</li>
                            <li><strong>nom</strong>, <strong>email</strong> et <strong>telephone</strong> sont obligatoires ; <strong>date_de_naissance</strong> est facultative (JJ/MM/AAAA).</li>
                            <li>Adresse déjà inscrite par un <strong>particulier</strong> : il est simplement <strong>ajouté comme membre</strong>
                                (s'il était membre d'une autre entreprise, il la quitte). Une adresse d'un autre type de compte est refusée.</li>
                        </ul>
                    @else
                        {{-- ----- Gestion des utilisateurs ----- --}}
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle fs-12">
                                <thead class="table-light">
                                    <tr>
                                        <th>nom</th><th>email</th><th>role</th><th>telephone</th><th>date_de_naissance</th>
                                        <th>entreprise</th><th>raison_sociale</th><th>adresse</th><th>contact_principal</th><th>secteur_activite</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr><td>Jean Mba</td><td>jean.mba@exemple.ga</td><td>particulier</td><td>+24177123456</td><td>15/03/1995</td><td></td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>Société Exemple</td><td>contact@exemple.ga</td><td>entreprise</td><td></td><td></td><td></td><td>Société Exemple</td><td>Libreville</td><td>+24174123456</td><td>Banque</td></tr>
                                    <tr><td>Awa Ndong</td><td>awa@exemple.ga</td><td>particulier</td><td>+24166123456</td><td></td><td>Société Exemple</td><td></td><td></td><td></td><td></td></tr>
                                    <tr><td>Paul Obiang</td><td>paul@exemple.ga</td><td>formateur</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                                </tbody>
                            </table>
                        </div>

                        <ul class="mb-0">
                            <li><strong>nom</strong> et <strong>email</strong> sont toujours obligatoires.</li>
                            <li><strong>role</strong> : <code>particulier</code> (par défaut si vide), <code>entreprise</code> ou <code>formateur</code>.
                                Les comptes administrateurs ne s'importent pas : ils se créent un par un.</li>
                            <li><strong>Particulier</strong> : <strong>telephone</strong> obligatoire, <strong>date_de_naissance</strong> facultative (JJ/MM/AAAA).
                                <strong>entreprise</strong> (facultatif) : raison sociale exacte ou identifiant de l'entreprise dont il devient membre
                                (elle peut être créée par une ligne du même fichier).</li>
                            <li><strong>Entreprise</strong> : <strong>raison_sociale</strong>, <strong>adresse</strong> (siège social) et
                                <strong>contact_principal</strong> obligatoires ; <strong>secteur_activite</strong> facultatif.</li>
                            <li>Adresse e-mail déjà inscrite : la ligne est <strong>ignorée</strong> (le compte existant n'est pas modifié),
                                sauf pour un particulier avec une colonne <strong>entreprise</strong> remplie : il en devient membre.</li>
                        </ul>
                    @endif

                    <hr>
                    <ul class="mb-0 small text-muted">
                        <li>Téléphones au format international (<code>+24177123456</code>) ; les espaces sont retirés, et le « + » supprimé par Excel est rétabli.</li>
                        <li>Séparateur <code>;</code>, <code>,</code> ou tabulation détecté automatiquement ; encodage UTF-8 ou Excel (Windows-1252) accepté.</li>
                        <li>Si une ligne est invalide, <strong>rien n'est importé</strong> : les erreurs sont listées avec leur numéro de ligne.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
