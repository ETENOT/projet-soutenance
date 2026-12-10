{{-- Onglets de l'espace d'une classe (formateur), affichés en haut de chaque page de la classe.
     $classe : la classe ; $actif : stagiaires | presence | quiz | forum | avis | supports
     Style : onglet actif en bleu plein (btn-primary), les autres en bleu clair (btn-soft-primary). --}}
@php
    $onglets = [
        'stagiaires' => ['Stagiaires', 'ri-group-line', route('classes.formateur.show', $classe)],
        'presence'   => ['Feuille de présence', 'ri-checkbox-circle-line', route('presences.formateur.edit', $classe)],
        'quiz'       => ['Résultats au quiz', 'ri-file-list-3-line', route('quiz.formateur.index', $classe)],
        'forum'      => ['Forum', 'ri-chat-3-line', route('forum.show', $classe)],
        'avis'       => ['Avis', 'ri-user-star-line', route('avis_formateurs.formateur.index', ['classe' => $classe->id])],
        // Les supports sont rattachés au cours : on garde la classe en paramètre pour retrouver les onglets
        'supports'   => ['Supports de cours', 'ri-folder-upload-line', route('cours.resources.formateur.index', [$classe->cours_id, 'classe' => $classe->id])],
    ];
@endphp

<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Sections de la classe">
    @foreach ($onglets as $cle => [$libelle, $icone, $url])
        <a href="{{ $url }}" class="btn {{ $actif === $cle ? 'btn-primary' : 'btn-soft-primary' }}"
           @if ($actif === $cle) aria-current="page" @endif>
            <i class="{{ $icone }} me-1 align-middle"></i>{{ $libelle }}
        </a>
    @endforeach
</nav>