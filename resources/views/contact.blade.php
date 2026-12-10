@extends('layouts.master-without-nav')

@section('title', 'Contact')

@section('body')
<body>
@endsection

@section('content')
@php
    $telephone = config('neovision.telephone');
    $courriel = config('neovision.email');
    $adresse = config('neovision.adresse');
    // Carte : lien d'intégration du .env s'il existe, sinon une recherche sur l'adresse
    $carte = config('neovision.carte_url') ?: 'https://www.google.com/maps?q=' . urlencode($adresse) . '&output=embed';
@endphp

{{-- En-tête commun : fixe en haut, hors .nv-home --}}
@include('partials.navbar-public')

<div class="nv-home">

    <section class="py-5">
        <div class="container">
            <hr class="nv-bar">
            <h1 class="fw-bold h2 mb-4">Contactez-nous</h1>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <div class="row g-5">

                {{-- ===== Formulaire (à gauche) ===== --}}
                <div class="col-lg-6">
                    <form method="POST" action="{{ route('contact.envoyer') }}" novalidate>
                        @csrf

                        {{-- Champ piège anti-robots : doit rester vide --}}
                        <div class="d-none" aria-hidden="true">
                            <input type="text" name="site" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="nom" class="form-label">Votre nom <span class="text-muted">(obligatoire)</span></label>
                            <input type="text" name="nom" id="nom" value="{{ old('nom') }}"
                                   class="form-control @error('nom') is-invalid @enderror" required>
                            @error('nom') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Votre e-mail <span class="text-muted">(obligatoire)</span></label>
                            <input type="email" name="email" id="email" value="{{ old('email') }}" placeholder="e.g. john@gmail.com"
                                   class="form-control @error('email') is-invalid @enderror" required>
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="telephone" class="form-label">Votre numéro de téléphone</label>
                            <input type="tel" name="telephone" id="telephone" value="{{ old('telephone') }}"
                                   class="form-control @error('telephone') is-invalid @enderror">
                            @error('telephone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="objet" class="form-label">Objet</label>
                            <input type="text" name="objet" id="objet" value="{{ old('objet') }}"
                                   class="form-control @error('objet') is-invalid @enderror">
                            @error('objet') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-4">
                            <label for="message" class="form-label">Votre message <span class="text-muted">(obligatoire)</span></label>
                            <textarea name="message" id="message" rows="6"
                                      class="form-control @error('message') is-invalid @enderror" required>{{ old('message') }}</textarea>
                            @error('message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <button type="submit" class="btn btn-danger px-4">
                            <i class="ri-send-plane-line me-1 align-middle"></i>Envoyer
                        </button>
                    </form>
                </div>

                {{-- ===== Carte + locaux (à droite) ===== --}}
                <div class="col-lg-6">
                    <div class="ratio ratio-16x9 rounded-3 overflow-hidden border mb-4">
                        <iframe src="{{ $carte }}" title="Carte : nos locaux" loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                    </div>

                    <div class="card border shadow-sm">
                        <div class="card-header bg-transparent">
                            <h2 class="h6 fw-semibold mb-0">Nos locaux</h2>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 align-items-center">
                                <div class="col-sm-5">
                                    <img src="{{ asset(\App\Models\Classe::IMAGE_LIEU_PAR_DEFAUT) }}" alt="Nos locaux"
                                         class="img-fluid rounded-3 w-100 object-fit-cover">
                                </div>
                                <div class="col-sm-7">
                                    <h3 class="h5 fw-bold mb-2">GABON</h3>
                                    @if ($telephone)
                                        <p class="mb-1">
                                            <i class="ri-phone-line text-danger me-1"></i>
                                            <a href="tel:{{ preg_replace('/\s+/', '', $telephone) }}" class="fw-semibold">{{ $telephone }}</a>
                                        </p>
                                    @endif
                                    @if ($adresse)
                                        <p class="mb-1 text-muted"><i class="ri-map-pin-line text-danger me-1"></i>{{ $adresse }}</p>
                                    @endif
                                    @if ($courriel)
                                        <p class="mb-0">
                                            <i class="ri-mail-line text-danger me-1"></i>
                                            <a href="mailto:{{ $courriel }}">{{ $courriel }}</a>
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('partials.footer-public')
</div>
@endsection