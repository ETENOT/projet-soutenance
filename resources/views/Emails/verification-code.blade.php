{{-- E-mail du code de vérification à 6 chiffres (VerifyEmailWithCode).
     Gabarit commun : Emails.layout (logo + couleurs NEO VISION). --}}
@extends('Emails.layout')

@section('titre', 'Code de vérification')

@section('contenu')
    @php $c = config('neovision.couleurs'); @endphp

    <p style="font-size:17px; font-weight:600; color:{{ $c['texte'] }}; margin:0 0 16px;">Bonjour {{ $name }},</p>

    <p style="margin:0 0 20px;">
        Merci de votre inscription. Voici votre code de vérification pour confirmer votre adresse e-mail :
    </p>

    {{-- Le code, en grand, aux couleurs du logo --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0;">
        <tr>
            <td align="center">
                <span style="display:inline-block; font-size:32px; letter-spacing:10px; font-weight:700; color:{{ $c['bleu_fonce'] }}; background-color:{{ $c['bleu_clair'] }}; border:2px dashed {{ $c['rouge'] }}; padding:14px 24px; border-radius:8px;">
                    {{ $code }}
                </span>
            </td>
        </tr>
    </table>

    <p style="font-size:14px; color:#6c757d; margin:0 0 16px;">
        Ce code est valable pendant <strong>5 minutes</strong>. Si vous n'avez pas demandé ce code, ignorez cet e-mail.
    </p>

    <p style="margin:0;">
        Cordialement,<br><strong style="color:{{ $c['bleu_fonce'] }};">L'équipe {{ config('neovision.plateforme') }}</strong>
    </p>
@endsection
