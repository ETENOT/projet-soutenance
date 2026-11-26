{{--
    Gabarit COMMUN de tous les e-mails envoyés par la plateforme (charte graphique NEO VISION).
    - Couleurs tirées du logo : config('neovision.couleurs') (rouge de l'étoile, bleus du texte).
    - Le logo est INCLUS dans l'e-mail ($message->embed) : il s'affiche même si APP_URL vaut
      http://localhost (une image en lien vers localhost serait invisible chez le destinataire).
    - Styles « en ligne » (style="...") uniquement : la plupart des messageries ignorent le CSS en <head>.

    Utilisation :  @extends('Emails.layout')
                   @section('titre', 'Objet affiché dans l\'onglet')
                   @section('contenu') ... @endsection
--}}
@php
    $nv = config('neovision');
    $c = $nv['couleurs'];

    // Logo : pièce jointe « en ligne » si l'e-mail est en cours d'envoi, sinon URL publique (aperçu navigateur)
    $cheminLogo = public_path('images/logo_neovision.png');
    $logo = (isset($message) && method_exists($message, 'embed') && is_file($cheminLogo))
        ? $message->embed($cheminLogo)
        : asset('images/logo_neovision.png');

    // Réseaux sociaux renseignés (entreprise puis formation), affichés en liens texte :
    // les polices d'icônes ne fonctionnent pas dans les messageries.
    $reseaux = collect($nv['reseaux']['entreprise'] ?? [])
        ->merge(collect($nv['reseaux']['formation'] ?? [])->map(fn ($r) => $r + ['formation' => true]))
        ->filter(fn ($r) => filled($r['url']));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titre', $nv['plateforme'])</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f6f9; font-family:'Helvetica Neue', Helvetica, Arial, sans-serif; color:{{ $c['texte'] }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f3f6f9; padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                   style="max-width:560px; background-color:#ffffff; border-radius:10px; overflow:hidden; border:1px solid {{ $c['bordure'] }};">

                {{-- ===== En-tête : logo sur fond blanc ===== --}}
                <tr>
                    <td align="center" style="padding:24px 32px 18px;">
                        <a href="{{ url('/') }}" style="text-decoration:none;">
                            <img src="{{ $logo }}" alt="{{ $nv['nom'] }}" height="48" style="display:block; height:48px; width:auto; border:0;">
                        </a>
                    </td>
                </tr>

                {{-- ===== Bandeau aux couleurs du logo : rouge (étoile) + bleu (texte) ===== --}}
                <tr>
                    <td style="padding:0; font-size:0; line-height:0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td width="30%" height="5" style="background-color:{{ $c['rouge'] }}; height:5px;"></td>
                                <td width="70%" height="5" style="background-color:{{ $c['bleu'] }}; height:5px;"></td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ===== Contenu propre à chaque e-mail ===== --}}
                <tr>
                    <td style="padding:32px; font-size:15px; line-height:1.6; color:#495057;">
                        @yield('contenu')
                    </td>
                </tr>

                {{-- ===== Pied de page : coordonnées, site web, réseaux, copyright ===== --}}
                <tr>
                    <td style="background-color:{{ $c['bleu_fonce'] }}; padding:22px 32px; text-align:center; color:#ffffff;">
                        <div style="font-size:15px; font-weight:700; margin-bottom:2px;">{{ $nv['plateforme'] }}</div>
                        <div style="font-size:12px; opacity:0.85; margin-bottom:12px; font-style:italic;">{{ $nv['slogan'] }}</div>

                        <div style="font-size:12px; line-height:1.8;">
                            @if ($nv['telephone'])
                                <a href="tel:{{ preg_replace('/\s+/', '', $nv['telephone']) }}" style="color:#ffffff; text-decoration:none;">{{ $nv['telephone'] }}</a>
                                &nbsp;·&nbsp;
                            @endif
                            @if ($nv['email'])
                                <a href="mailto:{{ $nv['email'] }}" style="color:#ffffff; text-decoration:none;">{{ $nv['email'] }}</a>
                                &nbsp;·&nbsp;
                            @endif
                            <a href="{{ $nv['site_web'] }}" style="color:#ffffff; text-decoration:underline;">{{ preg_replace('#^https?://#', '', $nv['site_web']) }}</a>
                        </div>

                        @if ($reseaux->isNotEmpty())
                            <div style="font-size:12px; margin-top:8px;">
                                @foreach ($reseaux as $reseau)
                                    <a href="{{ $reseau['url'] }}" style="color:#ffffff; text-decoration:underline;">{{ $reseau['libelle'] }}{{ ! empty($reseau['formation']) ? ' (formation)' : '' }}</a>@if (! $loop->last)&nbsp;·&nbsp;@endif
                                @endforeach
                            </div>
                        @endif

                        <div style="font-size:11px; opacity:0.75; margin-top:14px;">
                            &copy; {{ date('Y') }} {{ $nv['nom'] }}. Tous droits réservés.
                        </div>
                    </td>
                </tr>
            </table>

            {{-- Mention discrète sous la carte --}}
            <p style="font-size:11px; color:#98a6ad; margin:14px 0 0; text-align:center;">
                Cet e-mail vous a été envoyé automatiquement par la plateforme {{ $nv['plateforme'] }}, merci de ne pas y répondre.
            </p>
        </td>
    </tr>
</table>
</body>
</html>
