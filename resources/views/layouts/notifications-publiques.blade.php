{{-- Notifications flottantes des pages visiteur : même rendu que l'application connectée.
     À inclure dans les pages qui n'utilisent pas layouts.master. --}}
@php
    $succes = array_filter([session('success')]);
    $erreurs = array_filter(array_merge([session('error')], $errors->all()));
@endphp

<div id="conteneur-notifications" class="toast-container position-fixed end-0 p-3" style="top: 70px; z-index: 1100;">
    @foreach ($succes as $texte)
        <div class="toast flash-toast show align-items-center text-bg-success border-0 mb-2" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body"><i class="ri-checkbox-circle-line me-1"></i>{{ $texte }}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button>
            </div>
        </div>
    @endforeach

    @if (count($erreurs))
        <div class="toast flash-toast show align-items-center text-bg-danger border-0 mb-2" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="ri-error-warning-line me-1"></i>
                    @foreach ($erreurs as $erreur){{ $erreur }}@if (! $loop->last)<br>@endif @endforeach
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button>
            </div>
        </div>
    @endif
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Affiche une notification depuis le JavaScript : notifier('Message', 'success' | 'danger' | 'info')
        window.notifier = function (message, type) {
            type = type || 'success';
            const icones = { success: 'ri-checkbox-circle-line', danger: 'ri-error-warning-line', info: 'ri-information-line' };

            const toast = document.createElement('div');
            toast.className = 'toast flash-toast show align-items-center border-0 mb-2 text-bg-' + type;
            toast.setAttribute('role', 'alert');

            const ligne = document.createElement('div');
            ligne.className = 'd-flex';
            const corps = document.createElement('div');
            corps.className = 'toast-body';
            const icone = document.createElement('i');
            icone.className = (icones[type] || icones.info) + ' me-1';
            corps.append(icone, document.createTextNode(message));
            const croix = document.createElement('button');
            croix.type = 'button';
            croix.className = 'btn-close btn-close-white me-2 m-auto';
            croix.setAttribute('aria-label', 'Fermer');
            croix.addEventListener('click', () => toast.remove());
            ligne.append(corps, croix);
            toast.appendChild(ligne);

            document.getElementById('conteneur-notifications').appendChild(toast);
            setTimeout(() => toast.remove(), type === 'danger' ? 8000 : 5000);
        };

        // Fermeture automatique : 5 secondes pour un succès, 8 pour une erreur
        document.querySelectorAll('#conteneur-notifications .flash-toast').forEach(function (toast) {
            const delai = toast.classList.contains('text-bg-danger') ? 8000 : 5000;
            setTimeout(() => toast.remove(), delai);
        });
    });
</script>