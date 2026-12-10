@extends('layouts.master')

@section('title')
    Résultats au quiz — {{ $classe->cours?->titre }} — {{ $classe->nom }}
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('classes.formateur.show', $classe) }}">{{ $classe->cours?->titre }} — {{ $classe->nom }}</a>
        @endslot
        @slot('title')
            Résultats au quiz
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">
        @include('classes.formateur._onglets', ['classe' => $classe, 'actif' => 'quiz'])
        <p class="text-muted small mb-3">
            Quiz « {{ $cours->titre }} » terminés par vos stagiaires payés entre le
            {{ $classe->date_debut->format('d/m/Y') }} et le {{ $classe->date_fin->format('d/m/Y') }}.
        </p>

        <div class="card border shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-liste">
                    <thead>
                        <tr class="table-light">
                            <th>Stagiaire</th>
                            <th>Email</th>
                            <th>Date du quiz</th>
                            <th class="text-center">Note</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tentatives as $quiz)
                            @php
                                $resultat = $quiz->resultats->first();
                                $reussi = $resultat && $quiz->bareme > 0 && ($resultat->score / $quiz->bareme) >= 0.5;
                            @endphp
                            <tr>
                                <td class="fw-medium">{{ $quiz->user->name }}</td>
                                <td>{{ $quiz->user->email }}</td>
                                <td>{{ $quiz->debutLocal()->format('d/m/Y') }}</td>
                                <td class="text-center">
                                    <span class="badge bg-{{ $reussi ? 'success' : 'danger' }}-subtle text-{{ $reussi ? 'success' : 'danger' }}">
                                        {{ rtrim(rtrim(number_format($resultat->score, 2, ',', ''), '0'), ',') }} / {{ $quiz->bareme }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('quiz.formateur.correction', [$classe, $resultat]) }}"
                                       class="btn btn-sm btn-soft-primary" title="Voir la correction">
                                        <i class="ri-eye-line"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-5">
                                    <i class="ri-file-list-3-line display-5 d-block mb-2"></i>
                                    Aucun résultat de quiz pour cette classe pendant sa période.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection