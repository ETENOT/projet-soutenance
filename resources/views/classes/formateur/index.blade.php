@extends('layouts.master')

@section('title')
    Mes classes
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            Espace formateur
        @endslot
        @slot('title')
            Mes classes
        @endslot
    @endcomponent

    @php
        $libellesEtat = ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'terminee' => 'Terminée'];
    @endphp

    <div class="container-fluid pb-4">

        {{-- ===== Statistiques ===== --}}
        <div class="row g-2 mb-3">
            @foreach ([
                ['ri-play-circle-line', 'success', $stats['en_cours'], 'Classes en cours'],
                ['ri-calendar-event-line', 'warning', $stats['a_venir'], 'Classes à venir'],
                ['ri-hourglass-line', 'info', $stats['terminees'], 'Classes terminées'],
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

        @php
            $filtresEtat = [[
                'nom' => 'etat',
                'valeur' => '',
                'libelle' => 'Tous les statuts',
                'coche' => ! $etatFiltre,
                'type' => 'radio',
            ]];
            foreach ($libellesEtat as $valeur => $libelle) {
                $filtresEtat[] = [
                    'nom' => 'etat',
                    'valeur' => $valeur,
                    'libelle' => $libelle,
                    'coche' => $etatFiltre === $valeur,
                    'type' => 'radio',
                ];
            }
        @endphp

        {{-- La barre pleine largeur regroupe la recherche et le filtre d'état sans réserver de place à droite. --}}
        @include('partials.barre-recherche', [
            'action' => route('classes.formateur.index'),
            'placeholder' => 'Rechercher une classe, un cours, un lieu…',
            'etiquettes' => $etatFiltre
                ? [['Statut : ' . $libellesEtat[$etatFiltre], ['etat'], 'ri-flag-line']]
                : [],
            'filtres' => [$filtresEtat],
            'recherche' => true,
        ])

          {{-- ===== Tableau ===== --}}
        <div class="card border shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-classes-formateur table-liste">
                    <thead>
                        <tr class="table-light">
                            <th>Cours</th>
                            <th>Classe</th>
                            <th>Période</th>
                            <th>Statut</th>
                            <th>Inscrits</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($classes as $classe)
                            @php
                                $badge = match ($classe->etat) {
                                    'en_cours' => ['bg-success-subtle text-success', 'En cours'],
                                    'a_venir'  => ['bg-warning-subtle text-warning', 'À venir'],
                                    default    => ['bg-info-subtle text-info', 'Terminée'],
                                };
                            @endphp
                            <tr>
                                <td class="fw-semibold cellule-tronquee-fixe" title="{{ $classe->cours?->titre }}">{{ $classe->cours?->titre ?? 'Cours supprimé' }}</td>
                                <td class="fw-medium cellule-tronquee-fixe" title="{{ $classe->nom }}">{{ $classe->nom }}</td>

                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <span class="classe-dates">
                                            {{ $classe->date_debut->format('d/m/Y') }}
                                            <i class="ri-arrow-right-line text-muted mx-1"></i>
                                            {{ $classe->date_fin->format('d/m/Y') }}
                                        </span>
                                        @if ($classe->horaires)
                                            <small class="text-muted"><i class="ri-time-line me-1"></i>{{ $classe->horaires }}</small>
                                        @endif
                                    </div>
                                </td>

                                {{-- Statut : colonne à part --}}
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span>
                                        @if ($classe->estFermee())
                                            <span class="badge bg-dark-subtle text-dark">Fermée</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="fw-semibold">{{ $classe->payes_count }} / {{ $classe->capacite_max }}</td>

                                <td class="text-end classe-actions">
                                    <div class="d-flex justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-soft-primary" title="Voir les détails"
                                                data-bs-toggle="modal" data-bs-target="#modalDetail"
                                                data-detail="detail-{{ $classe->id }}"
                                                data-titre="{{ $classe->nom }}">
                                            <i class="ri-eye-line"></i>
                                        </button>
                                        {{-- Ouvre la classe : les onglets (présence, quiz, forum, avis, supports) y sont tous --}}
                                        <a href="{{ route('classes.formateur.show', $classe) }}" class="btn btn-sm btn-soft-secondary"
                                           title="Ouvrir la classe">
                                            <i class="ri-folder-open-line"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    <i class="ri-group-line display-5 d-block mb-2"></i>
                                    @if ($etatFiltre || $recherche !== '')
                                        Aucune classe ne correspond à votre recherche.
                                        <a href="{{ route('classes.formateur.index') }}" class="d-block mt-2">Réinitialiser les filtres</a>
                                    @else
                                        Aucune classe ne vous est affectée pour l'instant.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($classes->count() > 0)
                <div class="card-footer bg-transparent">
                    <small class="text-muted">{{ $classes->count() }} classe(s)</small>
                </div>
            @endif
        </div>

        {{-- Contenus des fiches « œil » : le script les copie dans la fenêtre --}}
        @foreach ($classes as $classe)
            <div id="detail-{{ $classe->id }}" class="d-none">
                <div class="row g-4">
                    <div class="col-md-5">
                        <a href="{{ $classe->lieu_url }}" target="_blank" rel="noopener noreferrer"
                           class="d-block overflow-hidden rounded-3 mb-2">
                            <img src="{{ $classe->lieu_image_url }}" alt="Photo du lieu : {{ $classe->lieu }}" class="detail-image">
                        </a>
                        <div class="d-flex align-items-start gap-2">
                            <i class="ri-map-pin-line text-primary"></i>
                            <div>
                                <div class="fw-semibold">{{ $classe->lieu }}</div>
                                <a href="{{ $classe->lieu_url }}" target="_blank" rel="noopener noreferrer" class="small">
                                    Voir sur Google Maps <i class="ri-external-link-line"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-muted fw-normal">Cours</dt>
                            <dd class="col-sm-8 fw-semibold">{{ $classe->cours?->titre ?? '—' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Période</dt>
                            <dd class="col-sm-8">{{ $classe->date_debut->format('d/m/Y') }} → {{ $classe->date_fin->format('d/m/Y') }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Horaires</dt>
                            <dd class="col-sm-8">{{ $classe->horaires ?? 'Non précisés' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Inscrits</dt>
                            <dd class="col-sm-8">{{ $classe->payes_count }} / {{ $classe->capacite_max }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <div class="small text-primary fw-semibold text-uppercase">Fiche de la classe</div>
                        <h5 class="modal-title fw-bold mb-0" id="detailTitre"></h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body" id="detailCorps"></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Fenêtre « Voir » : copie le bloc caché de la classe
    document.getElementById('modalDetail').addEventListener('show.bs.modal', function (e) {
        const bouton = e.relatedTarget;
        const source = document.getElementById(bouton.dataset.detail);
        document.getElementById('detailTitre').textContent = bouton.dataset.titre;
        // Si le bloc est introuvable, on le dit au lieu d'afficher une fenêtre vide
        document.getElementById('detailCorps').innerHTML = source
            ? source.innerHTML
            : '<p class="text-muted mb-0">Détails indisponibles pour cette classe.</p>';
    });
});
</script>
@endsection