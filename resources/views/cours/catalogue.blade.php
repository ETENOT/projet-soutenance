@extends(Auth::check() ? 'layouts.master' : 'layouts.master-without-nav')

@section('title')
Catalogue des cours
@endsection

{{-- Le layout visiteur attend la balise <body> depuis la vue --}}
@guest
    @section('body')
    <body>
    @endsection
@endguest

@section('content')

{{-- En-tête commun des pages visiteur : fixe en haut, logo + menu + connexion --}}
@guest
    @include('partials.navbar-public')
@endguest

@php
    $role = Auth::user()?->role?->nom;
@endphp

{{-- ===== Fil d'Ariane (connectés) ===== --}}
@auth
    @component('components.breadcrumb')
        @slot('li_1') Cours @endslot
        @slot('title') Catalogue des cours @endslot
    @endcomponent
@endauth

<div class="{{ Auth::check() ? 'container-fluid' : 'container pt-3 pb-5' }}">

    {{-- ===== Bannière compacte : titre + recherche sur une seule ligne ===== --}}
    <div class="bg-primary bg-gradient text-white rounded-3 px-4 py-3 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-md-7">
                <h4 class="fw-bold text-white mb-0">Découvrez nos cours</h4>
            </div>

            <div class="col-md-5">
                <form method="GET" action="{{ route('cours.catalogue') }}">
                    <div class="form-control h-auto d-flex align-items-center gap-1 py-1 shadow-sm bg-white">
                        <i class="ri-search-line text-primary me-1"></i>
                        <input type="text" name="search" value="{{ $search }}"
                            class="form-control border-0 shadow-none flex-grow-1 w-auto p-1"
                            placeholder="Cherchez un cours par son nom ou sa catégorie…"
                            aria-label="Rechercher un cours par nom ou par catégorie">
                    </div>
                    {{-- Entrée suffit ; ce bouton invisible garde l'envoi accessible au clavier et sur téléphone --}}
                    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">Rechercher</button>
                </form>
            </div>
        </div>
    </div>

    {{-- ===== En-tête des résultats ===== --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1">Nos cours</h4>
            <p class="text-muted small mb-0">
                @if($search !== '')
                    {{ $cours->total() }} résultat(s) pour « {{ $search }} »
                @else
                    {{ $cours->total() }} cours disponible(s)
                @endif
            </p>
        </div>

        @if($search !== '')
            <a href="{{ route('cours.catalogue') }}" class="btn btn-outline-secondary btn-sm">
                <i class="ri-close-line me-1"></i> Réinitialiser
            </a>
        @endif
    </div>

    {{-- ===== Liste des cours ===== --}}
    <div class="row g-4">
        @forelse($cours as $unCours)
            <div class="col-xl-3 col-lg-4 col-md-6">
                @include('cours.partials.carte', [
                    'unCours' => $unCours,
                    'index'   => $cours->firstItem() + $loop->index - 1,
                ])
            </div>
        @empty
            {{-- Aucun cours --}}
            <div class="col-12 text-center py-5">
                <i class="ri-inbox-line text-muted display-4"></i>
                <h5 class="mt-3">Aucun cours trouvé</h5>
                <p class="text-muted">Essayez avec un autre terme de recherche.</p>

                @if($search !== '')
                    <a href="{{ route('cours.catalogue') }}" class="btn btn-primary">Voir tous les cours</a>
                @endif
            </div>
        @endforelse
    </div>

    {{-- ===== Pagination ===== --}}
    @if($cours->hasPages())
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mt-4 gap-3">
            <small class="text-muted">
                Affichage de {{ $cours->firstItem() }} à {{ $cours->lastItem() }}
                sur {{ $cours->total() }} cours
            </small>
            {{ $cours->links() }}
        </div>
    @endif
    
</div>

{{-- Visiteur : même pied de page que l'accueil (le connecté a celui du layout master) --}}
@guest
    @include('partials.footer-public')
@endguest
@endsection