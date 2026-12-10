@extends('layouts.master')

@section('title', 'Avis sur moi')

@section('content')

@component('components.breadcrumb')
    @slot('li_1')
        <a href="{{ route('dashboard') }}">Espace formateur</a>
    @endslot
    @slot('title')
        Avis sur moi
    @endslot
@endcomponent

<div class="container-fluid pb-4">
    @if ($classeFiltre)
        @include('classes.formateur._onglets', ['classe' => $classeFiltre, 'actif' => 'avis'])
    @endif


    {{-- ===== Filtre par classe ===== --}}
    <form method="GET" action="{{ route('avis_formateurs.formateur.index') }}" class="col-12 col-md-8 col-lg-6 col-xl-5 ms-md-auto mb-3">
        <div class="d-flex align-items-center gap-2">
            <select id="filtre-classe-avis" name="classe" class="form-select shadow-sm" aria-label="Filtrer par classe"
                    onchange="this.form.submit()">
                <option value="">Tous mes avis ({{ $nombreAvisTotal }})</option>
                @foreach ($mesClasses as $classe)
                    <option value="{{ $classe->id }}" @selected($classeFiltre?->id === $classe->id)>
                        {{ $classe->cours->titre }} — {{ $classe->nom }} ({{ $classe->avis_formateurs_count }} avis)
                    </option>
                @endforeach
            </select>
            @if ($classeFiltre)
                <a href="{{ route('avis_formateurs.formateur.index') }}" class="btn btn-light border shadow-sm flex-shrink-0">
                    <i class="ri-refresh-line"></i>
                </a>
            @endif
        </div>
        <noscript><button type="submit" class="btn btn-primary mt-2">Filtrer</button></noscript>
    </form>

    <div class="row g-3">

        {{-- ===== Détail par critère ===== --}}
        <div class="col-lg-4">
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-transparent">
                    <h6 class="fw-semibold mb-0">Détail par critère</h6>
                </div>
                <div class="card-body">
                    @if ($moyennes)
                        <div class="text-center mb-3">
                            @include('cours.partials.etoiles', ['note' => $moyennes['globale'] ?? 0, 'taille' => 'fs-4'])
                        </div>
                        @include('evaluations.partials.lignes-notes', [
                            'criteres' => \App\Models\AvisFormateur::CRITERES,
                            'source' => $moyennes,
                        ])
                    @else
                        <p class="text-muted mb-0">Pas encore de note.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- ===== Liste des avis (sans le nom des stagiaires) ===== --}}
        <div class="col-lg-8">
            <div class="card border shadow-sm mb-0">
                <div class="card-header bg-transparent">
                    <h6 class="fw-semibold mb-0">Ce que disent les stagiaires</h6>
                </div>
                <div class="card-body">
                    @forelse ($avis as $unAvis)
                        <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                                <div class="text-muted small">
                                    {{ $unAvis->classe->cours->titre }} · {{ $unAvis->classe->nom }}
                                </div>
                                <small class="text-muted text-nowrap">{{ $unAvis->created_at->heureLocale()->format('d/m/Y') }}</small>
                            </div>

                            @include('evaluations.partials.lignes-notes', [
                                'criteres' => \App\Models\AvisFormateur::CRITERES,
                                'source' => $unAvis,
                            ])

                            @if ($unAvis->commentaire)
                                <p class="text-muted mt-2 mb-0">{!! nl2br(e($unAvis->commentaire)) !!}</p>
                            @endif
                        </div>
                    @empty
                        <div class="text-center text-muted py-4">
                            <i class="ri-star-line display-5 d-block mb-2"></i>
                            Aucun avis pour le moment. Les stagiaires peuvent le donner à la fin de la formation.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

@endsection