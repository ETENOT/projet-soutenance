@extends('layouts.master')

@section('title')
    Correction du quiz — {{ $stagiaire->name }}
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('quiz.formateur.index', $classe) }}">Résultats au quiz — {{ $classe->cours?->titre }} — {{ $classe->nom }}</a>
        @endslot
        @slot('title')
            Correction
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">
        @include('classes.formateur._onglets', ['classe' => $classe, 'actif' => 'quiz'])

        {{-- ===== Correction : bonne réponse en vert, réponse fausse du stagiaire en rouge ===== --}}
        <div class="card border shadow-sm">
            <div class="card-body">
                @foreach ($reponses as $reponse)
                    <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                        <p class="fw-semibold mb-2">{{ $loop->iteration }}. {{ $reponse->question->enonce }}</p>

                        @foreach ($reponse->question->options as $option)
                            @if ($option->est_correct)
                                <div class="text-success fw-semibold">
                                    <i class="ri-checkbox-circle-fill me-1 align-middle"></i>{{ $option->libelle }}
                                </div>
                            @elseif ($reponse->option_id === $option->id)
                                <div class="text-danger fw-semibold">
                                    <i class="ri-close-circle-fill me-1 align-middle"></i>{{ $option->libelle }}
                                </div>
                            @else
                                <div class="text-muted ps-4">{{ $option->libelle }}</div>
                            @endif
                        @endforeach

                        @if ($reponse->option_id === null)
                            <small class="text-danger">Question sans réponse</small>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <a href="{{ route('quiz.formateur.index', $classe) }}" class="btn btn-outline-secondary mt-3">
            <i class="ri-arrow-left-line me-1"></i>Retour aux résultats
        </a>
    </div>
@endsection