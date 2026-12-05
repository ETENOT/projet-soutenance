<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu {{ $paiement->numero_recu }}</title>

    {{-- FORMAT : une feuille A4 portrait avec DEUX reçus identiques (horizontaux) l'un sous l'autre :
         « Copie client » en haut et « Copie NEO-VISION » en bas, à découper sur le trait pointillé.
         Passe sur n'importe quelle imprimante de bureau. Le même @page est lu par le PDF (dompdf)
         et par l'impression du navigateur. Mise en page en tableaux (dompdf ne gère ni flexbox ni grid). --}}
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 13px; color: #111; margin: 0; background: #fff; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: middle; }

        .barre { width: 720px; margin: 18px auto 0; text-align: right; }
        .btn { display: inline-block; padding: 7px 14px; border-radius: 4px; font-size: 14px; text-decoration: none; border: 0; cursor: pointer; color: #fff; background: #374151; }

        .feuille { box-sizing: border-box; width: 720px; margin: 12px auto 32px; background: #fff; padding: 8mm; box-shadow: 0 1px 4px rgba(0,0,0,.2); }
        .pdf .feuille { width: 100%; margin: 0; padding: 0; box-shadow: none; }

        /* Un reçu = une demi-feuille */
        /* 132 mm : place pour la ligne « Réduction » et le reste à payer (2 x 132 mm + découpe tiennent dans l'A4) */
        .recu { height: 132mm; overflow: hidden; }
        .coupe { border-top: 1px dashed #666; margin: 3mm 0 0; height: 0; }
        .coupe-lib { text-align: center; font-size: 9px; color: #888; margin: 1mm 0 3mm; }

        .logo { width: 100px; }
        .titre { text-align: right; }
        .titre .nom { font-size: 18px; font-weight: bold; letter-spacing: 1px; }
        .titre .petit { font-size: 12px; color: #444; margin-top: 3px; }
        .copie { display: inline-block; margin-top: 5px; border: 1px solid #111; padding: 1px 10px; font-size: 11px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }

        .ligne { border-top: 1px solid #111; margin: 5px 0 2px; }

        .infos td { padding: 3px 0; border-bottom: 1px dotted #999; font-size: 12px; }
        .infos .lib { width: 140px; color: #555; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; }
        .infos .val { font-weight: bold; }

        .total { border: 1.5px solid #111; margin-top: 8px; }
        .total td { padding: 3px 12px; }
        .total .lib { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        .total .montant { text-align: right; font-size: 20px; font-weight: bold; }

        .bas { margin-top: 6px; }
        .paye { display: inline-block; border: 1.5px solid #111; padding: 3px 14px; font-size: 15px; font-weight: bold; letter-spacing: 2px; }
        .paye-date { font-size: 11px; color: #444; margin-top: 4px; }
        /* Signature agrandie */
        .signature { border-bottom: 1px solid #111; text-align: center; }
        .signature img { width: 250px; height: auto; }
        .sig-lib { margin-top: 3px; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #555; text-align: center; }

        .pied { margin-top: 6px; font-size: 10px; color: #555; text-align: center; }

        @media print {
            body { background: #fff; }
            .barre { display: none; }
            .feuille { width: 100%; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body class="{{ $pdf ? 'pdf' : '' }}">

{{-- Boutons visibles à l'écran uniquement (jamais dans le PDF ni à l'impression) --}}
@unless ($pdf)
    <div class="barre">
        <button type="button" class="btn" onclick="window.print()">Imprimer</button>
        <a class="btn" href="{{ route('paiements.recu.telecharger', $paiement) }}">Télécharger le PDF</a>
        <a class="btn" href="javascript:history.back()">Retour</a>
    </div>
@endunless

@php
    $inscription = $paiement->inscription;
    $classe = $inscription->classe;
    $cours = $classe->cours;
    $stagiaire = $inscription->user;

    // dompdf lit le logo sur le disque ; le navigateur le lit par son URL.
    $logo = $pdf ? public_path('images/logo_neovision.png') : asset('images/logo_neovision.png');

    // Signature + cachet NEO VISION (même image que l'attestation : elle contient les deux).
    $signature = $pdf ? public_path('images/attestation/signature.jpg') : asset('images/attestation/signature.jpg');
@endphp

<div class="feuille">
@foreach (['Copie client', 'Copie NEO-VISION'] as $copie)

    <div class="recu">
        <table>
            <tr>
                <td><img class="logo" src="{{ $logo }}" alt="NEO VISION"></td>
                <td class="titre">
                    <div class="nom">REÇU DE PAIEMENT</div>
                    <div class="petit">N° {{ $paiement->numero_recu }} &nbsp;·&nbsp; {{ $paiement->created_at->heureLocale()->format('d/m/Y à H:i') }}</div>
                    <div class="copie">{{ $copie }}</div>
                </td>
            </tr>
        </table>

        <div class="ligne"></div>

        <table class="infos">
            <tr><td class="lib">Reçu de</td><td class="val">{{ $stagiaire->name }}</td></tr>
            <tr><td class="lib">Cours</td><td class="val">{{ $cours->titre }}</td></tr>
            <tr><td class="lib">Classe</td><td class="val">{{ $classe->nom }}</td></tr>
            <tr><td class="lib">Période</td><td class="val">du {{ $classe->date_debut->format('d/m/Y') }} au {{ $classe->date_fin->format('d/m/Y') }}</td></tr>
            {{-- Réductions comprises dans le prix : promotion du cours (figée à l'inscription) et remise accordée --}}
            @if ($inscription->promo_pourcentage || $inscription->remise_pourcentage)
                <tr>
                    <td class="lib">Réduction</td>
                    <td class="val">
                        @if ($inscription->promo_pourcentage)
                            Promotion -{{ $inscription->promo_pourcentage }} %
                        @endif
                        @if ($inscription->promo_pourcentage && $inscription->remise_pourcentage)
                            &nbsp;·&nbsp;
                        @endif
                        @if ($inscription->remise_pourcentage)
                            Remise -{{ $inscription->remise_pourcentage }} %
                            @if ($inscription->remise_motif)
                                <span style="font-weight: normal; color: #555">({{ \Illuminate\Support\Str::limit($inscription->remise_motif, 60) }})</span>
                            @endif
                        @endif
                    </td>
                </tr>
            @endif
            <tr>
                <td class="lib">Paiement</td>
                <td class="val">
                    {{ $paiement->libelle_mode }}
                    @if ($paiement->reference)
                        · Réf. {{ $paiement->reference }}
                    @endif
                </td>
            </tr>
        </table>

        <table class="total">
            <tr>
                <td class="lib">Montant payé</td>
                <td class="montant">{{ number_format($paiement->montant, 0, ',', ' ') }} fcfa</td>
            </tr>
            {{-- Paiement partiel : le reçu rappelle le prix total et le reste à payer --}}
            @if ($paiement->estPartiel())
                <tr>
                    <td class="lib">Prix de la formation</td>
                    <td style="text-align: right">{{ number_format($paiement->montant_total, 0, ',', ' ') }} fcfa</td>
                </tr>
                <tr>
                    <td class="lib">Reste à payer</td>
                    <td style="text-align: right; font-weight: bold">{{ number_format($paiement->reste_a_payer, 0, ',', ' ') }} fcfa</td>
                </tr>
            @endif
        </table>

        <table class="bas">
            <tr>
                <td style="width: 34%; vertical-align: top">
                    <span class="paye">{{ $paiement->estPartiel() ? 'PAIEMENT PARTIEL' : 'PAYÉ' }}</span>
                    <div class="paye-date">le {{ $paiement->created_at->heureLocale()->format('d/m/Y') }}</div>
                </td>
                <td style="width: 66%; vertical-align: top">
                    <div class="signature"><img src="{{ $signature }}" alt="Cachet et signature NEO VISION"></div>
                    <div class="sig-lib">Cachet et signature</div>
                </td>
            </tr>
        </table>

        <div class="pied">NEO VISION · Ce reçu atteste le règlement des frais du cours ci-dessus.</div>
    </div>

    @if ($loop->first)
        <div class="coupe"></div>
        <div class="coupe-lib">✂ à découper</div>
    @endif

@endforeach
</div>

</body>
</html>