{{-- Liens vers les réseaux sociaux de NEO VISION (définis dans config/neovision.php).
     Paramètres (tous facultatifs) :
       $groupe  : 'entreprise' (pages du groupe NEO VISION, par défaut) ou 'formation' (pages de la formation NéoVision)
       $classes : classes Bootstrap/Velzon du bouton rond (par défaut : bleu doux)
     Un réseau dont le lien est vide n'est pas affiché ; si aucun lien n'est renseigné, rien n'est affiché. --}}
@php
    $groupe = $groupe ?? 'entreprise';
    $classes = $classes ?? 'btn-soft-primary';
    $reseaux = collect(config('neovision.reseaux.' . $groupe, []))->filter(fn ($r) => filled($r['url']));
@endphp

@if ($reseaux->isNotEmpty())
    <div class="d-inline-flex flex-wrap gap-2">
        @foreach ($reseaux as $reseau)
            {{-- rel="noopener" : la page ouverte ne peut pas agir sur l'onglet de la plateforme --}}
            <a href="{{ $reseau['url'] }}" target="_blank" rel="noopener noreferrer"
               class="btn btn-icon btn-sm rounded-circle {{ $classes }}"
               title="{{ config('neovision.nom') }} sur {{ $reseau['libelle'] }}"
               aria-label="{{ config('neovision.nom') }} sur {{ $reseau['libelle'] }}">
                <i class="{{ $reseau['icone'] }} fs-16"></i>
            </a>
        @endforeach
    </div>
@endif
