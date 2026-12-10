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

            {{-- Invitation à créer un compte : c'est l'action principale de la page --}}
            <div class="border rounded-3 p-3 text-start mb-3 bg-primary-subtle bg-opacity-25">
                <h6 class="mb-2"><i class="ri-file-list-3-line me-1 align-middle"></i>Voir la correction de votre quiz</h6>
                <p class="small text-muted mb-0">
                    Créez votre compte gratuit en une minute pour voir vos bonnes et mauvaises réponses.
                    Votre adresse <strong>{{ $email }}</strong> est déjà remplie, et ce résultat sera
                    automatiquement ajouté à votre compte.
                </p>
            </div>

            <div class="d-grid gap-2">
                <a href="{{ route('register') }}" class="btn btn-success btn-lg">
                    <i class="ri-user-add-line me-1 align-middle"></i>Créer mon compte gratuit
                </a>
                <a href="{{ route('cours.show', $cours) }}" class="btn btn-link text-muted">Retour au cours</a>
            </div>
        </div>
    </div>
</div>
@endsection