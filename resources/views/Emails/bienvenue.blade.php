{{-- E-mail de bienvenue (BienvenuePlateforme), envoyé une fois l'adresse e-mail confirmée.
     Gabarit commun : Emails.layout (logo + couleurs NEO VISION). --}}
@extends('Emails.layout')

@section('titre', 'Bienvenue sur ' . config('neovision.plateforme'))

@section('contenu')
    @php $c = config('neovision.couleurs'); @endphp

    {{-- $name : nom saisi à l'inscription (échappé automatiquement par {{ }}) --}}
    <p style="font-size:17px; font-weight:600; color:{{ $c['texte'] }}; margin:0 0 16px;">Bonjour {{ $name }},</p>

    <p style="margin:0 0 16px;">
        Bienvenue sur <strong style="color:{{ $c['bleu_fonce'] }};">{{ config('neovision.plateforme') }}</strong> !
        Votre inscription à la plateforme a été effectuée avec succès
        et votre adresse e-mail est désormais confirmée.
    </p>

    {{-- Récapitulatif du compte --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
           style="background-color:{{ $c['bleu_clair'] }}; border-left:4px solid {{ $c['rouge'] }}; border-radius:6px; margin:20px 0;">
        <tr>
            <td style="padding:14px 18px; font-size:14px; line-height:1.9; color:{{ $c['texte'] }};">
                <strong>Type de compte :</strong> {{ $estEntreprise ? 'Entreprise' : 'Particulier' }}<br>
                {{-- La raison sociale n'existe que pour un compte entreprise --}}
                @if ($estEntreprise && $raisonSociale)
                    <strong>Entreprise :</strong> {{ $raisonSociale }}<br>
                @endif
                <strong>Adresse e-mail :</strong> {{ $email }}<br>
                @if ($dateInscription)
                    <strong>Inscrit le :</strong> {{ $dateInscription }}
                @endif
            </td>
        </tr>
    </table>

    {{-- Suite du parcours, adaptée au type de compte --}}
    <p style="margin:0 0 8px;">
        @if ($estEntreprise)
            Vous pouvez dès maintenant consulter notre catalogue pour trouver
            les cours adaptés aux besoins de votre entreprise.
        @else
            Vous pouvez dès maintenant consulter notre catalogue, choisir
            le cours qui vous intéresse et vous inscrire à une classe.
        @endif
    </p>

    {{-- Bouton vers le catalogue. route() génère l'URL complète à partir de APP_URL (.env). --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:28px 0;">
        <tr>
            <td align="center">
                <a href="{{ route('cours.catalogue') }}"
                   style="display:inline-block; background-color:{{ $c['bleu'] }}; color:#ffffff; text-decoration:none; font-size:15px; font-weight:600; padding:12px 30px; border-radius:30px;">
                    Découvrir les cours
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 16px;">
        Cordialement,<br><strong style="color:{{ $c['bleu_fonce'] }};">L'équipe {{ config('neovision.plateforme') }}</strong>
    </p>

    <p style="font-size:13px; color:#98a6ad; margin:0;">
        Si vous n'êtes pas à l'origine de cette inscription, vous pouvez ignorer cet e-mail.
    </p>
@endsection
