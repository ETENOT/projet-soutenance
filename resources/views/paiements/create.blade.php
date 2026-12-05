@extends('layouts.master')

@section('title')
    Paiement
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            Cours
        @endslot
        @slot('title')
            Paiement en ligne
        @endslot
    @endcomponent

    <div class="row justify-content-center">
        <div class="col-lg-8">

            {{-- Récapitulatif --}}
            <div class="card">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-1">{{ $inscription->classe->cours->titre }}</h5>
                        <span class="text-muted">
                            {{ $inscription->classe->nom }} · du {{ $inscription->classe->date_debut->format('d/m/Y') }}
                            au {{ $inscription->classe->date_fin->format('d/m/Y') }}
                            @include('partials.horaires-classe', ['classe' => $inscription->classe])
                        </span>
                    </div>
                    <div class="text-end">
                        <h3 class="text-primary mb-0">{{ number_format($montant, 0, ',', ' ') }} fcfa</h3>

                        {{-- Rappel des réductions incluses dans le prix ci-dessus :
                             promotion figée à l'inscription, puis remise accordée par l'admin --}}
                        @if ($inscription->promo_pourcentage)
                            <small class="d-block text-danger fw-semibold">
                                <i class="ri-price-tag-3-line me-1"></i>Promotion de {{ $inscription->promo_pourcentage }} % appliquée
                            </small>
                        @endif
                        @if ($inscription->remise_pourcentage && ! $inscription->via_entreprise_id)
                            <small class="d-block text-success fw-semibold"
                                   @if ($inscription->remise_motif) title="{{ $inscription->remise_motif }}" @endif>
                                <i class="ri-percent-line me-1"></i>Remise de {{ $inscription->remise_pourcentage }} % appliquée
                            </small>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Moyens de paiement --}}
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Choisissez votre moyen de paiement</h5>
                </div>
                <div class="card-body">
                    @include('paiements._moyens-paiement', [
                        'action' => route('paiements.payer', $inscription),
                    ])
                </div>
            </div>

            <a href="{{ route('cours.mes') }}" class="btn btn-soft-secondary">Annuler</a>
        </div>
    </div>
@endsection