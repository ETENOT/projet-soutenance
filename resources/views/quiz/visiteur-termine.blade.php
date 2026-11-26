@extends(Auth::check() ? 'layouts.master' : 'layouts.master-without-nav')

@section('title')
    Quiz terminé
@endsection

@section('content')
<div class="container py-5 nv-quiz-container-560">
    <div class="card shadow-sm">
        <div class="card-body p-4 text-center">

            {{-- Vert si la note atteint la moyenne, rouge sinon --}}
            <span class="avatar-lg d-inline-block mb-3">
                <span class="avatar-title rounded-circle fs-1 {{ $reussi ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                    <i class="{{ $reussi ? 'ri-trophy-line' : 'ri-book-open-line' }}"></i>
                </span>
            </span>

            <h4 class="mb-1">Quiz terminé</h4>
            <p class="text-muted mb-3">{{ $cours->titre }}</p>

            <p class="display-6 fw-bold mb-1 {{ $reussi ? 'text-success' : 'text-danger' }}">
                {{ $score }} / {{ $bareme }}
            </p>
            <p class="mb-4">
                @if ($reussi)
                    Bravo, vous avez atteint la moyenne.
                @else
                    Vous n'avez pas atteint la moyenne : une formation vous aiderait à progresser.
                @endif
            </p>

            <div class="alert alert-light border text-start small mb-4">
                <i class="ri-lock-line me-1 align-middle"></i>
                La correction détaillée (vos bonnes et mauvaises réponses) est réservée aux comptes inscrits.
                Votre résultat est enregistré avec l'adresse <strong>{{ $email }}</strong>.
            </div>

            <div class="d-grid gap-2">
                <a href="{{ route('register') }}" class="btn btn-success">Créer mon compte pour voir la correction</a>
                <a href="{{ route('cours.show', $cours) }}" class="btn btn-outline-secondary">Retour au cours</a>
            </div>
        </div>
    </div>
</div>
@endsection