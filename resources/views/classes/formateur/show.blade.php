@extends('layouts.master')

@section('title')
    {{ $classe->cours?->titre }} — {{ $classe->nom }}
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('classes.formateur.index') }}">Mes classes</a>
        @endslot
        @slot('title')
            {{ $classe->cours?->titre }} — {{ $classe->nom }}
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">

        {{-- ===== Onglets de la classe ===== --}}
        @include('classes.formateur._onglets', ['classe' => $classe, 'actif' => 'stagiaires'])

        {{-- ===== Stagiaires qui ont payé ===== --}}
        <div class="card border shadow-sm">
            <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h6 class="fw-semibold mb-0">Stagiaires inscrits (paiement validé)</h6>

                {{-- Fermeture : seulement si la classe a commencé et n'est pas déjà fermée --}}
                @if ($classe->peutEtreFermee())
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#modalFermer">
                        <i class="ri-lock-line me-1"></i>Fermer la classe
                    </button>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-liste">
                    <thead>
                        <tr class="table-light">
                            <th>Nom et prénom</th>
                            <th>Email</th>
                            <th>Date d'inscription</th>
                            @if ($classe->estFermee())
                                <th class="text-center">Présence</th>
                                <th class="text-center">Attestation</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inscrits as $inscription)
                            <tr>
                                <td class="fw-medium">{{ $inscription->user->name }}</td>
                                <td>{{ $inscription->user->email }}</td>
                                <td>{{ \Carbon\Carbon::parse($inscription->date_inscription)->format('d/m/Y') }}</td>
                                @if ($classe->estFermee())
                                    <td class="text-center">{{ number_format((float) $inscription->taux_presence, 0, ',', '') }} %</td>
                                    <td class="text-center">
                                        @if ($inscription->attestation_eligible)
                                            <span class="badge bg-success-subtle text-success">Oui</span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger">Non (&lt; {{ \App\Models\Classe::SEUIL_ATTESTATION }} %)</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">
                                    <i class="ri-group-line display-5 d-block mb-2"></i>
                                    Aucun stagiaire n'a encore payé cette classe.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ===== Fenêtre de confirmation : fermer la classe ===== --}}
    @if ($classe->peutEtreFermee())
        <div class="modal fade" id="modalFermer" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('classes.formateur.fermer', $classe) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Fermer la classe</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-2">Fermer <strong>{{ $classe->nom }}</strong> ?</p>
                            <p class="text-muted mb-0">Les taux de présence seront figés et les attestations calculées. Cette action est définitive.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                            <button type="submit" class="btn btn-danger">Fermer la classe</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection