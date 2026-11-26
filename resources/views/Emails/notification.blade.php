{{--
    Version HTML des e-mails construits avec App\Notifications\Messages\MailNeoVision
    (greeting / line / action / details...). Reçoit les données de MailMessage::toArray() :
    $greeting, $introLines, $actionText, $actionUrl, $outroLines, $salutation, $level
    + $details (tableau « libellé => valeur ») ajouté par MailNeoVision::details().
--}}
@extends('Emails.layout')

@section('titre', $subject ?? config('neovision.plateforme'))

@section('contenu')
    @php
        $c = config('neovision.couleurs');
        // Couleur du bouton : rouge pour une erreur, bleu sinon (couleurs du logo)
        $couleurBouton = ($level ?? null) === 'error' ? $c['rouge'] : $c['bleu'];
    @endphp

    {{-- Formule d'ouverture --}}
    <p style="font-size:17px; font-weight:600; color:{{ $c['texte'] }}; margin:0 0 16px;">
        {{ $greeting ?? 'Bonjour,' }}
    </p>

    {{-- Paragraphes avant le bouton --}}
    @foreach ($introLines ?? [] as $ligne)
        <p style="margin:0 0 14px;">{{ $ligne }}</p>
    @endforeach

    {{-- Récapitulatif (cours, classe, dates, horaires, montant...) --}}
    @if (! empty($details))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
               style="background-color:{{ $c['bleu_clair'] }}; border-left:4px solid {{ $c['rouge'] }}; border-radius:6px; margin:20px 0;">
            <tr>
                <td style="padding:14px 18px; font-size:14px; line-height:1.9; color:{{ $c['texte'] }};">
                    @foreach ($details as $libelle => $valeur)
                        @if (filled($valeur))
                            <strong>{{ $libelle }} :</strong> {{ $valeur }}<br>
                        @endif
                    @endforeach
                </td>
            </tr>
        </table>
    @endif

    {{-- Bouton d'action --}}
    @isset($actionText)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:28px 0;">
            <tr>
                <td align="center">
                    <a href="{{ $actionUrl }}" target="_blank" rel="noopener"
                       style="display:inline-block; background-color:{{ $couleurBouton }}; color:#ffffff; text-decoration:none; font-size:15px; font-weight:600; padding:12px 30px; border-radius:30px;">
                        {{ $actionText }}
                    </a>
                </td>
            </tr>
        </table>
    @endisset

    {{-- Paragraphes après le bouton --}}
    @foreach ($outroLines ?? [] as $ligne)
        <p style="margin:0 0 14px;">{{ $ligne }}</p>
    @endforeach

    {{-- Signature --}}
    <p style="margin:24px 0 0;">
        @if (! empty($salutation))
            {{ $salutation }}
        @else
            Cordialement,<br><strong style="color:{{ $c['bleu_fonce'] }};">L'équipe {{ config('neovision.plateforme') }}</strong>
        @endif
    </p>

    {{-- Lien en clair si le bouton ne fonctionne pas --}}
    @isset($actionText)
        <p style="font-size:12px; color:#98a6ad; margin:24px 0 0; padding-top:14px; border-top:1px solid {{ $c['bordure'] }}; word-break:break-all;">
            Si le bouton « {{ $actionText }} » ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
            <a href="{{ $actionUrl }}" style="color:{{ $c['bleu'] }};">{{ $displayableActionUrl ?? $actionUrl }}</a>
        </p>
    @endisset
@endsection
