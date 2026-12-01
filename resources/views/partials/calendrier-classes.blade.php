{{--
    Petit calendrier des classes (FullCalendar), réutilisé sur l'accueil et les dashboards.
    Variables : $evenements (tableau d'évènements, une entrée par classe), $titre (facultatif),
                $legende (facultatif) : liste de [classe CSS, libellé],
                $aide (facultatif) : phrase d'explication sous la légende,
                $simple (facultatif) : true = repères de début/fin sans période teintée
    L'initialisation est dans public/build/js/pages/calendrier-classes.init.js
--}}

<style>
    .nv-cal-a-venir { --fc-event-bg-color: #f59f00; --fc-event-border-color: #f59f00; --fc-bg-event-color: #f59f00; }
    .nv-cal-en-cours { --fc-event-bg-color: #0a8f7c; --fc-event-border-color: #0a8f7c; --fc-bg-event-color: #0a8f7c; }
    .nv-cal-terminee { --fc-event-bg-color: #d8332b; --fc-event-border-color: #d8332b; --fc-bg-event-color: #d8332b; }
    /* En dernier : « Mes classes » reste bleu quel que soit l'état */
    .nv-cal-inscrit { --fc-event-bg-color: #1c7fc4; --fc-event-border-color: #1c7fc4; --fc-bg-event-color: #1c7fc4; }
</style>

<div class="card nv-calendrier mb-0">
    <div class="card-header">
        <h5 class="card-title mb-0">
            <i class="ri-calendar-2-line text-danger me-2"></i>{{ $titre ?? 'Calendrier des classes' }}
        </h5>
    </div>

    <div class="card-body">
        @if (! empty($legende))
            <div class="d-flex flex-wrap gap-3 small mb-2">
                @foreach ($legende as [$classeCss, $libelle])
                    <span class="d-inline-flex align-items-center gap-1">
                        <span class="nv-cal-pastille {{ $classeCss }}"></span>{{ $libelle }}
                    </span>
                @endforeach
            </div>
        @endif

        @php
            // Mode d'emploi affiché pour tous (visiteur ou connecté), sauf si la page fournit le sien
            $aide = $aide ?? (! empty($simple)
                ? 'Chaque barre marque le premier jour d\'une classe : le nom du cours, puis celui de la classe. Passez la souris dessus pour voir les dates et le lieu, ou cliquez pour ouvrir le cours.'
                : null);
        @endphp
        @if (! empty($aide))
            <p class="small text-muted mb-3">
                <i class="ri-information-line me-1"></i>{{ $aide }}
            </p>
        @endif

        <div class="js-calendrier-classes" data-evenements="{{ json_encode($evenements ?? [], JSON_UNESCAPED_UNICODE) }}"
             @if (! empty($simple)) data-simple="1" @endif></div>
    </div>
</div>

<script src="{{ URL::asset('build/libs/fullcalendar/index.global.min.js') }}"></script>
<script src="{{ URL::asset('build/js/pages/calendrier-classes.init.js') }}"></script>