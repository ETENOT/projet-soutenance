@extends('layouts.master')

@section('title')
    Mes cours
@endsection

@inject('paiements', 'App\Services\PaiementService')

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('cours.mes') }}">Cours</a>
        @endslot
        @slot('title')
            Statut de mes paiements
        @endslot
    @endcomponent

    @php
        $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' fcfa';
    @endphp

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="table-light">
                        <th>Formation</th>
                        <th class="d-none d-md-table-cell text-nowrap">Prix</th>
                        <th class="d-none d-md-table-cell text-nowrap">Reste à payer</th>
                        <th class="d-none d-sm-table-cell">Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($inscriptions as $inscription)
                        @php
                            $paiement = $inscription->paiement;
                            $prix = $paiement ? $paiement->montant_total : $paiements->montantDe($inscription);
                            $reste = $paiement ? $paiement->reste_a_payer : $prix;
                        @endphp
                        <tr>
                            <td>
                                <span class="fw-semibold d-block">{{ $inscription->classe->cours->titre }}</span>
                                <small class="text-muted d-block">
                                    {{ $inscription->classe->nom }} · du {{ $inscription->classe->date_debut->format('d/m/Y') }}
                                    au {{ $inscription->classe->date_fin->format('d/m/Y') }}
                                </small>
                                {{-- Petit écran : statut et reste sous le titre --}}
                                <small class="d-block d-md-none mt-1">
                                    <span class="d-sm-none">@include('paiements._statut-badge', ['inscription' => $inscription, 'sansReste' => true])</span>
                                    @if($reste > 0)
                                        <span class="text-danger text-nowrap d-block">Reste : {{ $fcfa($reste) }}</span>
                                    @endif
                                </small>
                            </td>
                            <td class="d-none d-md-table-cell text-nowrap">{{ $fcfa($prix) }}</td>
                            <td class="d-none d-md-table-cell text-nowrap {{ $reste > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">
                                {{ $reste > 0 ? $fcfa($reste) : '—' }}
                            </td>
                            <td class="d-none d-sm-table-cell">
                                @include('paiements._statut-badge', ['inscription' => $inscription, 'sansReste' => true])
                            </td>
                            <td>
                                <div class="d-flex justify-content-end align-items-center gap-1">
                                    @if($inscription->estPartielle())
                                        <button type="button" class="btn btn-success btn-sm text-nowrap btn-reste"
                                                data-bs-toggle="modal" data-bs-target="#modalReste"
                                                data-id="{{ $inscription->id }}"
                                                data-action="{{ route('paiements.payer.reste', $inscription) }}"
                                                data-cours="{{ $inscription->classe->cours->titre }}"
                                                data-reste="{{ $fcfa($reste) }}">
                                            Payer le reste
                                        </button>
                                    @endif

                                    @unless($paiement)
                                        <a href="{{ route('paiements.create', $inscription) }}" class="btn btn-success btn-sm text-nowrap">
                                            Payer en ligne
                                        </a>
                                    @endunless

                                    @if($paiement)
                                        <a href="{{ route('paiements.recu', $paiement) }}" target="_blank"
                                           class="btn btn-soft-primary btn-sm" title="Reçu" aria-label="Reçu">
                                            <i class="ri-file-text-line"></i>
                                        </a>
                                    @endif

                                    <a href="{{ route('cours.show', $inscription->classe->cours) }}"
                                       class="btn btn-soft-info btn-sm" title="Voir le cours" aria-label="Voir le cours">
                                        <i class="ri-eye-line"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Vous n’êtes inscrit à aucun cours pour le moment.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
                @if($inscriptions->hasPages())
            <div class="card-footer">
                {{ $inscriptions->links('pagination::bootstrap-4') }}
            </div>
        @endif
    </div>

    {{-- Fenêtre « Payer le reste » : la somme est affichée, pas modifiable --}}
    <div class="modal fade" id="modalReste" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="formReste" method="POST" action="#">
                    @csrf
                    <input type="hidden" name="inscription_reste" id="resteId">

                    <div class="modal-header">
                        <h5 class="modal-title">Payer le reste</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-1" id="resteCours"></p>
                        <p class="mb-3">Montant à payer : <strong class="fs-16" id="resteMontant"></strong></p>

                        @include('paiements._numero-mobile')
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-success" id="resteValider">Payer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const fenetre = document.getElementById('modalReste');
            const valider = document.getElementById('resteValider');

            // Ouverture : on remplit la fenêtre avec les données du bouton cliqué
            fenetre.addEventListener('show.bs.modal', function (e) {
                const d = e.relatedTarget.dataset;
                document.getElementById('formReste').action = d.action;
                document.getElementById('resteId').value = d.id;
                document.getElementById('resteCours').textContent = d.cours;
                document.getElementById('resteMontant').textContent = d.reste;
                valider.disabled = false;
            });

            // Évite d'envoyer deux fois la demande
            document.getElementById('formReste').addEventListener('submit', function () {
                valider.disabled = true;
            });

            // Numéro refusé : on rouvre la fenêtre
            @if($errors->has('numero_mobile') && old('inscription_reste'))
                document.querySelector('.btn-reste[data-id="' + @json((int) old('inscription_reste')) + '"]')?.click();
            @endif
        });
    </script>
@endsection