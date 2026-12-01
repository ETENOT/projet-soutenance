{{--
    Carte de cours (catalogue ET page d'accueil : un seul modèle pour qu'elles restent identiques).
    Paramètres : $unCours (avec chapitres_count, classes_count, avis_count, avis_avg_note),
                 $index (entier, sert à choisir l'icône de secours quand le cours n'a pas d'image)
--}}
@php
    $role = Auth::user()?->role?->nom;

    // Icônes de secours : utilisées en rotation quand le cours n'a pas d'image
    $icones = [
        'ri-computer-line',
        'ri-code-s-slash-line',
        'ri-briefcase-4-line',
        'ri-calculator-line',
        'ri-book-open-line',
    ];

        // Promotion en cours : pourcentage (0 = aucune) et tarif affiché selon le rôle du visiteur
    $promo = $unCours->promoPourcentage();
    $tarif = $role === 'entreprise' ? 'entreprise' : 'particulier';
    $icon = $icones[($index ?? 0) % count($icones)];
    $nomCategorie = $unCours->categorie?->nom;
    $categorie = strtolower((string) $nomCategorie);

    // Icône selon la catégorie
    if (str_contains($categorie, 'excel')) {
        $icon = 'ri-file-excel-2-line';
    } elseif (str_contains($categorie, 'word')) {
        $icon = 'ri-file-word-2-line';
    } elseif (str_contains($categorie, 'powerpoint')) {
        $icon = 'ri-file-ppt-2-line';
    } elseif (str_contains($categorie, 'web') || str_contains($categorie, 'développement') || str_contains($categorie, 'informatique')) {
        $icon = 'ri-code-s-slash-line';
    } elseif (str_contains($categorie, 'gestion')) {
        $icon = 'ri-briefcase-4-line';
    }
@endphp

<div class="card card-animate h-100 overflow-hidden border shadow-sm mb-0">

    {{-- Badge de promotion : coin supérieur droit de la carte, au-dessus de l'image (la carte est en position relative) --}}
    @if($promo > 0)
        <span class="badge bg-danger fs-12 fw-bold shadow position-absolute top-0 end-0 m-2"
              style="z-index: 3;"
              title="Promotion{{ $unCours->promo_fin ? ' jusqu\'au ' . $unCours->promo_fin->format('d/m/Y') : '' }}">
            -{{ $promo }} %
        </span>
    @endif

    {{-- Bandeau d'image : image du cours ou icône de secours --}}
    @if(!empty($unCours->image))
        <div class="ratio ratio-16x9 bg-primary-subtle">
            <img src="{{ asset('storage/' . $unCours->image) }}" alt="{{ $unCours->titre }}" class="w-100 h-100 object-fit-cover">
        </div>
    @else
        <div class="ratio ratio-16x9 bg-primary-subtle">
            <div class="d-flex align-items-center justify-content-center">
                <span class="avatar-title rounded-3 bg-white text-primary fs-2 shadow-sm nv-cours-icone">
                    <i class="{{ $icon }}"></i>
                </span>
            </div>
        </div>
    @endif

    <div class="card-body p-3 d-flex flex-column">
        @if($nomCategorie)
            <span class="badge bg-primary-subtle text-primary text-uppercase align-self-start mb-2">
                {{ $nomCategorie }}
            </span>
        @endif

        {{-- Titre et description sur une seule ligne : toutes les cartes ont exactement la même taille --}}
        <h6 class="fw-bold mb-1 text-truncate" title="{{ $unCours->titre }}">{{ $unCours->titre }}</h6>

        {{-- Note moyenne des avis --}}
        <div class="d-flex align-items-center gap-1 small mb-2">
            @if($unCours->avis_count > 0)
                @include('cours.partials.etoiles', ['note' => $unCours->avis_avg_note])
                <span class="fw-semibold">{{ number_format($unCours->avis_avg_note, 1, ',', '') }}</span>
                <span class="text-muted">({{ $unCours->avis_count }} avis)</span>
            @else
                {{-- Étoiles vides : la ligne garde la même hauteur qu'une carte déjà notée --}}
                @include('cours.partials.etoiles', ['note' => 0])
                <span class="text-muted">Pas encore noté</span>
            @endif
        </div>

        {{-- Informations --}}
        <div class="d-flex gap-3 text-muted small border-top py-2 mt-2">
            <span><i class="ri-book-open-line me-1"></i>{{ $unCours->chapitres_count }} chapitre(s)</span>
            <span><i class="ri-calendar-2-line me-1"></i>{{ $unCours->classes_count }} classe(s)</span>
        </div>

        {{-- Prix + bouton --}}
        <div class="d-flex justify-content-between align-items-center gap-2 mt-auto">
            <div class="lh-sm">
                <small class="text-muted d-block">À partir de</small>
                <span class="fw-bold text-danger">
                    {{-- Promotion : prix d'origine barré, puis prix à payer --}}
                    @if($promo > 0)
                        <span class="text-muted fw-normal text-decoration-line-through small me-1">{{ number_format($unCours->prixCatalogue($tarif), 0, ',', ' ') }}</span>
                    @endif
                    {{ number_format($unCours->prixAvecPromo($tarif), 0, ',', ' ') }} FCFA
                </span>
            </div>
            <a href="{{ route('cours.show', $unCours) }}" class="btn btn-primary btn-sm fw-semibold text-nowrap">
                Découvrir <i class="ri-arrow-right-line ms-1"></i>
            </a>
        </div>
    </div>
</div>