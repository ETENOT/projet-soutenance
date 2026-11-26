{{-- Version TEXTE BRUT des e-mails MailNeoVision (affichée par les messageries sans HTML). --}}
{!! strip_tags($greeting ?? 'Bonjour,') !!}

@foreach ($introLines ?? [] as $ligne)
{!! strip_tags($ligne) !!}

@endforeach
@if (! empty($details))
@foreach ($details as $libelle => $valeur)
@if (filled($valeur))
- {!! $libelle !!} : {!! strip_tags($valeur) !!}
@endif
@endforeach

@endif
@isset($actionText)
{!! $actionText !!} : {!! $actionUrl !!}

@endisset
@foreach ($outroLines ?? [] as $ligne)
{!! strip_tags($ligne) !!}

@endforeach
{!! ! empty($salutation) ? strip_tags($salutation) : "Cordialement,\nL'équipe " . config('neovision.plateforme') !!}

--
{{ config('neovision.nom') }} · {{ config('neovision.site_web') }}
© {{ date('Y') }} {{ config('neovision.nom') }}. Tous droits réservés.
