@extends('layouts.master')

@section('title')
    Quiz des stagiaires
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            Espace formateur
        @endslot
        @slot('title')
            Quiz des stagiaires
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">
        <div class="card border shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-liste">
                    <thead>
                        <tr class="table-light">
                            <th>Cours</th>
                            <th>Classe</th>
                            <th>Période</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($classes as $classe)
                            <tr>
                                <td class="fw-semibold cellule-tronquee-fixe" title="{{ $classe->cours->titre ?? '' }}">{{ $classe->cours->titre ?? '—' }}</td>
                                <td class="fw-medium cellule-tronquee-fixe" title="{{ $classe->nom }}">{{ $classe->nom }}</td>
                                <td>{{ $classe->date_debut->format('d/m/Y') }} <i class="ri-arrow-right-line text-muted mx-1"></i> {{ $classe->date_fin->format('d/m/Y') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('quiz.formateur.index', $classe) }}" class="btn btn-sm btn-soft-primary" title="Voir les résultats">
                                        <i class="ri-file-list-3-line"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">
                                    <i class="ri-group-line display-5 d-block mb-2"></i>
                                    Aucune classe ne vous est affectée pour l'instant.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection