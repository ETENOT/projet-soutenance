@extends(Auth::check() ? 'layouts.master' : 'layouts.master-without-nav')

@section('title')
    Quiz — {{ $cours->titre }}
@endsection

@section('content')
{{-- Notifications (erreur « e-mail déjà utilisé », etc.) : la page est réservée aux visiteurs --}}
@guest
    @include('layouts.notifications-publiques')
@endguest

<div class="container py-5 nv-quiz-container-520">
    <a href="{{ route('cours.show', $cours) }}" class="text-black-50 text-decoration-none fw-medium">
        <i class="ri-arrow-left-line align-middle me-1"></i>Retour au cours
    </a>

    <div class="card mt-3 shadow-sm">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <span class="avatar-md d-inline-block mb-3">
                    <span class="avatar-title rounded-circle bg-primary-subtle text-primary fs-2"><i class="ri-questionnaire-line"></i></span>
                </span>
                <h4 class="mb-1">Testez vos connaissances</h4>
                <p class="text-muted mb-0">{{ $cours->titre }}</p>
            </div>

            {{-- Ce qui attend le visiteur, avant qu'il se lance --}}
            <ul class="list-unstyled small mb-4">
                @if ($nbQuestions > 0)
                    <li class="mb-2"><i class="ri-checkbox-circle-line text-success me-2 align-middle"></i>{{ $nbQuestions }} questions à choix multiples</li>
                @else
                    <li class="mb-2"><i class="ri-checkbox-circle-line text-success me-2 align-middle"></i>Des questions à choix multiples</li>
                @endif
                <li class="mb-2"><i class="ri-time-line text-success me-2 align-middle"></i>{{ $dureeMinutes }} minutes au maximum</li>
                <li><i class="ri-medal-line text-success me-2 align-middle"></i>Votre note s'affiche dès la fin du quiz</li>
            </ul>

            <form method="POST" action="{{ route('quiz.visiteur.email.store', $cours) }}">
                @csrf
                <div class="mb-3">
                    <label for="email" class="form-label">Votre adresse e-mail <span class="text-danger">*</span></label>
                    {{-- Le message d'erreur s'affiche en notification ; le champ passe seulement en rouge --}}
                    <input type="email" name="email" id="email"
                           class="form-control @error('email') is-invalid @enderror"
                           value="{{ old('email', session('visiteur_email')) }}"
                           placeholder="exemple@email.com" required autofocus>
                    <div class="form-text">Elle sert à enregistrer votre résultat : pas besoin de créer un compte pour passer le quiz.</div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Commencer le quiz</button>
            </form>

            <p class="text-center text-muted small mt-3 mb-0">
                Vous avez déjà un compte ? <a href="{{ route('login') }}">Connectez-vous</a>
            </p>
        </div>
    </div>
</div>
@endsection