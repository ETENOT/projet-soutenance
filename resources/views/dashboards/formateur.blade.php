@extends('layouts.master')

@section('title')
    Tableau de bord formateur
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            Dashboards
        @endslot
        @slot('title')
            Espace formateur
        @endslot
    @endcomponent

    {{-- Repères essentiels du formateur --}}
    <div class="row g-3">
        @include('dashboards.partials.carte-stat', [
            'largeur' => 'col-xl-3 col-md-6',
            'titre' => 'Mes classes',
            'icone' => 'users',
            'couleur' => 'info',
            'lien' => route('classes.formateur.index'),
            'valeur' => $nombreClasses,
        ])

        @include('dashboards.partials.carte-stat', [
            'largeur' => 'col-xl-3 col-md-6',
            'titre' => 'Classes en cours',
            'icone' => 'play-circle',
            'couleur' => 'success',
            'valeur' => $classesEnCours,
        ])

        @include('dashboards.partials.carte-stat', [
            'largeur' => 'col-xl-3 col-md-6',
            'titre' => 'Stagiaires',
            'icone' => 'check-circle',
            'couleur' => 'warning',
            'valeur' => $apprenantsPayes,
        ])

        @if ($prochaineClasse)
            <div class="col-xl-3 col-md-6 mb-3">
                <button type="button" class="card card-animate h-100 w-100 mb-0 text-start border-0"
                        data-bs-toggle="modal" data-bs-target="#modalProchaineClasse">
                    <span class="card-body d-flex justify-content-between align-items-center py-2 px-3" style="min-height: 5.25rem;">
                        <span class="me-2 overflow-hidden">
                            <span class="fw-medium text-muted fs-13 mb-1 d-block">Prochaine classe</span>
                            <span class="ff-secondary fw-semibold fs-16 d-block text-truncate">
                                {{ $prochaineClasse->date_debut->format('d/m/Y') }}
                            </span>
                            <span class="text-muted fs-12 d-block text-truncate">{{ $prochaineClasse->nom }}</span>
                        </span>
                        <span class="avatar-xs flex-shrink-0">
                            <span class="avatar-title bg-primary-subtle rounded-circle fs-4">
                                <i data-feather="calendar" width="16" height="16" class="text-primary"></i>
                            </span>
                        </span>
                    </span>
                </button>
            </div>
        @else
            @include('dashboards.partials.carte-stat', [
                'largeur' => 'col-xl-3 col-md-6',
                'titre' => 'Prochaine classe',
                'icone' => 'calendar',
                'couleur' => 'primary',
                'texte' => 'Aucune classe à venir',
                'texteClasse' => 'text-muted',
            ])
        @endif
    </div>

    {{-- Calendrier des classes à venir et en cours --}}
    <div class="row">
        <div class="col-12">
            @include('partials.calendrier-classes', [
                'evenements' => $evenementsCalendrier,
                'titre' => 'Calendrier de mes classes',
                'simple' => true,
                'legende' => [['nv-cal-a-venir', 'À venir'], ['nv-cal-en-cours', 'En cours'], ['nv-cal-terminee', 'Terminée']],
            ])
        </div>
    </div>

    @if ($prochaineClasse)
        <div class="modal fade" id="modalProchaineClasse" tabindex="-1" aria-labelledby="titreProchaineClasse" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <div class="small text-primary fw-semibold text-uppercase">Prochaine classe</div>
                            <h5 class="modal-title fw-bold mb-0" id="titreProchaineClasse">{{ $prochaineClasse->nom }}</h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-muted fw-normal">Cours</dt>
                            <dd class="col-sm-8 fw-semibold">{{ $prochaineClasse->cours?->titre ?? 'Non précisé' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Période</dt>
                            <dd class="col-sm-8">{{ $prochaineClasse->date_debut->format('d/m/Y') }} → {{ $prochaineClasse->date_fin->format('d/m/Y') }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Horaires</dt>
                            <dd class="col-sm-8">{{ $prochaineClasse->horaires ?? 'Non précisés' }}</dd>
                            <dt class="col-sm-4 text-muted fw-normal">Lieu</dt>
                            <dd class="col-sm-8">{{ $prochaineClasse->lieu ?? 'Non précisé' }}</dd>
                        </dl>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Fermer</button>
                        <a href="{{ route('classes.formateur.show', $prochaineClasse) }}" class="btn btn-primary">
                            Ouvrir la classe
                        </a>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@section('script')
    <script src="{{ URL::asset('build/js/app.js') }}"></script>
@endsection
