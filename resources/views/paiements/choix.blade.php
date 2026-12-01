@extends('layouts.master')

@section('title')
    Choix du paiement
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            Cours
        @endslot
        @slot('title')
            Choix du mode de paiement
        @endslot
    @endcomponent

    <div class="row justify-content-center">
        <div class="col-lg-8">

            {{-- Récapitulatif --}}
            <div class="card">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-1">{{ $classe->cours->titre }}</h5>
                        <span class="text-muted">
                            {{ $classe->nom }} · du {{ $classe->date_debut->format('d/m/Y') }}
                            au {{ $classe->date_fin->format('d/m/Y') }}
                        </span>
                    </div>
                    <h3 class="text-primary mb-0">{{ number_format($montant, 0, ',', ' ') }} fcfa</h3>
                    
                    {{-- Rappel de la promotion appliquée au prix ci-dessus --}}
                @if($classe->cours->promoPourcentage() > 0)
                    <small class="text-danger fw-semibold">
                        <i class="ri-price-tag-3-line me-1"></i>Promotion de {{ $classe->cours->promoPourcentage() }} % appliquée
                    </small>
                @endif
                </div>
            </div>

            {{-- Moyens de paiement --}}
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Choisissez votre moyen de paiement</h5>
                </div>
                <div class="card-body">
                    @include('paiements._moyens-paiement', [
                        'action' => route('paiements.payer.classe', $classe),
                        'actionEspeces' => route('paiements.especes', $classe),
                    ])
                </div>
            </div>

            <a href="{{ route('cours.show', $classe->cours) }}" class="btn btn-soft-secondary">Annuler</a>
        </div>
    </div>
@endsection