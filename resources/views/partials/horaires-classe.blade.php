{{-- Horaires quotidiens d'une classe, à placer juste après les dates (« Du … au … »).
     Paramètre : $classe (App\Models\Classe).
     N'affiche rien si les horaires ne sont pas renseignés (anciennes classes). --}}
@if ($classe?->horaires)
    <span class="text-nowrap ms-1">
        · <i class="ri-time-line text-danger me-1"></i>{{ $classe->horaires }}
    </span>
@endif
