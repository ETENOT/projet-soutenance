{{-- En-tête commun des pages visiteur (accueil, catalogue, fiche d'un cours, contact).
     Fixe en haut de l'écran : il reste visible quand on descend dans la page.
     À placer EN DEHORS de .nv-home : son overflow-x: hidden empêcherait le position: sticky. --}}
@php
    $surAccueil = request()->routeIs('root');
    // Sur l'accueil : défilement vers la section ; ailleurs : retour à l'accueil, à la bonne section
    $ancre = fn (string $id) => ($surAccueil ? '' : url('/')) . '#' . $id;
@endphp

<nav class="navbar navbar-expand-lg sticky-top nv-navbar">
    <div class="container">
        <a class="navbar-brand" href="{{ url('/') }}">
            <img src="{{ asset('images/logo_neovision.png') }}" alt="NEO VISION" height="34">
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nvMenu"
                aria-controls="nvMenu" aria-expanded="false" aria-label="Ouvrir le menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="nvMenu">
            <ul class="navbar-nav nav nav-pills mx-lg-4 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link {{ $surAccueil ? 'active' : '' }}" href="{{ $surAccueil ? '#accueil' : url('/') }}">Accueil</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('cours.*') ? 'active' : '' }}" href="{{ route('cours.catalogue') }}">Cours</a>
                </li>
                <li class="nav-item"><a class="nav-link" href="{{ $ancre('calendrier') }}">Classes</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ $ancre('parcours-entreprise') }}">Entreprises</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ $ancre('pourquoi') }}">À propos</a></li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('contact') ? 'active' : '' }}" href="{{ route('contact') }}">Contact</a>
                </li>
            </ul>

            {{-- Connexion / inscription (ou accès à l'espace si la personne est déjà connectée) --}}
            <div class="d-flex align-items-center gap-2 ms-lg-auto pb-3 pb-lg-0">
                <span class="nv-user-icon"><i class="ri-user-3-fill"></i></span>
                <div class="lh-sm">
                    @auth
                        <a href="{{ route('dashboard') }}" class="fw-semibold d-block nv-user-link">Mon espace</a>
                    @else
                        <a href="{{ route('login') }}" class="fw-semibold d-block nv-user-link">Connexion</a>
                        <small><a href="{{ route('register') }}" class="text-muted">ou Inscription</a></small>
                    @endauth
                </div>
            </div>
        </div>
    </div>
</nav>