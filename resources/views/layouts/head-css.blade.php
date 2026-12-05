{{-- Fuseau horaire du navigateur -> cookie « fuseau » (lu par App\Support\Fuseau) : les heures sont
     enregistrées en UTC et affichées dans le fuseau de la personne qui consulte la page.
     Si la page vient d'être calculée avec un autre fuseau, on la recharge UNE fois (garde anti-boucle). --}}
<script>
    (function () {
        try {
            var fuseau = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (!fuseau) return;
            var trouve = document.cookie.match(/(?:^|; )fuseau=([^;]*)/);
            if (trouve && decodeURIComponent(trouve[1]) === fuseau) return;

            document.cookie = 'fuseau=' + encodeURIComponent(fuseau) + '; path=/; max-age=31536000; SameSite=Lax';

            // Fuseau utilisé par le serveur pour cette page ; différent = heures affichées fausses
            var fuseauServeur = @json(\App\Support\Fuseau::courant());
            var dejaRecharge = sessionStorage.getItem('fuseauRecharge') === fuseau;
            if (fuseauServeur !== fuseau && !dejaRecharge && document.cookie.indexOf('fuseau=') !== -1) {
                sessionStorage.setItem('fuseauRecharge', fuseau);
                location.reload();
            }
        } catch (e) { /* navigateur sans Intl ou sans cookies : fuseau par défaut (Gabon) */ }
    })();
</script>
@yield('css')
<!-- Layout config Js -->
<script src="{{ URL::asset('build/js/layout.js') }}"></script>
<!-- Bootstrap Css -->
<link href="{{ URL::asset('build/css/bootstrap.min.css') }}" id="bootstrap-style" rel="stylesheet" type="text/css" />
<!-- Icons Css -->
<link href="{{ URL::asset('build/css/icons.min.css') }}" rel="stylesheet" type="text/css" />
<!-- App Css-->
<link href="{{ URL::asset('build/css/app.min.css') }}" id="app-style" rel="stylesheet" type="text/css" />
<!-- custom Css-->
<link href="{{ URL::asset('build/css/custom.min.css') }}" id="app-style" rel="stylesheet" type="text/css" />
{{-- @yield('css') --}}
