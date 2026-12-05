{{--
    Badge du statut de paiement d'une inscription : Payé / Paiement partiel / En attente.
    Pour un paiement partiel, le reste à payer est affiché sous le badge (sauf $sansReste = true).

    Variables : $inscription (avec sa relation "paiement" chargée), $sansReste (facultatif),
                $avecRemise (facultatif) : affiche aussi le pourcentage de remise de l'inscription,
                à droite du reste à payer (paiement partiel) ou à droite du badge (sinon), sur la même ligne.
--}}
@php
    $statutPaiement = $inscription->statutPaiement();
    $afficherReste = $statutPaiement === 'partiel' && ! ($sansReste ?? false);
@endphp

{{-- Pourcentage de remise (motif au survol) --}}
@php
    $badgeRemise = ($avecRemise ?? false) && $inscription->remise_pourcentage
        ? '<span class="badge bg-warning-subtle text-warning ms-1" title="Remise'
            . e($inscription->remise_motif ? ' : ' . $inscription->remise_motif : '') . '">-'
            . (int) $inscription->remise_pourcentage . ' %</span>'
        : '';
@endphp

@if ($statutPaiement === 'paye')
    <span class="badge bg-success-subtle text-success">Payé</span>{!! $badgeRemise !!}
@elseif ($statutPaiement === 'partiel')
    <span class="badge bg-info-subtle text-info">Paiement partiel</span>@unless ($afficherReste){!! $badgeRemise !!}@endunless
    @if ($afficherReste)
        {{-- Reste à payer et remise sur la même ligne horizontale --}}
        <small class="d-flex align-items-center text-muted text-nowrap">
            Reste : {{ number_format($inscription->paiement->reste_a_payer, 0, ',', ' ') }} fcfa{!! $badgeRemise !!}
        </small>
    @endif
@else
    <span class="badge bg-warning-subtle text-warning">En attente</span>{!! $badgeRemise !!}
@endif
