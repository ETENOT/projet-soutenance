{{-- Pied de page des pages sans menu (confirmation de mot de passe, fin d'inscription Google, erreurs...).
     Même contenu que les autres pieds de page : copyright, site web et réseaux sociaux de NEO VISION. --}}
<footer class="footer">
    <div class="container">
        <div class="text-center">
            <div class="mb-2">@include('partials.reseaux-sociaux')</div>
            <p class="mb-1 text-muted">@include('partials.copyright')</p>
            <a href="{{ config('neovision.site_web') }}" target="_blank" rel="noopener" class="small text-muted">
                <i class="ri-global-line me-1 align-middle"></i>{{ preg_replace('#^https?://#', '', config('neovision.site_web')) }}
            </a>
        </div>
    </div>
</footer>
