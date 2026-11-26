{{-- Pied de page de l'espace connecté (layouts/master) : même contenu que les autres pieds de page.
     Coordonnées et réseaux : config/neovision.php --}}
<footer class="footer">
    <div class="container-fluid">
        <div class="row align-items-center gy-2">
            <div class="col-sm-6">
                @include('partials.copyright')
            </div>
            <div class="col-sm-6">
                <div class="d-flex justify-content-sm-end align-items-center flex-wrap gap-3">
                    {{-- Site web officiel de NEO VISION --}}
                    <a href="{{ config('neovision.site_web') }}" target="_blank" rel="noopener" class="text-muted">
                        <i class="ri-global-line me-1 align-middle"></i>{{ preg_replace('#^https?://#', '', config('neovision.site_web')) }}
                    </a>
                    @include('partials.reseaux-sociaux')
                </div>
            </div>
        </div>
    </div>
</footer>
