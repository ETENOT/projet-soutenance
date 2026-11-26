{{-- Version texte brut de l'e-mail de bienvenue --}}
Bonjour {!! $name !!},

Bienvenue sur {{ config('neovision.plateforme') }} ! Votre inscription à la plateforme a été effectuée avec succès et votre adresse e-mail est désormais confirmée.

- Type de compte : {{ $estEntreprise ? 'Entreprise' : 'Particulier' }}
@if ($estEntreprise && $raisonSociale)
- Entreprise : {!! $raisonSociale !!}
@endif
- Adresse e-mail : {!! $email !!}
@if ($dateInscription)
- Inscrit le : {!! $dateInscription !!}
@endif

Découvrir les cours : {!! route('cours.catalogue') !!}

Cordialement,
L'équipe {{ config('neovision.plateforme') }}

--
{{ config('neovision.nom') }} · {{ config('neovision.site_web') }}
