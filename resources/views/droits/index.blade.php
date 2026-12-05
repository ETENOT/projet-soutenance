@extends('layouts.master')

@section('title', "Droits d'accès")

@section('content')

{{-- ===== Fil d'Ariane ===== --}}
@component('components.breadcrumb')
    @slot('li_1')
        <a href="{{ route('dashboard') }}">Accueil</a>
    @endslot
    @slot('title')
        Droits d'accès
    @endslot
@endcomponent

@php
    // Retour d'une validation qui a échoué : "_mode" (ajout ou modification) dit quelle fenêtre rouvrir
    $modeAvecErreur = $errors->any() ? old('_mode') : null;

    $niveauxDroits = [
        'aucun'   => ['Aucun', 'bg-secondary-subtle text-secondary'],
        'lecture' => ['Lecture', 'bg-info-subtle text-info'],
        'gestion' => ['Gestion', 'bg-success-subtle text-success'],
    ];
@endphp

<div class="container-fluid pb-4">

    {{-- ===== Statistiques ===== --}}
    <div class="row g-2 mb-3">
        @foreach ([
            ['ri-shield-user-line', 'primary', $stats['total'], 'Administrateurs'],
            ['ri-checkbox-circle-line', 'success', $stats['configures'], 'Droits configurés'],
            ['ri-time-line', 'warning', $stats['aConfigurer'], 'À configurer'],
        ] as [$icone, $teinte, $valeur, $libelle])
            <div class="col-sm-6 col-xl-4">
                <div class="card border shadow-sm h-100 mb-0">
                    <div class="card-body d-flex align-items-center gap-2 py-2 px-3">
                        <span class="avatar-sm flex-shrink-0">
                            <span class="avatar-title rounded-3 bg-{{ $teinte }}-subtle text-{{ $teinte }} fs-4"><i class="{{ $icone }}"></i></span>
                        </span>
                        <div>
                            <h5 class="fw-bold mb-0">{{ $valeur }}</h5>
                            <p class="text-muted mb-0 fs-12">{{ $libelle }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ===== Barre de suppression groupée : cachée tant qu'aucun administrateur n'est coché.
         Les cases du tableau y sont rattachées par form="formGroupe". ===== --}}
    <form id="formGroupe" method="POST" action="{{ route('admin.droits.destroy-multiple') }}">
        @csrf
        <div id="barreActions" class="card border shadow-sm mb-3 d-none">
            <div class="card-body d-flex flex-wrap align-items-center gap-2">
                <strong><span id="nbSelection">0</span> administrateur(s) sélectionné(s)</strong>
                <button type="button" class="btn btn-danger" id="supprimerSelection">
                    <i class="ri-delete-bin-line me-1"></i>Supprimer
                </button>
                <button type="button" id="annulerSelection" class="btn btn-outline-secondary">Désélectionner</button>
            </div>
        </div>
    </form>

    {{-- ===== Même ligne : ajout à gauche, recherche à droite ===== --}}
    <div class="row g-2 justify-content-between align-items-start mb-3">
        <div class="col-auto">
            <button type="button" class="btn btn-primary fw-semibold"
                    data-bs-toggle="modal" data-bs-target="#modalAdmin" data-mode="ajout">
                <i class="ri-add-line me-1"></i>Créer un administrateur
            </button>
        </div>

        <div class="col-12 col-md-6 col-lg-5">
            <form method="GET" action="{{ route('admin.droits.index') }}">
                <div class="form-control h-auto d-flex align-items-center gap-1 py-1 shadow-sm">
                    <i class="ri-search-line text-primary me-1"></i>
                    <input type="text" name="q" value="{{ request('q') }}"
                           class="form-control border-0 shadow-none flex-grow-1 w-auto p-1"
                           placeholder="Rechercher un administrateur (nom ou e-mail)…" aria-label="Rechercher un administrateur">
                    @if (request()->filled('q'))
                        <a href="{{ route('admin.droits.index') }}" class="text-muted" title="Effacer la recherche" aria-label="Effacer la recherche">
                            <i class="ri-close-line"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- ===== Tableau des administrateurs ===== --}}
    <div class="card border shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 table-liste">
                <thead>
                    <tr class="table-light">
                        <th class="col-coche">
                            <input type="checkbox" id="toutSelectionner" class="form-check-input" aria-label="Tout sélectionner"
                                   @disabled($administrateurs->getCollection()->every(fn ($a) => $a->estSuperAdmin()))>
                        </th>
                        <th>Nom</th>
                        <th>E-mail</th>
                        <th class="col-badge">Profil</th>
                        <th class="col-periode">Accès aux modules</th>
                        <th class="text-end col-actions-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($administrateurs as $admin)
                        @php
                            // Nombre de modules par niveau
                            $niveaux = collect($modules)->keys()->map(fn ($m) => $admin->niveauDroit($m))->countBy();
                        @endphp
                        <tr>
                            <td>
                                {{-- La case du super-admin est désactivée : il ne se supprime pas --}}
                                <input type="checkbox" name="ids[]" value="{{ $admin->id }}" form="formGroupe"
                                       class="form-check-input case-admin" aria-label="Sélectionner {{ $admin->name }}"
                                       @disabled($admin->estSuperAdmin())>
                            </td>
                            <td class="fw-semibold" title="{{ $admin->name }}">{{ $admin->name }}</td>
                            <td class="text-muted" title="{{ $admin->email }}">{{ $admin->email }}</td>
                            <td><span class="badge bg-danger-subtle text-danger">{{ $admin->libelleProfilAdmin() }}</span></td>
                            <td>
                                @if ($admin->estSuperAdmin())
                                    <span class="badge bg-success-subtle text-success">Tous les droits</span>
                                @elseif ($admin->droits === null)
                                    <span class="badge bg-warning-subtle text-warning">À configurer</span>
                                @else
                                    <span class="badge bg-success-subtle text-success" title="Modules en gestion">{{ $niveaux->get('gestion', 0) }} gestion</span>
                                    <span class="badge bg-info-subtle text-info" title="Modules en lecture">{{ $niveaux->get('lecture', 0) }} lecture</span>
                                    <span class="badge bg-secondary-subtle text-secondary" title="Modules sans accès">{{ $niveaux->get('aucun', 0) }} aucun</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    {{-- Voir : le contenu du bloc caché #detail-ID est copié dans la fenêtre --}}
                                    <button type="button" class="btn btn-sm btn-soft-primary" title="Voir"
                                            aria-label="Voir {{ $admin->name }}"
                                            data-bs-toggle="modal" data-bs-target="#modalDetail"
                                            data-detail="detail-{{ $admin->id }}" data-titre="{{ $admin->name }}">
                                        <i class="ri-eye-line"></i>
                                    </button>

                                    {{-- Le super-admin ne se modifie pas et ne se supprime pas --}}
                                    <button type="button" class="btn btn-sm btn-soft-secondary"
                                            title="{{ $admin->estSuperAdmin() ? 'Le super-admin a toujours tous les droits' : 'Modifier' }}"
                                            aria-label="Modifier {{ $admin->name }}"
                                            data-bs-toggle="modal" data-bs-target="#modalAdmin" data-mode="modif"
                                            data-action="{{ route('admin.droits.update', $admin) }}"
                                            data-nom="{{ $admin->name }}" data-email="{{ $admin->email }}"
                                            data-profil="{{ $admin->profilAdmin() }}"
                                            data-droits="{{ json_encode(collect($modules)->map(fn ($libelle, $cle) => $admin->niveauDroit($cle))) }}"
                                            @disabled($admin->estSuperAdmin())>
                                        <i class="ri-edit-line"></i>
                                    </button>

                                    <button type="button" class="btn btn-sm btn-soft-danger"
                                            title="{{ $admin->estSuperAdmin() ? 'Le super-admin ne peut pas être supprimé' : 'Supprimer' }}"
                                            aria-label="Supprimer {{ $admin->name }}"
                                            data-bs-toggle="modal" data-bs-target="#modalSuppression"
                                            data-action="{{ route('admin.droits.destroy', $admin) }}"
                                            data-nom="{{ $admin->name }}" @disabled($admin->estSuperAdmin())>
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <i class="ri-shield-user-line display-5 d-block mb-2"></i>
                                Aucun administrateur ne correspond à votre recherche.
                                <a href="{{ route('admin.droits.index') }}" class="d-block mt-2">Effacer la recherche</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination : 10 administrateurs par page --}}
        @if ($administrateurs->total() > 0)
            <div class="card-footer bg-transparent d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                <small class="text-muted">
                    Affichage de {{ $administrateurs->firstItem() }} à {{ $administrateurs->lastItem() }}
                    sur {{ $administrateurs->total() }} résultat(s)
                </small>
                {{-- Vue « bootstrap-4 » : les boutons seuls, sans la phrase en anglais --}}
                {{ $administrateurs->links('pagination::bootstrap-4') }}
            </div>
        @endif
    </div>
