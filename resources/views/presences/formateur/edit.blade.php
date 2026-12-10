@extends('layouts.master')

@section('title')
    Feuille de présence — {{ $classe->cours?->titre }} — {{ $classe->nom }}
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('classes.formateur.show', $classe) }}">{{ $classe->cours?->titre }} — {{ $classe->nom }}</a>
        @endslot
        @slot('title')
            Feuille de présence
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">
         @include('classes.formateur._onglets', ['classe' => $classe, 'actif' => 'presence'])

        @if ($classe->estFermee())
            <div class="alert alert-secondary py-2">
                <i class="ri-lock-line me-1"></i>Classe fermée : la feuille de présence est en lecture seule.
            </div>
        @endif

        {{-- ===== Outils ===== --}}
        <div class="mb-3">
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalJours">
                <i class="ri-calendar-close-line me-1"></i>Jours non comptabilisés
            </button>
        </div>

        <div class="row g-3">

            {{-- ===== Feuille du jour choisi ===== --}}
            <div class="col-lg-6">
                <div class="card border shadow-sm h-100 mb-0">
                    <div class="card-header bg-transparent">
                        <h6 class="fw-semibold mb-0">Présences du jour</h6>
                    </div>
                    <div class="card-body">
                        @if (! $jour)
                            <p class="text-muted mb-0">
                                Aucune séance à renseigner pour l'instant (la classe n'a pas encore commencé).
                            </p>
                        @else
                            {{-- Choix du jour : un simple GET qui recharge la page avec ?date=... --}}
                            <form method="GET" action="{{ route('presences.formateur.edit', $classe) }}" class="mb-3">
                                <label for="date" class="form-label">Jour de formation</label>
                                <select name="date" id="date" class="form-select" onchange="this.form.submit()">
                                    @foreach ($jours as $j)
                                        <option value="{{ $j->toDateString() }}" @selected($j->isSameDay($jour))>
                                            {{ $j->translatedFormat('l d/m/Y') }}@if (in_array($j->toDateString(), $joursExclus, true)) — non comptabilisé @endif
                                        </option>
                                    @endforeach
                                </select>
                            </form>

                            @if ($jourExclu)
                                <p class="text-warning small">
                                    <i class="ri-information-line me-1"></i>Ce jour est <strong>non comptabilisé</strong> : il n'entre pas dans le taux de présence.
                                    Retirez-le de la liste « Jours non comptabilisés » pour remplir sa feuille.
                                </p>
                            @endif

                            {{-- Enregistrement : PUT vers PresenceController::update --}}
                            <form method="POST" action="{{ route('presences.formateur.update', $classe) }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="date_seance" value="{{ $jour->toDateString() }}">

                                @forelse ($inscrits as $inscription)
                                    <div class="form-check form-switch mb-2">
                                        {{-- present[] : les cases cochées arrivent dans le tableau, les autres = absents --}}
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               name="present[]" value="{{ $inscription->user_id }}"
                                               id="p{{ $inscription->user_id }}"
                                               @checked(in_array($inscription->user_id, $presentsCeJour))
                                               @disabled($classe->estFermee() || $jourExclu)>
                                        <label class="form-check-label" for="p{{ $inscription->user_id }}">
                                            {{ $inscription->user->name }}
                                        </label>
                                    </div>
                                @empty
                                    <p class="text-muted">Aucun stagiaire payé dans cette classe.</p>
                                @endforelse

                                @if (! $classe->estFermee() && ! $jourExclu && $inscrits->count())
                                    <button type="submit" class="btn btn-primary mt-3">
                                        <i class="ri-save-line me-1"></i>Enregistrer la feuille
                                    </button>
                                @endif
                            </form>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ===== Récapitulatif des taux ===== --}}
            <div class="col-lg-6">
                <div class="card border shadow-sm h-100 mb-0">
                    <div class="card-header bg-transparent">
                        <h6 class="fw-semibold mb-0">Récapitulatif ({{ $totalJours }} jours comptabilisés)</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 table-liste">
                            <thead>
                                <tr class="table-light">
                                    <th>Stagiaire</th>
                                    <th class="text-center">Jours présents</th>
                                    <th class="text-center">Taux</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($inscrits as $inscription)
                                    @php
                                        // Taux calculé par le modèle (jours présents / jours de formation)
                                        $nb = (int) ($totauxPresence[$inscription->user_id] ?? 0);
                                        $taux = $classe->tauxPresence($nb);
                                        $couleur = $taux < \App\Models\Classe::SEUIL_ATTESTATION ? 'danger' : 'success';
                                    @endphp
                                    <tr>
                                        <td>{{ $inscription->user->name }}</td>
                                        <td class="text-center">{{ $nb }} / {{ $totalJours }}</td>
                                        <td class="text-center">
                                            {{-- Rouge sous le seuil d'attestation (Classe::SEUIL_ATTESTATION) --}}
                                            <span class="badge bg-{{ $couleur }}-subtle text-{{ $couleur }}">{{ number_format($taux, 0, ',', '') }} %</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-4">Aucun stagiaire payé.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-transparent">
                        <small class="text-muted">
                            Un jour non renseigné compte comme une absence. Un jour « non comptabilisé » ne compte pas du tout.
                            À la fermeture, un stagiaire sous {{ \App\Models\Classe::SEUIL_ATTESTATION }} % de présence ne reçoit pas d'attestation.
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Fenêtre : jours non comptabilisés ===== --}}
    <div class="modal fade" id="modalJours" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('presences.formateur.jours-exclus', $classe) }}">
                    @csrf
                    @method('PUT')
                    {{-- Pour revenir sur le même jour de la feuille après l'enregistrement --}}
                    @if ($jour)
                        <input type="hidden" name="date" value="{{ $jour->toDateString() }}">
                    @endif

                    <div class="modal-header">
                        <h5 class="modal-title">Jours non comptabilisés</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        @include('classes.jours_exclus', [
                            'joursExclus' => $joursExclus,
                            'min' => $classe->date_debut->toDateString(),   // bornes fixes : la classe est déjà créée
                            'max' => $classe->date_fin->toDateString(),
                            'verrouille' => $classe->estFermee(),
                        ])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ $classe->estFermee() ? 'Fermer' : 'Annuler' }}</button>
                        @unless ($classe->estFermee())
                            <button type="submit" class="btn btn-primary">
                                <i class="ri-save-line me-1"></i>Enregistrer les jours
                            </button>
                        @endunless
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection