@extends('layouts.master')

@section('title', 'Gestion des inscriptions')

@section('content')

{{-- ===== Fil d'Ariane ===== --}}
@component('components.breadcrumb')
    @slot('li_1')
        <a href="{{ route('dashboard') }}">Accueil</a>
    @endslot
    @slot('title')
        Inscriptions
    @endslot
@endcomponent

@php
    // Retour d'une validation qui a échoué : "_mode" (ajout ou modification) dit quelle fenêtre rouvrir
    $modeAvecErreur = $errors->any() ? old('_mode') : null;

    $fcfa = fn ($montant) => number_format($montant, 0, ',', ' ') . ' FCFA';
@endphp

<div class="container-fluid pb-4">

    {{-- ===== Statistiques (totaux sur toute la base) ===== --}}
    <div class="row g-2 mb-3">
        <div class="col-sm-6 col-xl-3">
            <div class="card border shadow-sm h-100 mb-0">
                <div class="card-body d-flex align-items-center gap-2 py-2 px-3">
                    <span class="avatar-sm flex-shrink-0">
                        <span class="avatar-title rounded-3 bg-primary-subtle text-primary fs-4"><i class="ri-user-add-line"></i></span>
                    </span>
                    <div>
                        <h5 class="fw-bold mb-0">{{ $stats['total'] }}</h5>
                        <p class="text-muted mb-0 fs-12">Inscriptions</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card border shadow-sm h-100 mb-0">
                <div class="card-body d-flex align-items-center gap-2 py-2 px-3">
                    <span class="avatar-sm flex-shrink-0">
                        <span class="avatar-title rounded-3 bg-success-subtle text-success fs-4"><i class="ri-checkbox-circle-line"></i></span>
                    </span>
                    <div>
                        <h5 class="fw-bold mb-0">{{ $stats['payees'] }}</h5>
                        <p class="text-muted mb-0 fs-12">Payées</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Paiements partiels : accès au cours, attestation bloquée tant que le reste n'est pas réglé --}}
        <div class="col-sm-6 col-xl-3">
            <div class="card border shadow-sm h-100 mb-0">
                <div class="card-body d-flex align-items-center gap-2 py-2 px-3">
                    <span class="avatar-sm flex-shrink-0">
                        <span class="avatar-title rounded-3 bg-info-subtle text-info fs-4"><i class="ri-pie-chart-line"></i></span>
                    </span>
                    <div>
                        <h5 class="fw-bold mb-0">{{ $stats['partielles'] }}</h5>
                        <p class="text-muted mb-0 fs-12">Paiements partiels</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card border shadow-sm h-100 mb-0">
                <div class="card-body d-flex align-items-center gap-2 py-2 px-3">
                    <span class="avatar-sm flex-shrink-0">
                        <span class="avatar-title rounded-3 bg-warning-subtle text-warning fs-4"><i class="ri-time-line"></i></span>
                    </span>
                    <div>
                        <h5 class="fw-bold mb-0">{{ $stats['en_attente'] }}</h5>
                        <p class="text-muted mb-0 fs-12">En attente de paiement</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Recherche : étiquettes des filtres actifs + fenêtre Filtres ===== --}}
    @php
        $sans = fn (array $cles) => route('admin.inscriptions.index', request()->except(array_merge($cles, ['page'])));

        $libellesPaiement = ['paye' => 'Payé', 'partiel' => 'Paiement partiel', 'en_attente' => 'En attente'];

        $etiquettes = [];
        if ($statutsChoisis) {
            $etiquettes[] = ['Paiement : ' . collect($statutsChoisis)->map(fn ($s) => $libellesPaiement[$s])->implode(' ou '), ['statut_paiement'], 'ri-bank-card-line'];
        }
        if (request()->filled('cours')) {
            $etiquettes[] = ['Cours : ' . ($coursListe->firstWhere('id', (int) request('cours'))?->titre ?? '?'), ['cours'], 'ri-book-open-line'];
        }
        if (request()->filled('classe')) {
            $etiquettes[] = ['Classe : ' . ($classesListe->firstWhere('id', (int) request('classe'))?->nom ?? '?'), ['classe'], 'ri-group-line'];
        }
        if (request()->filled('date_du') || request()->filled('date_au')) {
            $du = request()->filled('date_du') ? \Carbon\Carbon::parse(request('date_du'))->format('d/m/Y') : '…';
            $au = request()->filled('date_au') ? \Carbon\Carbon::parse(request('date_au'))->format('d/m/Y') : '…';
            $etiquettes[] = ['Inscrit : ' . $du . ' → ' . $au, ['date_du', 'date_au'], 'ri-calendar-line'];
        }
    @endphp

    {{-- ===== Barre de suppression groupée : au-dessus de la recherche ===== --}}
    <form id="formGroupe" method="POST" action="{{ route('admin.inscriptions.destroy-multiple') }}">
        @csrf
        <div id="barreActions" class="card border shadow-sm mb-3 d-none">
            <div class="card-body d-flex flex-wrap align-items-center gap-2">
                <strong>
                    <span id="nbSelection">0</span> inscription(s) sélectionnée(s)
                </strong>

                {{-- Remise sur les inscriptions cochées (fenêtre « Remise groupée ») --}}
                <button type="button" class="btn btn-warning" id="remiseSelection">
                    <i class="ri-percent-line me-1"></i>Appliquer une remise
                </button>

                <button type="button" class="btn btn-danger" id="supprimerSelection">
                    <i class="ri-delete-bin-line me-1"></i>Supprimer
                </button>

                <button type="button" id="annulerSelection" class="btn btn-outline-secondary">
                    Désélectionner
                </button>
            </div>
        </div>
    </form>

    {{-- ===== Ligne principale : création à gauche, recherche à droite ===== --}}
    <div class="row g-2 align-items-center mb-3">

        <div class="col-12 col-lg-auto">
            <button type="button" class="btn btn-primary fw-semibold"
                    data-bs-toggle="modal" data-bs-target="#modalInscription" data-mode="ajout">
                <i class="ri-add-line me-1"></i>Créer une inscription
            </button>
        </div>

        <div class="col-12 col-lg">
            <form method="GET" action="{{ route('admin.inscriptions.index') }}">
                <div class="d-flex flex-column flex-md-row justify-content-lg-end align-items-stretch align-items-md-center gap-2">

                    <div class="form-control h-auto d-flex flex-wrap align-items-center gap-1 py-1 shadow-sm"
                         style="min-width: 0; max-width: 650px;">

                        <i class="ri-search-line text-primary me-1"></i>

                        @foreach ($etiquettes as [$texte, $retirer, $icone])
                            <span class="badge bg-primary-subtle text-primary d-inline-flex align-items-center gap-1 fs-12 py-2">
                                <i class="{{ $icone }}"></i><span class="text-truncate" title="{{ $texte }}">{{ $texte }}</span>
                                <a href="{{ $sans($retirer) }}" class="text-primary ms-1"
                                   title="Retirer ce filtre"
                                   aria-label="Retirer le filtre {{ $texte }}">
                                    <i class="ri-close-line"></i>
                                </a>
                            </span>
                        @endforeach

                        <input type="text" name="q" value="{{ request('q') }}"
                               class="form-control border-0 shadow-none flex-grow-1 w-auto p-1"
                               placeholder="Rechercher un utilisateur (nom ou e-mail)…"
                               aria-label="Rechercher un utilisateur inscrit">
                    </div>

                    <button type="button" class="btn btn-light border shadow-sm flex-shrink-0"
                            data-bs-toggle="modal" data-bs-target="#modalFiltres"
                            aria-label="Ouvrir les filtres">
                        <i class="ri-equalizer-line text-primary me-1"></i>
                        Filtres
                        @if (count($etiquettes))
                            <span class="badge bg-primary ms-1">{{ count($etiquettes) }}</span>
                        @endif
                    </button>

                </div>

                <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">
                    Rechercher
                </button>
            </form>
        </div>
    </div>

    {{-- ===== Fenêtre des filtres ===== --}}
    <form method="GET" action="{{ route('admin.inscriptions.index') }}" id="formFiltres">
        <div class="modal fade" id="modalFiltres" tabindex="-1" aria-labelledby="titreFiltres" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title fw-semibold" id="titreFiltres">
                                <i class="ri-equalizer-line text-primary me-2"></i>Filtres des inscriptions
                            </h5>
                            <p class="text-muted small mb-0">Choisissez vos critères, puis appliquez-les à la liste.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-4">
                            <div class="col-md-5">
                                <div class="card h-100 mb-0">
                                    <div class="card-body">
                                        <h6 class="fw-semibold mb-3"><i class="ri-bank-card-line text-primary me-1"></i>Paiement</h6>

                                        @foreach ($libellesPaiement as $valeur => $libelle)
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="statut_paiement[]" value="{{ $valeur }}"
                                                       id="filtre-paiement-{{ $valeur }}" @checked(in_array($valeur, $statutsChoisis, true))>
                                                <label class="form-check-label" for="filtre-paiement-{{ $valeur }}">{{ $libelle }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-7">
                                <div class="card mb-0">
                                    <div class="card-body">
                                        <h6 class="fw-semibold mb-3"><i class="ri-list-settings-line text-primary me-1"></i>Autres critères</h6>

                                        <label for="filtre-cours" class="form-label small mb-1">Cours</label>
                                        <select name="cours" id="filtre-cours" class="form-select form-select-sm mb-3" aria-label="Filtrer par cours">
                                            <option value="">Tous les cours</option>
                                            @foreach ($coursListe as $cours)
                                                <option value="{{ $cours->id }}" @selected((string) request('cours') === (string) $cours->id)>{{ $cours->titre }}</option>
                                            @endforeach
                                        </select>

                                        <label for="filtre-classe" class="form-label small mb-1">Classe</label>
                                        <select name="classe" id="filtre-classe" class="form-select form-select-sm mb-3" aria-label="Filtrer par classe">
                                            <option value="">Toutes les classes</option>
                                            @foreach ($classesListe->groupBy(fn ($c) => $c->cours?->titre ?? 'Sans cours') as $titreCours => $classesDuCours)
                                                <optgroup label="{{ $titreCours }}">
                                                    @foreach ($classesDuCours as $uneClasse)
                                                        <option value="{{ $uneClasse->id }}" @selected((string) request('classe') === (string) $uneClasse->id)>{{ $uneClasse->nom }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>

                                        <label class="form-label small mb-1">Date d'inscription</label>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <input type="date" name="date_du" value="{{ request('date_du') }}"
                                                       class="form-control form-control-sm" aria-label="Début de la période">
                                            </div>
                                            <div class="col-6">
                                                <input type="date" name="date_au" value="{{ request('date_au') }}"
                                                       class="form-control form-control-sm" aria-label="Fin de la période">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer justify-content-between">
                        <a href="{{ route('admin.inscriptions.index') }}" class="btn btn-outline-secondary">
                            <i class="ri-refresh-line me-1"></i>Réinitialiser
                        </a>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="ri-check-line me-1"></i>Appliquer les filtres
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- ===== Tableau des inscriptions ===== --}}
    <div class="card border shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 table-liste table-liste-large">
                <thead>
                    <tr class="table-light">
                        <th class="col-coche"><input type="checkbox" id="toutSelectionner" class="form-check-input" aria-label="Tout sélectionner"></th>
                        <th>Utilisateur</th>
                        <th>E-mail</th>
                        <th>Cours</th>
                        <th>Classe</th>
                        <th class="col-montant">Montant versé</th>
                        <th class="col-montant">Reste</th>
                        <th class="col-badge">Statut</th>
                        <th class="text-end col-actions-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($inscriptions as $inscription)
                        @php
                            // $payee : un paiement existe (complet OU partiel) -> accès au cours
                            $payee = $inscription->estPayee();
                            // Montant dû : figé sur le paiement s'il existe, sinon prix actuel de la classe
                            $montant = $payee ? $inscription->paiement->montant_total : $inscription->montant_du;
                            $verse = $payee ? $inscription->paiement->montant : 0;
                            $reste = $montant - $verse;
                        @endphp
                        <tr>
                            <td>
                                <input type="checkbox" name="ids[]" value="{{ $inscription->id }}" form="formGroupe"
                                       class="form-check-input case-inscription"
                                       aria-label="Sélectionner l'inscription de {{ $inscription->user->name }}">
                            </td>
                            <td class="fw-semibold cellule-tronquee" title="{{ $inscription->user->name }}">{{ $inscription->user->name }}</td>
                            <td class="text-muted cellule-tronquee-lg" title="{{ $inscription->user->email }}">{{ $inscription->user->email }}</td>
                            <td class="cellule-tronquee" title="{{ $inscription->classe->cours->titre }}">{{ $inscription->classe->cours->titre }}</td>
                            <td class="cellule-tronquee-sm" title="{{ $inscription->classe->nom }}">{{ $inscription->classe->nom }}</td>
                            <td>{{ $fcfa($verse) }}
                                {{-- Remise accordée à cette inscription (le motif s'affiche au survol) --}}
                                @if ($inscription->remise_pourcentage)
                                    <span class="badge bg-warning-subtle text-warning ms-1"
                                          title="Remise accordée{{ $inscription->remise_motif ? ' : ' . $inscription->remise_motif : '' }}">-{{ $inscription->remise_pourcentage }} %</span>
                                @endif
                            </td>
                            <td>
                                {{ $fcfa($reste) }}
                            </td>
                            {{-- Payé / Paiement partiel / En attente (le reste est déjà dans sa colonne) --}}
                            <td>@include('paiements._statut-badge', ['inscription' => $inscription, 'sansReste' => true])</td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    @unless ($payee)
                                        <button type="button" class="btn btn-sm btn-soft-success" title="Encaisser le paiement"
                                                data-bs-toggle="modal" data-bs-target="#modalEncaissement"
                                                data-action="{{ route('paiements.store', $inscription) }}"
                                                data-nom="{{ $inscription->user->name }}"
                                                data-montant="{{ $fcfa($montant) }}"
                                                data-prix="{{ (float) $montant }}">
                                            <i class="ri-money-dollar-circle-line"></i>
                                        </button>
                                    @endunless

                                    {{-- Paiement partiel : modifier la somme versée --}}
                                    @if ($inscription->estPartielle())
                                        <button type="button" class="btn btn-sm btn-soft-info" title="Modifier la somme versée"
                                                data-bs-toggle="modal" data-bs-target="#modalMontantVerse"
                                                data-action="{{ route('paiements.update', $inscription->paiement) }}"
                                                data-nom="{{ $inscription->user->name }}"
                                                data-montant="{{ $inscription->paiement->montant }}"
                                                data-total="{{ $inscription->paiement->montant_total }}">
                                            <i class="ri-edit-2-line"></i>
                                        </button>
                                    @endif

                                    <button type="button" class="btn btn-sm btn-soft-primary" title="Voir"
                                            data-bs-toggle="modal" data-bs-target="#modalDetail"
                                            data-detail="detail-{{ $inscription->id }}"
                                            data-titre="{{ $inscription->user->name }}">
                                        <i class="ri-eye-line"></i>
                                    </button>

                                    <button type="button" class="btn btn-sm btn-soft-secondary" title="Modifier"
                                            data-bs-toggle="modal" data-bs-target="#modalInscription"
                                            data-mode="modif"
                                            data-action="{{ route('admin.inscriptions.update', $inscription) }}"
                                            data-nom="{{ $inscription->user->name }}"
                                            data-classe="{{ $inscription->classe_id }}"
                                            data-cours="{{ $inscription->classe->cours_id }}"
                                            data-date="{{ \Carbon\Carbon::parse($inscription->date_inscription)->format('Y-m-d') }}"
                                            data-payee="{{ $payee ? '1' : '' }}"
                                            data-remise="{{ $inscription->remise_pourcentage }}"
                                            data-remise-motif="{{ $inscription->remise_motif }}"
                                            {{-- Aperçu du prix : prix AVANT remise (promotion figée comprise) et cette promotion --}}
                                            data-prix-avant-remise="{{ \App\Support\Tarification::avantRemise((float) $montant, $inscription->remise_pourcentage) }}"
                                            data-promo="{{ $inscription->promo_pourcentage }}"
                                            data-soldee="{{ $inscription->estSoldee() ? '1' : '' }}"
                                            data-bloque="{{ $inscription->classe->etat !== 'a_venir' ? '1' : '' }}">
                                        <i class="ri-edit-line"></i>
                                    </button>

                                    {{-- Supprimer la remise : seulement s'il y en a une et que l'inscription n'est pas soldée --}}
                                    @if ($inscription->remise_pourcentage && ! $inscription->estSoldee())
                                        <button type="button" class="btn btn-sm btn-soft-danger" title="Supprimer la remise"
                                                data-bs-toggle="modal" data-bs-target="#modalRetrait"
                                                data-retrait-action="{{ route('admin.inscriptions.remise.destroy', $inscription) }}"
                                                data-retrait-titre="Supprimer la remise"
                                                data-retrait-message="Supprimer la remise de -{{ $inscription->remise_pourcentage }} % de {{ $inscription->user->name }} ?{{ $inscription->estPartielle() ? ' Le reste à payer sera recalculé au prix sans remise.' : '' }}">
                                            <i class="ri-close-circle-line"></i>
                                        </button>
                                    @endif

                                    <button type="button" class="btn btn-sm btn-soft-danger" title="Supprimer"
                                            data-bs-toggle="modal" data-bs-target="#modalSuppression"
                                            data-action="{{ route('admin.inscriptions.destroy', $inscription) }}"
                                            data-nom="{{ $inscription->user->name }}"
                                            data-paye="{{ $payee ? $fcfa($verse) : '' }}">
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-5">
                                <i class="ri-user-add-line display-5 d-block mb-2"></i>
                                Aucune inscription ne correspond à votre recherche.
                                @if ($etiquettes || request()->filled('q'))
                                    <a href="{{ route('admin.inscriptions.index') }}" class="d-block mt-2">Réinitialiser les filtres</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($inscriptions->total() > 0)
            <div class="card-footer bg-transparent d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                <small class="text-muted">
                    Affichage de {{ $inscriptions->firstItem() }} à {{ $inscriptions->lastItem() }}
                    sur {{ $inscriptions->total() }} résultat(s)
                </small>
                {{ $inscriptions->links() }}
            </div>
        @endif
    </div>

    {{-- Contenus cachés des fenêtres « Voir » --}}
    @foreach ($inscriptions as $inscription)
        @php
            $payee = $inscription->estPayee();
            $classe = $inscription->classe;
        @endphp
        <div id="detail-{{ $inscription->id }}" class="d-none">
            <dl class="row mb-3">
                <dt class="col-sm-4">E-mail</dt>
                <dd class="col-sm-8">{{ $inscription->user->email }}</dd>

                <dt class="col-sm-4">Type de compte</dt>
                <dd class="col-sm-8">{{ ucfirst($inscription->user->role?->nom ?? '—') }}</dd>

                <dt class="col-sm-4">Cours</dt>
                <dd class="col-sm-8">{{ $classe->cours->titre }}</dd>

                <dt class="col-sm-4">Classe</dt>
                <dd class="col-sm-8">{{ $classe->nom }} ({{ $classe->etat_libelle }})</dd>

                <dt class="col-sm-4">Période</dt>
                <dd class="col-sm-8">{{ $classe->date_debut->format('d/m/Y') }} → {{ $classe->date_fin->format('d/m/Y') }}</dd>

                <dt class="col-sm-4">Inscrit le</dt>
                <dd class="col-sm-8">{{ \Carbon\Carbon::parse($inscription->date_inscription)->format('d/m/Y') }}</dd>

                {{-- Promotion du cours figée à l'inscription, puis remise accordée à cette inscription --}}
                @if ($inscription->promo_pourcentage)
                    <dt class="col-sm-4">Promotion</dt>
                    <dd class="col-sm-8">-{{ $inscription->promo_pourcentage }} % (promotion du cours au moment de l'inscription)</dd>
                @endif

                <dt class="col-sm-4">Remise</dt>
                <dd class="col-sm-8">
                    @if ($inscription->remise_pourcentage)
                        <span class="badge bg-warning-subtle text-warning fs-12">-{{ $inscription->remise_pourcentage }} %</span>
                        @if ($inscription->remise_motif)
                            <span class="text-muted ms-1">{{ $inscription->remise_motif }}</span>
                        @endif
                    @else
                        <span class="text-muted">Aucune remise</span>
                    @endif
                </dd>

                <dt class="col-sm-4">Paiement</dt>
                <dd class="col-sm-8">
                    @if ($payee)
                        {{ $inscription->paiement->libelle_statut }} :
                        {{ $fcfa($inscription->paiement->montant) }} versés sur {{ $fcfa($inscription->paiement->montant_total) }}
                        @if ($inscription->estPartielle())
                            (reste {{ $fcfa($inscription->paiement->reste_a_payer) }})
                        @endif
                        · {{ $inscription->paiement->libelle_mode }}
                        le {{ $inscription->paiement->created_at->heureLocale()->format('d/m/Y H:i') }}
                        @if ($inscription->paiement->reference)
                            <div class="text-muted">Référence : {{ $inscription->paiement->reference }}</div>
                        @endif
                    @else
                        Aucun paiement enregistré.
                    @endif
                </dd>

                <dt class="col-sm-4">Présence</dt>
                <dd class="col-sm-8">
                    @if ($inscription->taux_presence !== null)
                        {{ rtrim(rtrim(number_format($inscription->taux_presence, 2, ',', ''), '0'), ',') }} %
                        · attestation {{ $inscription->attestation_eligible ? 'éligible' : 'non éligible' }}
                    @else
                        Calculée à la fermeture de la classe.
                    @endif
                </dd>
            </dl>

            @if ($payee)
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('paiements.recu', $inscription->paiement) }}" target="_blank" class="btn btn-sm btn-light">Voir le reçu</a>
                    <a href="{{ route('paiements.recu.telecharger', $inscription->paiement) }}" class="btn btn-sm btn-light">Télécharger le reçu</a>
                </div>
            @endif
        </div>
    @endforeach
</div>

{{-- ===== Fenêtre « Voir » ===== --}}
<div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailTitre"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" id="detailCorps"></div>
        </div>
    </div>
</div>

{{-- ===== Fenêtre de confirmation d'encaissement ===== --}}
<div class="modal fade" id="modalEncaissement" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formEncaissement" method="POST" action="#">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Encaisser le paiement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Enregistrer le paiement au comptoir de <strong id="encaissementNom"></strong>
                        (prix : <span id="encaissementMontant"></span>) :</p>
                    {{-- Paiement reçu (reste 0) ou paiement partiel (somme versée) --}}
                    @include('paiements._choix-admin', ['prefixe' => 'encaissement'])
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-success">Encaisser</button>
                </div>
            </form>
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
                    <h5 class="modal-title">Supprimer l'inscription</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Voulez-vous vraiment supprimer l'inscription de <strong id="suppressionNom"></strong> ?</p>
                    <p class="text-danger mb-2 d-none" id="suppressionAlerte"></p>
                    <p class="text-muted mb-0">L'utilisateur sera prévenu. Cette action est définitive.</p>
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
                <h5 class="modal-title">Supprimer les inscriptions sélectionnées</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Voulez-vous vraiment supprimer <strong id="nbSuppressionGroupee">0</strong> inscription(s) ?</p>
                <p class="text-danger mb-2">Une inscription déjà payée est ignorée : supprimez-la depuis sa ligne.</p>
                <p class="text-muted mb-0">Les utilisateurs seront prévenus. Cette action est définitive.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-danger" id="confirmerSuppressionGroupee">Supprimer</button>
            </div>
        </div>
    </div>
</div>

{{-- ===== Remise sur les inscriptions cochées ===== --}}
<div class="modal fade" id="modalRemiseGroupee" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formRemiseGroupee" method="POST" action="{{ route('admin.inscriptions.remise-multiple') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Remise sur <span id="nbRemiseGroupee">0</span> inscription(s)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-4">
                            <label for="remiseGroupeePourcentage" class="form-label">Remise (%)</label>
                            <input type="number" name="remise_pourcentage" id="remiseGroupeePourcentage" min="1" max="99" step="1"
                                   class="form-control" placeholder="Aucune">
                        </div>
                        <div class="col-8">
                            <label for="remiseGroupeeMotif" class="form-label">Motif (facultatif)</label>
                            <input type="text" name="remise_motif" id="remiseGroupeeMotif" maxlength="150"
                                   class="form-control" placeholder="Ex. groupe, partenaire…">
                        </div>
                    </div>
                    <div class="text-danger fs-13 mt-2 d-none" id="remiseGroupeeErreur"></div>
                    <ul class="text-muted fs-13 mt-3 mb-0 ps-3">
                        <li>Laissez le pourcentage vide pour <strong>retirer</strong> la remise des inscriptions cochées.</li>
                        <li>Ignorées (avec leur motif) : inscriptions payées en totalité, classes d'entreprise,
                            et paiements partiels dont le nouveau prix passerait sous le montant déjà versé.</li>
                        <li>Paiement partiel : le reste à payer est recalculé.</li>
                    </ul>
                    {{-- Identifiants des inscriptions cochées, ajoutés en JavaScript à l'envoi --}}
                    <div id="remiseGroupeeIds"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-warning"><i class="ri-check-line me-1"></i>Appliquer</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===== Fenêtre « Créer / Modifier » ===== --}}
<div class="modal fade" id="modalInscription" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formInscription" method="POST" action="{{ route('admin.inscriptions.store') }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" id="champMethode" disabled>
                <input type="hidden" name="_mode" id="champMode" value="{{ old('_mode') }}">
                <input type="hidden" name="_action" id="champAction" value="{{ old('_action') }}">
                <input type="hidden" name="_nom" id="champNom" value="{{ old('_nom') }}">

                <div class="modal-header">
                    <h5 class="modal-title" id="inscriptionTitre">Créer une inscription</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3" id="blocUtilisateur">
                        <label for="champUtilisateur" class="form-label">Utilisateur</label>
                        <input type="search" id="filtreUtilisateur" class="form-control form-control-sm mb-2"
                               placeholder="Filtrer par nom ou e-mail…" autocomplete="off">
                        <select name="user_id" id="champUtilisateur" class="form-select">
                            <option value="">— Choisir —</option>
                            @foreach ($utilisateurs as $utilisateur)
                                <option value="{{ $utilisateur->id }}" @selected((string) old('user_id') === (string) $utilisateur->id)>
                                    {{ $utilisateur->name }} ({{ $utilisateur->email }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3 d-none" id="blocUtilisateurFixe">
                        <label class="form-label">Utilisateur</label>
                        <div class="form-control-plaintext fw-medium py-0" id="utilisateurFixe"></div>
                    </div>

                    @php
                        // Cours proposés à la création : ceux qui ont au moins une classe en cours ou à venir
                        $coursCreation = $classesForm->where('etat', '!=', 'terminee')
                            ->pluck('cours')->unique('id')->sortBy('titre', SORT_NATURAL | SORT_FLAG_CASE);
                    @endphp
                    {{-- Création seulement : choisir d'abord un cours limite la liste des classes à ce cours.
                         Aucun cours choisi = toutes les classes en cours et à venir. (Champ non envoyé.) --}}
                    <div class="mb-3" id="blocCours">
                        <label for="champCours" class="form-label">Cours</label>
                        <select id="champCours" class="form-select">
                            <option value="">— Tous les cours —</option>
                            @foreach ($coursCreation as $unCours)
                                <option value="{{ $unCours->id }}">{{ $unCours->titre }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="champClasse" class="form-label">Classe</label>
                        <select name="classe_id" id="champClasse" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach ($classesForm as $uneClasse)
                                @php
                                    // Tarif de la classe : entreprise pour une classe de session, sinon particulier
                                    $tarifClasse = $uneClasse->session_id ? 'entreprise' : 'particulier';
                                @endphp
                                <option value="{{ $uneClasse->id }}"
                                        data-cours="{{ $uneClasse->cours_id }}"
                                        data-entreprise="{{ $uneClasse->session_id ? '1' : '' }}"
                                        data-pleine="{{ $uneClasse->inscriptions_count >= $uneClasse->capacite_max ? '1' : '' }}"
                                        {{-- terminée ou fermée : jamais proposée à la création (seulement comme classe actuelle) --}}
                                        data-terminee="{{ $uneClasse->etat === 'terminee' ? '1' : '' }}"
                                        data-prix="{{ $uneClasse->cours->prixCatalogue($tarifClasse) }}"
                                        data-promo="{{ $uneClasse->cours->promoPourcentage() }}"
                                        @selected((string) old('classe_id') === (string) $uneClasse->id)>
                                    {{ $uneClasse->cours->titre }} — {{ $uneClasse->nom }}
                                    (début {{ $uneClasse->date_debut->format('d/m/Y') }},
                                    {{ $uneClasse->inscriptions_count }}/{{ $uneClasse->capacite_max }}){{ $uneClasse->etat === 'en_cours' ? ' — en cours' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text d-none" id="noteClasse"></div>
                    </div>

                    <div class="mb-0">
                        <label for="champDate" class="form-label">Date d'inscription</label>
                        <input type="date" name="date_inscription" id="champDate" class="form-control"
                               max="{{ now()->heureLocale()->toDateString() }}"
                               value="{{ old('date_inscription', now()->heureLocale()->toDateString()) }}" required>
                    </div>

                    {{-- Remise (facultative) sur CETTE inscription, en plus de la promotion éventuelle du cours.
                         Masquée pour une classe d'entreprise ; verrouillée quand l'inscription est déjà payée. --}}
                    <div class="row mt-3" id="blocRemise">
                        <div class="col-4">
                            <label for="champRemise" class="form-label">Remise (%)</label>
                            <input type="number" name="remise_pourcentage" id="champRemise" min="1" max="99" step="1"
                                   class="form-control @error('remise_pourcentage') is-invalid @enderror"
                                   value="{{ old('remise_pourcentage') }}" placeholder="Aucune">
                        </div>
                        <div class="col-8">
                            <label for="champRemiseMotif" class="form-label">Motif (facultatif)</label>
                            <input type="text" name="remise_motif" id="champRemiseMotif" maxlength="150"
                                   class="form-control" value="{{ old('remise_motif') }}" placeholder="Ex. ancien stagiaire, partenaire…">
                        </div>
                        @error('remise_pourcentage')
                            <div class="col-12 text-danger fs-13 mt-1">{{ $message }}</div>
                        @enderror
                        <div class="col-12 form-text d-none" id="noteRemise">
                            Inscription déjà payée : la remise ne peut plus être modifiée.
                        </div>

                        {{-- Aperçu du prix : prix du cours, promotion éventuelle, puis prix après la remise saisie
                             (rempli en JavaScript dès qu'une classe est choisie ou que la remise change) --}}
                        <div class="col-12 mt-2 d-none" id="apercuPrix">
                            <div class="border rounded bg-light-subtle px-3 py-2 fs-13">
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted" id="apercuLibelleBase">Prix du cours</span>
                                    <span id="apercuBase"></span>
                                </div>
                                <div class="d-flex justify-content-between text-danger d-none" id="apercuLignePromo">
                                    <span id="apercuLibellePromo"></span>
                                    <span id="apercuPromo"></span>
                                </div>
                                <div class="d-flex justify-content-between text-success d-none" id="apercuLigneRemise">
                                    <span id="apercuLibelleRemise"></span>
                                    <span id="apercuRemise"></span>
                                </div>
                                <div class="d-flex justify-content-between fw-semibold border-top mt-1 pt-1">
                                    <span>Prix à payer</span>
                                    <span id="apercuTotal"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Classe d'entreprise : la formation est réglée par l'entreprise, pas de choix à faire --}}
                    <div class="alert alert-success py-2 small mt-3 mb-0 d-none" id="notePayeEntreprise">
                        <i class="ri-building-line me-1"></i>Classe d'entreprise : l'inscription sera automatiquement enregistrée comme <strong>Payé</strong>.
                    </div>

                    {{-- Mode de paiement : uniquement à la création (une modification ne touche pas au paiement) --}}
                    <fieldset class="mt-3" id="blocModePaiement">
                        <legend class="form-label fs-14 mb-2">Mode de paiement</legend>
                        @include('paiements._choix-admin', ['prefixe' => 'creation'])
                    </fieldset>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>
{{-- Fenêtre « Modifier la somme versée » (paiements partiels) --}}
@include('paiements._modal-montant')
{{-- Confirmation : supprimer la remise d'une inscription --}}
@include('partials.modal-retrait')

@endsection

@section('script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const urlAjout = @json(route('admin.inscriptions.store'));
    const aujourdhui = @json(now()->heureLocale()->toDateString());   // date du jour dans le fuseau de l'admin
    const modeAvecErreur = @json($modeAvecErreur);

    const modalInscription = document.getElementById('modalInscription');
    const form = document.getElementById('formInscription');
    const champ = id => document.getElementById(id);
    const optionsClasse = Array.from(champ('champClasse').options).filter(o => o.value);

    // Sélection multiple
    const cases = Array.from(document.querySelectorAll('.case-inscription'));
    const toutes = champ('toutSelectionner');
    const barre = champ('barreActions');

    function majSelection() {
        const nb = cases.filter(c => c.checked).length;
        champ('nbSelection').textContent = nb;
        barre.classList.toggle('d-none', nb === 0);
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

    // Suppression groupée
    champ('supprimerSelection').addEventListener('click', function () {
        champ('nbSuppressionGroupee').textContent = cases.filter(c => c.checked).length;
        bootstrap.Modal.getOrCreateInstance(champ('modalSuppressionGroupee')).show();
    });
    champ('confirmerSuppressionGroupee').addEventListener('click', function () {
        champ('formGroupe').submit();
    });

    // Remise groupée : la fenêtre reçoit les inscriptions cochées au moment de l'envoi
    champ('remiseSelection').addEventListener('click', function () {
        champ('nbRemiseGroupee').textContent = cases.filter(c => c.checked).length;
        champ('remiseGroupeePourcentage').value = '';
        champ('remiseGroupeeMotif').value = '';
        champ('remiseGroupeeErreur').classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(champ('modalRemiseGroupee')).show();
    });
    champ('formRemiseGroupee').addEventListener('submit', function (e) {
        const cochees = cases.filter(c => c.checked);
        const valeur = champ('remiseGroupeePourcentage').value.trim();
        const erreur = champ('remiseGroupeeErreur');
        let message = '';
        if (cochees.length === 0) {
            message = 'Sélectionnez au moins une inscription.';
        } else if (valeur !== '' && (!/^\d+$/.test(valeur) || +valeur < 1 || +valeur > 99)) {
            message = 'La remise doit être un nombre entier entre 1 et 99 %.';
        }
        if (message) {
            e.preventDefault();
            erreur.textContent = message;
            erreur.classList.remove('d-none');
            return;
        }
        // Champs cachés ids[] : une ligne par inscription cochée (le serveur revérifie tout)
        const conteneur = champ('remiseGroupeeIds');
        conteneur.replaceChildren();
        cochees.forEach(function (c) {
            const cache = document.createElement('input');
            cache.type = 'hidden';
            cache.name = 'ids[]';
            cache.value = c.value;
            conteneur.appendChild(cache);
        });
    });

    majSelection();

    // ------------------------------------------------------------------
    // Aperçu du prix dans la fenêtre Créer / Modifier : prix du cours, promotion, remise saisie
    // (même arrondi que le serveur : au franc, jamais moins de 1 fcfa)
    // ------------------------------------------------------------------
    const fcfa = n => Math.round(n).toLocaleString('fr-FR').replace(/\u202f|\u00a0/g, ' ') + ' FCFA';
    function appliquer(prix, p) {
        p = parseInt(p, 10) || 0;
        if (p <= 0 || p > 99) return prix;
        const reduit = Math.round(prix * (100 - p) / 100);
        return prix > 0 ? Math.max(1, reduit) : prix;
    }
    let apercuModif = null;   // en modification : { classe, prixAvantRemise, promo } de l'inscription

    function majApercuPrix() {
        const bloc = champ('apercuPrix');
        const option = champ('champClasse').selectedOptions[0];
        if (!option || !option.value) { bloc.classList.add('d-none'); return; }

        const entreprise = option.dataset.entreprise === '1';
        const remiseSaisie = champ('champRemise').value.trim();
        const remise = entreprise ? 0 : (parseInt(remiseSaisie, 10) || 0);
        const remiseValide = remise >= 1 && remise <= 99;
        let base, promo, avantRemise;

        if (apercuModif && option.value === apercuModif.classe) {
            // Inscription existante, même classe : prix figé (promotion du jour de l'inscription)
            promo = parseInt(apercuModif.promo, 10) || 0;
            avantRemise = parseFloat(apercuModif.prixAvantRemise) || 0;
            base = null;   // prix du catalogue d'origine non affiché : la promotion est déjà comprise
        } else {
            // Nouvelle inscription (ou changement de classe) : prix du catalogue et promotion en cours
            base = parseFloat(option.dataset.prix) || 0;
            promo = parseInt(option.dataset.promo, 10) || 0;
            avantRemise = appliquer(base, promo);
        }

        champ('apercuLibelleBase').textContent = base === null
            ? 'Prix de la formation' + (promo ? ' (promotion comprise)' : '')
            : 'Prix du cours' + (entreprise ? ' (tarif entreprise)' : '');
        champ('apercuBase').textContent = fcfa(base === null ? avantRemise : base);

        const lignePromo = champ('apercuLignePromo');
        lignePromo.classList.toggle('d-none', !(promo && base !== null));
        champ('apercuLibellePromo').textContent = 'Promotion du cours (-' + promo + ' %)';
        champ('apercuPromo').textContent = fcfa(avantRemise);

        const ligneRemise = champ('apercuLigneRemise');
        const total = remiseValide ? appliquer(avantRemise, remise) : avantRemise;
        ligneRemise.classList.toggle('d-none', !remiseValide);
        champ('apercuLibelleRemise').textContent = 'Remise (-' + remise + ' %)';
        champ('apercuRemise').textContent = '-' + fcfa(avantRemise - total);

        champ('apercuTotal').textContent = fcfa(total);
        bloc.classList.remove('d-none');
    }
    champ('champRemise').addEventListener('input', majApercuPrix);

    // Préparation du formulaire d'ajout ou de modification
    function preparer(mode) {
        const modif = mode === 'modif';
        champ('inscriptionTitre').textContent = modif ? "Modifier l'inscription" : 'Créer une inscription';
        champ('champMode').value = mode;
        champ('champMethode').disabled = !modif;
        champ('blocUtilisateur').classList.toggle('d-none', modif);
        champ('blocUtilisateurFixe').classList.toggle('d-none', !modif);
        champ('champUtilisateur').disabled = modif;
        champ('champUtilisateur').required = !modif;
        champ('utilisateurFixe').textContent = champ('champNom').value;

        // Le mode de paiement ne concerne que la création ; fieldset désactivé = champs non envoyés
        majModePaiement();
    }

    // Mode de paiement affiché seulement à la création ET pour une classe publique :
    // une classe d'entreprise est payée automatiquement (message à la place du choix)
    function majModePaiement() {
        const modif = champ('champMode').value === 'modif';
        const option = champ('champClasse').selectedOptions[0];
        const classeEntreprise = !!(option && option.dataset.entreprise === '1');
        const masquer = modif || classeEntreprise;
        // Remise : masquée pour une classe d'entreprise ; verrouillée si l'inscription est payée EN TOTALITÉ ;
        // avec un paiement partiel elle reste modifiable (le reste à payer est recalculé)
        const etatRemise = champ('champRemise').dataset.etat || '';   // '' | 'partielle' | 'soldee'
        const verrouillee = etatRemise === 'soldee';
        champ('blocModePaiement').classList.toggle('d-none', masquer);
        champ('blocModePaiement').disabled = masquer;
        champ('notePayeEntreprise').classList.toggle('d-none', modif || !classeEntreprise);
        champ('blocRemise').classList.toggle('d-none', classeEntreprise);
        champ('blocRemise').classList.toggle('d-none', classeEntreprise);
        champ('champRemise').disabled = classeEntreprise || verrouillee;       // champ désactivé = non envoyé
        champ('champRemiseMotif').disabled = classeEntreprise || verrouillee;
        champ('noteRemise').textContent = verrouillee
            ? 'Inscription payée en totalité : la remise ne peut plus être modifiée.'
            : 'Paiement partiel : le reste à payer sera recalculé avec la remise.';
        champ('noteRemise').classList.toggle('d-none', classeEntreprise || etatRemise === '');
        majApercuPrix();
    }
    champ('champClasse').addEventListener('change', majModePaiement);

    // Filtrage des classes disponibles (classes en cours et à venir) :
    //  - terminée ou fermée : jamais proposée, sauf si c'est la classe actuelle de l'inscription modifiée ;
    //  - pleine             : grisée, sauf la classe actuelle ;
    //  - autre cours        : cachée quand un cours est choisi (création) ou imposé (inscription payée).
    function filtrerClasses(classeActuelle, coursImpose) {
        optionsClasse.forEach(function (o) {
            const actuelle = o.value === classeActuelle;
            const terminee = o.dataset.terminee === '1' && !actuelle;
            const pleine = o.dataset.pleine === '1' && !actuelle;
            const autreCours = coursImpose && o.dataset.cours !== coursImpose;
            o.disabled = terminee || pleine || autreCours;
            o.hidden = terminee || autreCours;
        });
        // La classe choisie n'est plus proposée (autre cours) : on la retire
        const choisie = champ('champClasse').selectedOptions[0];
        if (choisie && choisie.value && choisie.hidden) {
            champ('champClasse').value = '';
        }
    }

    // Choix du cours (création) : seules les classes de ce cours restent proposées
    champ('champCours').addEventListener('change', function () {
        filtrerClasses(null, this.value || null);
        majModePaiement();
    });

    // Ouverture de la fenêtre de création ou de modification
    modalInscription.addEventListener('show.bs.modal', function (e) {
        const bouton = e.relatedTarget;
        if (!bouton) return;

        const d = bouton.dataset;
        const note = champ('noteClasse');
        champ('champNom').value = d.nom || '';
        preparer(d.mode);
        note.classList.add('d-none');

        // Le choix du cours n'existe qu'à la création
        champ('blocCours').classList.toggle('d-none', d.mode === 'modif');
        champ('champCours').value = '';

        if (d.mode === 'modif') {
            apercuModif = { classe: d.classe, prixAvantRemise: d.prixAvantRemise, promo: d.promo };
            champ('champAction').value = d.action;
            form.action = d.action;
            filtrerClasses(d.classe, d.payee ? d.cours : null);
            champ('champClasse').value = d.classe;
            champ('champDate').value = d.date;
            champ('champRemise').value = d.remise || '';
            champ('champRemiseMotif').value = d.remiseMotif || '';
            // état du paiement : '' (rien payé) | 'partielle' | 'soldee'
            champ('champRemise').dataset.etat = d.soldee ? 'soldee' : (d.payee ? 'partielle' : '');

            if (d.bloque) {
                note.textContent = "La classe a déjà commencé : l'inscription ne peut plus changer de classe (seule la date est modifiable).";
                note.classList.remove('d-none');
            } else if (d.payee) {
                note.textContent = 'Inscription payée : seules les classes du même cours sont proposées.';
                note.classList.remove('d-none');
            }
        } else {
            apercuModif = null;
            champ('champAction').value = urlAjout;
            form.action = urlAjout;
            filtrerClasses(null, null);
            champ('champUtilisateur').value = '';
            champ('filtreUtilisateur').value = '';
            Array.from(champ('champUtilisateur').options).forEach(o => o.hidden = false);
            champ('champClasse').value = '';
            champ('champDate').value = aujourdhui;
            champ('champRemise').value = '';
            champ('champRemiseMotif').value = '';
            champ('champRemise').dataset.etat = '';
        }
        majModePaiement();
    });

    // Réouverture de la fenêtre après une erreur de validation
    if (modeAvecErreur) {
        preparer(modeAvecErreur);
        champ('blocCours').classList.toggle('d-none', modeAvecErreur === 'modif');
        if (modeAvecErreur === 'modif') {
            // Après une erreur en modification, la classe envoyée reste sélectionnable (classe actuelle)
            filtrerClasses(champ('champClasse').value, null);
        } else {
            // Création : on remet le cours de la classe envoyée, et le filtre correspondant
            const envoyee = champ('champClasse').selectedOptions[0];
            champ('champCours').value = envoyee && envoyee.value ? envoyee.dataset.cours : '';
            filtrerClasses(null, champ('champCours').value || null);
        }
        form.action = champ('champAction').value || urlAjout;
        bootstrap.Modal.getOrCreateInstance(modalInscription).show();
    }

    // Filtre de la liste d'utilisateurs dans la fenêtre d'inscription
    champ('filtreUtilisateur').addEventListener('input', function () {
        const terme = this.value.trim().toLocaleLowerCase();
        Array.from(champ('champUtilisateur').options).forEach(function (o) {
            o.hidden = o.value !== '' && !o.textContent.toLocaleLowerCase().includes(terme);
        });
    });

    // Fenêtre d'encaissement : « Paiement reçu » coché par défaut à chaque ouverture
    document.getElementById('modalEncaissement').addEventListener('show.bs.modal', function (e) {
        const d = e.relatedTarget.dataset;
        champ('encaissementNom').textContent = d.nom;
        champ('encaissementMontant').textContent = d.montant;
        champ('formEncaissement').action = d.action;

        const complet = champ('encaissement-complet');
        complet.checked = true;
        complet.dispatchEvent(new Event('change', { bubbles: true }));
        const somme = champ('encaissement-montant');
        somme.value = '';
        somme.max = Math.max(1, (parseFloat(d.prix) || 0) - 1);   // partiel : strictement inférieur au prix
    });

    // Fenêtre de suppression
    document.getElementById('modalSuppression').addEventListener('show.bs.modal', function (e) {
        const d = e.relatedTarget.dataset;
        const alerte = champ('suppressionAlerte');

        champ('suppressionNom').textContent = d.nom;
        champ('formSuppression').action = d.action;

        if (d.paye) {
            alerte.textContent = 'Cette inscription est payée (' + d.paye + ') : le paiement sera supprimé avec elle.';
        }
        alerte.classList.toggle('d-none', !d.paye);
    });

    // Fenêtre « Voir »
    document.getElementById('modalDetail').addEventListener('show.bs.modal', function (e) {
        const bouton = e.relatedTarget;
        champ('detailTitre').textContent = bouton.dataset.titre;
        champ('detailCorps').innerHTML = champ(bouton.dataset.detail).innerHTML;
    });
});
</script>
@endsection
