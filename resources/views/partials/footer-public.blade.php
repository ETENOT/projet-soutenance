{{-- Pied de page des pages publiques (accueil, catalogue, fiche d'un cours en visiteur).
     Coordonnées, site web et réseaux sociaux viennent de config/neovision.php :
     aucune adresse n'est écrite en dur ici. Styles : .nv-footer (resources/scss/custom.scss). --}}
@php
    $nv = config('neovision');
    // Les réseaux de la formation ne s'affichent que s'il y en a au moins un de renseigné
    $aReseauxFormation = collect($nv['reseaux']['formation'] ?? [])->contains(fn ($r) => filled($r['url']));
@endphp

<footer class="nv-footer pt-4 pb-3">
    <div class="container">
        <div class="row gy-4">

            {{-- Logo + devise --}}
            <div class="col-lg-4">
                <img src="{{ asset('images/logo_neovision.png') }}" alt="{{ $nv['nom'] }}" height="28" class="mb-2 d-block">
                <p class="small text-muted mb-0">{{ $nv['slogan'] }}</p>
            </div>

            {{-- Liens de la plateforme --}}
            <div class="col-6 col-lg-2">
                <h6 class="fw-semibold mb-2">Plateforme</h6>
                <ul class="list-unstyled small mb-0 d-grid gap-1">
                    <li><a href="{{ route('cours.catalogue') }}">Cours</a></li>
                    <li><a href="{{ url('/') }}#pourquoi">À propos</a></li>
                    @guest
                        <li><a href="{{ route('login') }}">Connexion</a></li>
                        <li><a href="{{ route('register') }}">Inscription</a></li>
                    @endguest
                </ul>
            </div>

            {{-- Contact + site web --}}
            <div class="col-6 col-lg-3">
                <h6 class="fw-semibold mb-2">Contact</h6>
                <ul class="list-unstyled small mb-0 d-grid gap-1">
                    @if ($nv['telephone'])
                        <li><i class="ri-phone-line me-1 text-danger"></i><a href="tel:{{ preg_replace('/\s+/', '', $nv['telephone']) }}">{{ $nv['telephone'] }}</a></li>
                    @endif
                    @if ($nv['email'])
                        <li><i class="ri-mail-line me-1 text-danger"></i><a href="mailto:{{ $nv['email'] }}">{{ $nv['email'] }}</a></li>
                    @endif
                    <li>
                        <i class="ri-global-line me-1 text-danger"></i>
                        <a href="{{ $nv['site_web'] }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $nv['site_web']) }}</a>
                    </li>
                    @if ($nv['site_formations'])
                        <li>
                            <i class="ri-graduation-cap-line me-1 text-danger"></i>
                            <a href="{{ $nv['site_formations'] }}" target="_blank" rel="noopener">Nos formations sur le site</a>
                        </li>
                    @endif
                </ul>
            </div>

            {{-- Réseaux sociaux : groupe NEO VISION, puis formation NéoVision (si renseignés) --}}
            <div class="col-lg-3">
                <h6 class="fw-semibold mb-2">Suivez-nous</h6>
                <div class="small text-muted mb-1">{{ $nv['nom'] }}</div>
                @include('partials.reseaux-sociaux', ['reseauxGroupe' => 'entreprise'])

                @if ($aReseauxFormation)
                    <div class="small text-muted mt-3 mb-1">Formation NéoVision</div>
                    @include('partials.reseaux-sociaux', ['reseauxGroupe' => 'formation', 'reseauxStyle' => 'btn-soft-danger'])
                @endif
            </div>
        </div>

        {{-- Ligne de copyright, identique sur toute la plateforme --}}
        <div class="border-top mt-4 pt-3 d-flex flex-column flex-md-row justify-content-between gap-2 small text-muted">
            <span>@include('partials.copyright')</span>
            @if ($nv['adresse'])
                <span><i class="ri-map-pin-line me-1"></i>{{ $nv['adresse'] }}</span>
            @endif
        </div>
    </div>
</footer>
