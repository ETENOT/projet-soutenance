@extends('layouts.master-without-nav')

@section('title', 'Accueil')

{{-- ScrollSpy Bootstrap : l'onglet du menu suit la section visible --}}
@section('body')
<body data-bs-spy="scroll" data-bs-target="#nvMenu" data-bs-root-margin="-90px 0px -55%"
      data-bs-smooth-scroll="true" tabindex="0">
@endsection

@section('content')
@php
    $coursPopulaires->loadCount(['classes', 'chapitres']);
@endphp

<div class="nv-home">

{{-- ==================== NAVIGATION ==================== --}}
<nav class="navbar navbar-expand-lg sticky-top nv-navbar">
    <div class="container">
        <a class="navbar-brand" href="{{ url('/') }}">
            <img src="{{ asset('images/logo_neovision.png') }}" alt="NEO VISION" height="34">
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nvMenu"
                aria-controls="nvMenu" aria-expanded="false" aria-label="Ouvrir le menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="nvMenu">
            <ul class="navbar-nav nav nav-pills mx-lg-4 gap-lg-1">
                <li class="nav-item"><a class="nav-link active" href="#accueil">Accueil</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('cours.catalogue') }}">Cours</a></li>
                <li class="nav-item"><a class="nav-link" href="#calendrier">Classes</a></li>
                <li class="nav-item"><a class="nav-link" href="#parcours-entreprise">Entreprises</a></li>
                <li class="nav-item"><a class="nav-link" href="#pourquoi">À propos</a></li>
            </ul>

            {{-- Connexion / inscription --}}
            <div class="d-flex align-items-center gap-2 ms-lg-auto pb-3 pb-lg-0">
                <span class="nv-user-icon"><i class="ri-user-3-fill"></i></span>
                <div class="lh-sm">
                    <a href="{{ route('login') }}" class="fw-semibold d-block nv-user-link">Connexion</a>
                    <small><a href="{{ route('register') }}" class="text-muted">ou Inscription</a></small>
                </div>
            </div>
        </div>
    </div>
</nav>

{{-- ==================== BANNIÈRE (HERO) ==================== --}}
<header class="nv-hero pt-3 pb-5" id="accueil">
    {{-- Image de fond + voile bleu pour que le texte reste lisible.
         pt-3 / pb-5 : bannière plus basse (le bas laisse juste la place aux tuiles-images) --}}
    <picture>
        <source type="image/webp" sizes="100vw"
                srcset="{{ asset('images/accueil/accueil-banniere-960.webp') }} 960w, {{ asset('images/accueil/accueil-banniere-1600.webp') }} 1600w">
        <img src="{{ asset('images/accueil/accueil-banniere-1600.jpg') }}" sizes="100vw"
             srcset="{{ asset('images/accueil/accueil-banniere-960.jpg') }} 960w, {{ asset('images/accueil/accueil-banniere-1600.jpg') }} 1600w"
             alt="" class="nv-hero-bg" width="1600" height="1200" fetchpriority="high" decoding="async">
    </picture>
    <div class="nv-hero-voile"></div>

    <div class="container nv-hero-contenu">
        <h1 class="fw-bold mb-2">
            Développez vos compétences, construisez votre avenir
        </h1>
        <hr class="nv-underline">

        {{-- Chiffres clés (réels), en pastilles compactes --}}
        <div class="d-flex flex-wrap gap-2">
            @foreach([
                ['ri-book-open-line',   $nbCours,     'cours'],
                ['ri-folder-open-line', $nbDomaines,  'catégories'],
                ['ri-calendar-2-line',  $nbClasses,   'classes'],
                ['ri-article-line',     $nbChapitres, 'chapitres'],
            ] as [$icone, $valeur, $libelle])
                <span class="nv-hero-stat">
                    <i class="{{ $icone }}"></i>
                    <strong>{{ number_format($valeur, 0, ',', ' ') }}</strong> {{ $libelle }}
                </span>
            @endforeach
        </div>
    </div>
</header>