</div>

{{-- Contenus cachés des fenêtres « Voir » (un par administrateur, copiés par le script) --}}
@foreach ($administrateurs as $admin)
    <div id="detail-{{ $admin->id }}" class="d-none">
        <dl class="row mb-3">
            <dt class="col-sm-4 text-muted fw-normal">E-mail</dt>
            <dd class="col-sm-8">{{ $admin->email }}</dd>

            <dt class="col-sm-4 text-muted fw-normal">Profil</dt>
            <dd class="col-sm-8">{{ $admin->libelleProfilAdmin() }}</dd>

            <dt class="col-sm-4 text-muted fw-normal">Créé le</dt>
            <dd class="col-sm-8 mb-0">{{ $admin->created_at?->heureLocale()->format('d/m/Y') }}</dd>
        </dl>

        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr class="table-light">
                    <th>Module</th>
                    <th class="text-end">Accès</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($modules as $cle => $libelle)
                    @php [$texte, $classeBadge] = $niveauxDroits[$admin->niveauDroit($cle)]; @endphp
                    <tr>
                        <td>{{ $libelle }}</td>
                        <td class="text-end"><span class="badge {{ $classeBadge }}">{{ $texte }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach

{{-- ===== Fenêtre « Voir » ===== --}}
<div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailTitre"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" id="detailCorps"></div>
        </div>
    </div>
</div>

{{-- ===== Fenêtre de confirmation de suppression ===== --}}
<div class="modal fade" id="modalSuppression" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formSuppression" method="POST" action="#">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h5 class="modal-title">Supprimer l'administrateur</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Voulez-vous vraiment supprimer <strong id="suppressionNom"></strong> ?</p>
                    <p class="text-muted mb-0">Cette action est définitive.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-danger">Supprimer</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===== Confirmation de la suppression groupée ===== --}}
<div class="modal fade" id="modalSuppressionGroupee" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Supprimer les administrateurs sélectionnés</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Voulez-vous vraiment supprimer <strong id="nbSuppressionGroupee">0</strong> administrateur(s) ?</p>
                <p class="text-muted mb-0">Cette action est définitive.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-danger" id="confirmerSuppressionGroupee">Supprimer</button>
            </div>
        </div>
    </div>
</div>

{{-- ===== Fenêtre « Créer / Modifier » (un seul formulaire pour les deux) ===== --}}
<div class="modal fade" id="modalAdmin" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="formAdmin" method="POST" action="{{ route('admin.droits.store') }}" class="modal-content">
            @csrf
            {{-- Champs techniques : _method = PUT seulement en modification ; _mode et _action
                 permettent de rouvrir la bonne fenêtre si la validation échoue --}}
            <input type="hidden" name="_method" value="PUT" id="champMethode" disabled>
            <input type="hidden" name="_mode" id="champMode" value="{{ old('_mode') }}">
            <input type="hidden" name="_action" id="champAction" value="{{ old('_action') }}">

            <div class="modal-header">
                <h5 class="modal-title" id="adminTitre">Créer un administrateur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="champNom" class="form-label">Nom</label>
                        <input type="text" name="name" id="champNom" class="form-control" maxlength="255"
                               value="{{ old('name') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="champEmail" class="form-label">E-mail</label>
                        <input type="email" name="email" id="champEmail" class="form-control" maxlength="255"
                               value="{{ old('email') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label for="champProfil" class="form-label">Profil</label>
                        <select name="profil" id="champProfil" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach ($profils as $cle => $profil)
                                <option value="{{ $cle }}" @selected(old('profil') === $cle)>{{ $profil['libelle'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Création : le compte reçoit le mot de passe par défaut (à changer à la 1re connexion) --}}
                <div class="alert alert-info py-2 small" id="noteMotDePasse">
                    Mot de passe temporaire : <strong>{{ \App\Models\User::MOT_DE_PASSE_PAR_DEFAUT }}</strong>.
                    L'administrateur devra le changer à sa première connexion.
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h6 class="mb-0">Droits par module</h6>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-sm btn-soft-primary js-tout" data-niveau="gestion">Tout en gestion</button>
                        <button type="button" class="btn btn-sm btn-light border js-tout" data-niveau="lecture">Tout en lecture</button>
                        <button type="button" class="btn btn-sm btn-light border js-tout" data-niveau="aucun">Tout retirer</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead>
                            <tr class="table-light">
                                <th>Module</th>
                                @foreach ($niveauxDroits as [$texte])
                                    <th class="text-center text-nowrap fs-12">{{ $texte }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($groupes as $groupe => $cles)
                                <tr>
                                    <th colspan="4" class="text-uppercase text-muted fs-12 pt-3">{{ $groupe }}</th>
                                </tr>

                                @foreach ($cles as $cle)
                                    <tr>
                                        <td>{{ $modules[$cle] }}</td>
                                        @foreach ($niveauxDroits as $valeur => [$texte])
                                            <td class="text-center col-1">
                                                <input type="radio" class="form-check-input" name="droits[{{ $cle }}]"
                                                       value="{{ $valeur }}" data-module="{{ $cle }}"
                                                       aria-label="{{ $modules[$cle] }} : {{ $texte }}"
                                                       @checked(old("droits.{$cle}", 'aucun') === $valeur)>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const champ = (id) => document.getElementById(id);
    const fenetre = champ('modalAdmin');
    const form = champ('formAdmin');
    const urlAjout = @json(route('admin.droits.store'));
    const modeAvecErreur = @json($modeAvecErreur);

    // Coche les niveaux donnés ; un module absent passe à « Aucun »
    function cocher(droits) {
        form.querySelectorAll('input[type="radio"]').forEach(function (radio) {
            radio.checked = radio.value === (droits[radio.dataset.module] || 'aucun');
        });
    }

    // Adapte la fenêtre au mode : "ajout" (POST) ou "modif" (PUT)
    function preparer(mode) {
        const modif = mode === 'modif';
        champ('adminTitre').textContent = modif ? 'Modifier un administrateur' : 'Créer un administrateur';
        champ('champMode').value = mode;
        champ('champMethode').disabled = !modif;
        champ('noteMotDePasse').classList.toggle('d-none', modif);
    }

    // Ouverture par un bouton : on remplit le formulaire
    fenetre.addEventListener('show.bs.modal', function (e) {
        const bouton = e.relatedTarget;
        if (!bouton) return;

        const d = bouton.dataset;
        const modif = d.mode === 'modif';
        const action = modif ? d.action : urlAjout;

        preparer(d.mode);
        form.action = action;
        champ('champAction').value = action;
        champ('champNom').value = modif ? d.nom : '';
        champ('champEmail').value = modif ? d.email : '';
        champ('champProfil').value = modif ? d.profil : '';
        cocher(modif ? JSON.parse(d.droits) : {});
    });

    // « Tout en gestion / en lecture / retirer »
    form.querySelectorAll('.js-tout').forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            form.querySelectorAll('input[value="' + bouton.dataset.niveau + '"]')
                .forEach(function (radio) { radio.checked = true; });
        });
    });

    // Validation refusée : on rouvre la fenêtre avec la saisie (déjà remise dans les champs)
    if (modeAvecErreur) {
        preparer(modeAvecErreur);
        form.action = champ('champAction').value || urlAjout;
        bootstrap.Modal.getOrCreateInstance(fenetre).show();
    }

    // Sélection multiple : la barre de suppression apparaît dès qu'une case est cochée
    const cases = Array.from(document.querySelectorAll('.case-admin:not(:disabled)'));
    const toutes = champ('toutSelectionner');

    function majSelection() {
        const nb = cases.filter(c => c.checked).length;
        champ('nbSelection').textContent = nb;
        champ('barreActions').classList.toggle('d-none', nb === 0);
        toutes.checked = nb > 0 && nb === cases.length;
        toutes.indeterminate = nb > 0 && nb < cases.length;
    }

    cases.forEach(c => c.addEventListener('change', majSelection));
    toutes.addEventListener('change', function () {
        cases.forEach(c => c.checked = toutes.checked);
        majSelection();
    });
    champ('annulerSelection').addEventListener('click', function () {
        cases.forEach(c => c.checked = false);
        majSelection();
    });

    // Suppression groupée : confirmation dans une fenêtre, puis envoi du formulaire
    champ('supprimerSelection').addEventListener('click', function () {
        champ('nbSuppressionGroupee').textContent = cases.filter(c => c.checked).length;
        bootstrap.Modal.getOrCreateInstance(champ('modalSuppressionGroupee')).show();
    });
    champ('confirmerSuppressionGroupee').addEventListener('click', function () {
        champ('formGroupe').submit();
    });

    majSelection();

    champ('modalSuppression').addEventListener('show.bs.modal', function (e) {
        const d = e.relatedTarget.dataset;
        champ('suppressionNom').textContent = d.nom;
        champ('formSuppression').action = d.action;
    });

    champ('modalDetail').addEventListener('show.bs.modal', function (e) {
        const d = e.relatedTarget.dataset;
        champ('detailTitre').textContent = d.titre;
        champ('detailCorps').innerHTML = champ(d.detail).innerHTML;
    });
});
</script>
@endsection