{{-- ==================== APERÇU DE LA PLATEFORME (tuiles-images qui chevauchent la bannière) ==================== --}}
<section class="nv-apercu mt-n4">
    <div class="container">
        <div class="row g-3">
            @foreach(['accueil-tuile-1', 'accueil-tuile-2', 'accueil-tuile-3', 'accueil-tuile-4'] as $tuile)
                <div class="col-6 col-lg-3">
                    <div class="nv-tuile">
                        <picture>
                            <source type="image/webp" srcset="{{ asset('images/accueil/' . $tuile . '.webp') }}">
                            <img src="{{ asset('images/accueil/' . $tuile . '.jpg') }}" alt="" width="640" height="427" decoding="async">
                        </picture>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ==================== PARCOURS DU PARTICULIER (juste sous la bannière) ==================== --}}
<section class="py-4" id="parcours">
    <div class="container">
        {{-- ===== Parcours du particulier : 4 étapes + le quiz, facultatif et répétable ===== --}}
        <div class="nv-parcours rounded-4 p-3 p-lg-4">
            <hr class="nv-bar">
            <h2 class="fw-bold mb-1">Votre parcours <span class="text-primary">particulier</span></h2>
            <p class="text-muted small mb-4">De la découverte du catalogue à l'accès à votre cours, en 4 étapes simples.</p>

            <div class="row g-4">
                @foreach([
                    ['ri-search-eye-line',     'Visiter le catalogue',     'Parcourez tous nos cours.'],
                    ['ri-book-open-line',      'Choisir un cours',         'Comparez les contenus, les avis et les prix.'],
                    ['ri-calendar-check-line', "S'inscrire à une classe",  'Choisissez la session qui vous convient.'],
                    ['ri-folder-open-line',    'Accéder aux contenus',     'Chapitres et ressources de votre cours.'],
                ] as [$icone, $titre, $texte])
                    <div class="col-6 col-md-4 col-lg">
                        <div class="nv-etape">
                            <span class="nv-etape-numero">{{ $loop->iteration }}</span>
                            <span class="nv-icon-circle bg-primary mb-2"><i class="{{ $icone }}"></i></span>
                            <div class="fw-semibold small mb-1">{{ $titre }}</div>
                            <small class="text-muted">{{ $texte }}</small>
                        </div>
                    </div>
                @endforeach

                {{-- Étape 5 : le quiz, en pointillés pour montrer qu'elle est facultative et répétable --}}
                <div class="col-6 col-md-4 col-lg">
                    <div class="nv-etape nv-etape-facultative">
                        <span class="nv-etape-numero">5</span>
                        <span class="nv-etape-boucle" title="À refaire autant de fois que vous le souhaitez">
                            <i class="ri-repeat-2-line"></i>
                        </span>
                        <span class="nv-icon-circle bg-danger mb-2"><i class="ri-questionnaire-line"></i></span>
                        <div class="fw-semibold small mb-1">Passer le quiz</div>
                        <small class="text-muted d-block mb-2">Testez vos connaissances.</small>
                        <span class="badge rounded-pill bg-danger-subtle text-danger">Facultatif</span>
                    </div>
                </div>
            </div>

            <p class="small text-muted text-center mt-3 mb-0">
                <i class="ri-repeat-2-line text-danger me-1"></i>
                L'étape 5 est facultative : vous pouvez la passer, la sauter ou la recommencer à tout moment de votre cours.
            </p>
        </div>
    </div>
</section>

{{-- ==================== PARCOURS DE L'ENTREPRISE : le premier réflexe est de nous contacter ==================== --}}
@php
    $telephone = config('neovision.telephone');
    $courriel = config('neovision.email');
    // Lien WhatsApp : numéro dédié s'il existe, sinon le numéro de téléphone (chiffres seulement, avec l'indicatif)
    $whatsapp = preg_replace('/\D+/', '', config('neovision.whatsapp') ?: ($telephone ?? ''));
@endphp
<section class="pb-4" id="parcours-entreprise">
    <div class="container">
        <div class="nv-parcours rounded-4 p-3 p-lg-4">
            <hr class="nv-bar">
            <h2 class="fw-bold mb-1">Votre parcours <span class="text-danger">entreprise</span></h2>
            <p class="text-muted small mb-3">Former vos équipes, de la première prise de contact à la remise des attestations.</p>

            {{-- Encart principal : une entreprise peut s'inscrire seule, mais le contact direct est plus rapide --}}
            <div class="nv-contact-band rounded-4 p-3 mb-4 d-flex flex-column flex-lg-row align-items-lg-center gap-3">
                <span class="nv-icon-circle bg-danger flex-shrink-0"><i class="ri-phone-fill"></i></span>
                <div class="flex-grow-1">
                    <div class="fw-semibold">Le plus simple : parlez-en directement avec nous</div>
                    <small class="text-muted">
                        Vous pouvez créer un compte vous-même, mais un appel est plus rapide.
                        Nous créons votre compte entreprise, inscrivons vos collaborateurs et organisons vos classes
                        selon vos besoins. Vous recevez ensuite vos accès par e-mail.
                    </small>
                </div>
                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                    @if ($telephone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $telephone) }}" class="btn btn-danger rounded-pill px-4">
                            <i class="ri-phone-line me-1 align-middle"></i>Appeler {{ $telephone }}
                        </a>
                    @endif
                    @if ($whatsapp)
                        <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-success rounded-pill px-4">
                            <i class="ri-whatsapp-line me-1 align-middle"></i>WhatsApp
                        </a>
                    @endif
                    @if ($courriel)
                        <a href="mailto:{{ $courriel }}" class="btn btn-success rounded-pill px-4">
                            <i class="ri-mail-line me-1 align-middle"></i>Nous écrire
                        </a>
                    @endif
                </div>
            </div>

            <div class="row g-4">
                @foreach([
                    ['ri-phone-line',          'Contactez-nous',               'Présentez-nous votre besoin : cours souhaités, nombre de collaborateurs, dates.'],
                    ['ri-building-2-line',     'Nous préparons votre compte',  'Nous créons votre compte entreprise et y inscrivons vos collaborateurs. Vous recevez vos accès.'],
                    ['ri-calendar-event-line', 'Votre session est organisée',  'Nous fixons avec vous les dates, le lieu et le formateur.'],
                    ['ri-line-chart-line',     'Vous suivez la progression',   'Présences, quiz et résultats de chaque collaborateur.'],
                    ['ri-award-line',          'Chacun reçoit son attestation', 'Une attestation de formation est délivrée à chaque collaborateur.'],
                ] as [$icone, $titre, $texte])
                    <div class="col-6 col-md-4 col-lg">
                        <div class="nv-etape">
                            <span class="nv-etape-numero">{{ $loop->iteration }}</span>
                            <span class="nv-icon-circle bg-danger mb-2"><i class="{{ $icone }}"></i></span>
                            <div class="fw-semibold small mb-1">{{ $titre }}</div>
                            <small class="text-muted">{{ $texte }}</small>
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="small text-muted text-center mt-3 mb-0">
                <i class="ri-map-pin-line text-danger me-1"></i>
                Formation dans nos locaux ou dans les vôtres, selon ce qui vous convient.
                Vous avez déjà reçu vos accès ? <a href="{{ route('login') }}" class="fw-semibold">Connexion</a>
            </p>
        </div>
    </div>
</section>

{{-- ==================== FORMATIONS LES MIEUX NOTÉES ==================== --}}
<section class="pb-4" id="formations">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-2 mb-3">
            <div>
                <hr class="nv-bar">
                <h2 class="fw-bold mb-1">Nos cours les mieux notés</h2>
                <p class="text-muted small mb-0">Les cours préférés de nos stagiaires, d'après leurs avis.</p>
            </div>
            <a href="{{ route('cours.catalogue') }}" class="fw-semibold small text-nowrap">
                Voir tous les cours <i class="ri-arrow-right-line ms-1"></i>
            </a>
        </div>

        <div class="row g-3">
            @forelse($coursPopulaires as $c)
                <div class="col-xl-3 col-lg-4 col-md-6">
                    {{-- Même carte que le catalogue : exactement la même taille --}}
                    @include('cours.partials.carte', ['unCours' => $c, 'index' => $loop->index])
                </div>
            @empty
                <div class="col-12">
                    <div class="alert alert-light border text-center mb-0">
                        <i class="ri-star-line fs-2 text-primary d-block mb-2"></i>
                        Les cours les mieux notés apparaîtront ici dès les premiers avis.
                    </div>
                </div>
            @endforelse
        </div>
    </div>
</section>

{{-- ==================== CALENDRIER DES CLASSES ==================== --}}
<section class="pb-4" id="calendrier">
    <div class="container">

        <div class="mb-3">
            <hr class="nv-bar">
            <h2 class="fw-bold mb-1">Les prochaines classes</h2>
            <p class="text-muted small mb-0">Cliquez sur une classe pour découvrir le cours et vous inscrire.</p>
        </div>

        <div class="row">
            <div class="col-12">
                {{-- En mode simple, deux repères maximum sont visibles par jour ; « +N » donne accès aux autres. --}}
                @include('partials.calendrier-classes', [
                    'evenements' => $evenementsCalendrier,
                    'titre' => 'Calendrier des classes',
                    'simple' => true,
                    'legende' => [
                        ['nv-cal-a-venir', 'À venir : inscriptions ouvertes'],
                        ['nv-cal-en-cours', 'En cours : inscriptions closes'],
                        ['nv-cal-terminee', 'Terminée'],
                    ],
                    'aide' => 'Chaque barre marque le premier jour d\'une classe : le nom du cours, puis celui de la classe. Passez la souris dessus pour voir les dates et le lieu, ou cliquez pour ouvrir le cours et vous inscrire.',
                ])
            </div>
        </div>
    </div>
</section>

{{-- ==================== POURQUOI CHOISIR NEO VISION ==================== --}}
<section class="pb-4" id="pourquoi">
    <div class="container">
        <div class="nv-why rounded-4 p-4">
            <div class="row align-items-center g-4">

                <div class="col-lg-8">
                    <hr class="nv-bar">
                    <h2 class="fw-bold mb-1">Pourquoi choisir <span class="text-primary">NEO VISION</span> ?</h2>
                    <p class="text-muted small mb-3">
                        Une plateforme pensée pour votre réussite, que vous soyez particulier ou entreprise.
                    </p>

                    <div class="row g-3">
                        @foreach([
                            ['ri-tools-line',         'danger',  'Cours pratiques',         'Des contenus concrets, à appliquer tout de suite.'],
                            ['ri-user-star-line',     'primary', 'Formateurs accrédités',   'Des intervenants qualifiés pour chaque domaine.'],
                            ['ri-questionnaire-line', 'danger',  'Quiz et suivi',           'Testez vos connaissances et suivez votre progression.'],
                            ['ri-building-line',      'primary', 'Dans nos locaux ou chez vous', 'Un tarif particulier ou entreprise adapté.'],
                        ] as [$icone, $couleur, $titre, $texte])
                            <div class="col-6 col-md-3 nv-why-item">
                                <span class="nv-icon-circle nv-icon-soft text-{{ $couleur }} bg-{{ $couleur }}-subtle mb-2">
                                    <i class="{{ $icone }}"></i>
                                </span>
                                <div class="fw-semibold small mb-1">{{ $titre }}</div>
                                <small class="text-muted">{{ $texte }}</small>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="nv-cta-card rounded-4 p-3 p-lg-4 text-white">
                        <i class="ri-graduation-cap-fill fs-2"></i>
                        <h5 class="fw-bold text-white mt-2">Prêt à booster votre carrière ?</h5>
                        <p class="small opacity-75">Rejoignez NEO VISION dès aujourd'hui et accédez à des cours de qualité.</p>
                        <a href="{{ route('register') }}" class="nv-cta-btn">
                            <span>Créer un compte</span>
                            <span class="nv-arrow-btn"><i class="ri-arrow-right-line"></i></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ==================== PIED DE PAGE ==================== --}}
@include('partials.footer-public')

</div>{{-- /.nv-home --}}
@endsection