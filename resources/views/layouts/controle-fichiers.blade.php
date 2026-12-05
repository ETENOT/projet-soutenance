{{--
    Contrôle des fichiers choisis, AVANT l'envoi, pour TOUS les champs <input type="file"> du site.

    Chaque champ peut préciser :
      data-extensions="pdf,docx,png"   extensions acceptées (sinon déduites de l'attribut accept)
      data-taille-max-ko="2048"        taille maximale en Ko (en plus de la limite du serveur PHP)

    Fichier refusé (extension non prise en compte, trop lourd, vide) :
      - message d'erreur en pop-up (notification rouge, window.notifier du layout) ;
      - le champ est vidé ;
      - le traitement propre à la page (aperçu, envoi automatique…) n'est PAS déclenché.
    Le serveur revérifie toujours (règles de validation) : ce contrôle évite seulement un envoi pour rien.
--}}
@php $limiteServeurKo = \App\Support\LimitesEnvoi::maxKo(); @endphp
<script>
    (function () {
        // Limite du serveur PHP (upload_max_filesize / post_max_size), en Ko ; null = pas de limite connue
        const LIMITE_SERVEUR_KO = @json($limiteServeurKo);

        // Types MIME de l'attribut accept -> extensions (pour les champs sans data-extensions)
        const EXTENSIONS_PAR_TYPE = {
            'image/jpeg': ['jpg', 'jpeg'], 'image/png': ['png'], 'image/webp': ['webp'], 'image/gif': ['gif'],
            'image/*': ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            'video/mp4': ['mp4'], 'video/webm': ['webm'], 'video/quicktime': ['mov'],
            'video/*': ['mp4', 'webm', 'mov'],
            'text/csv': ['csv'], 'application/pdf': ['pdf'],
        };

        function extensionsAcceptees(champ) {
            if (champ.dataset.extensions) {
                return champ.dataset.extensions.split(',').map(e => e.trim().toLowerCase().replace(/^\./, '')).filter(Boolean);
            }
            const accept = (champ.getAttribute('accept') || '').split(',').map(e => e.trim().toLowerCase()).filter(Boolean);
            const liste = [];
            accept.forEach(function (a) {
                if (a.startsWith('.')) liste.push(a.slice(1));
                else (EXTENSIONS_PAR_TYPE[a] || []).forEach(e => liste.push(e));
            });
            return liste;   // vide = aucune restriction d'extension connue
        }

        const lisible = ko => ko >= 1024
            ? (Math.round(ko / 102.4) / 10).toString().replace('.', ',') + ' Mo'
            : Math.max(1, Math.round(ko)) + ' Ko';

        // Rend le message d'erreur du fichier, ou null s'il est accepté
        function erreurFichier(champ, fichier) {
            const nom = fichier.name || 'fichier';
            const point = nom.lastIndexOf('.');
            const extension = point > 0 ? nom.slice(point + 1).toLowerCase() : '';
            const acceptees = extensionsAcceptees(champ);

            if (acceptees.length && !acceptees.includes(extension)) {
                return (extension
                        ? "L'extension « ." + extension + " » n'est pas prise en compte"
                        : "Ce fichier n'a pas d'extension : il n'est pas pris en compte")
                    + ' (« ' + nom + ' »). Extensions acceptées : '
                    + acceptees.map(e => '.' + e).join(', ') + '.';
            }

            if (fichier.size === 0) {
                return 'Le fichier « ' + nom + ' » est vide.';
            }

            const tailleKo = fichier.size / 1024;
            const maxChamp = parseInt(champ.dataset.tailleMaxKo, 10) || null;
            const max = [maxChamp, LIMITE_SERVEUR_KO].filter(Boolean).reduce((a, b) => Math.min(a, b), Infinity);
            if (max !== Infinity && tailleKo > max) {
                return 'Le fichier « ' + nom + ' » (' + lisible(tailleKo) + ') dépasse la taille maximale autorisée ('
                    + lisible(max) + ').';
            }

            return null;
        }

        // Vérifie le(s) fichier(s) choisi(s) ; rend false (et vide le champ) si l'un d'eux est refusé
        window.verifierFichier = function (champ) {
            const fichiers = Array.from(champ.files || []);
            for (const fichier of fichiers) {
                const erreur = erreurFichier(champ, fichier);
                if (erreur) {
                    champ.value = '';
                    champ.classList.add('is-invalid');
                    if (typeof window.notifier === 'function') {
                        window.notifier(erreur, 'danger');
                    } else {
                        alert(erreur);
                    }
                    return false;
                }
            }
            champ.classList.remove('is-invalid');
            return true;
        };

        // Phase de capture : ce contrôle passe AVANT les scripts de la page (aperçu, envoi du forum…),
        // qu'on arrête si le fichier est refusé
        document.addEventListener('change', function (e) {
            const champ = e.target;
            if (!(champ instanceof HTMLInputElement) || champ.type !== 'file' || !champ.files || !champ.files.length) return;
            if (!window.verifierFichier(champ)) {
                e.stopImmediatePropagation();
            }
        }, true);

        // Dernier filet à l'envoi d'un formulaire classique (fichier choisi avant le changement de type, etc.)
        document.addEventListener('submit', function (e) {
            const champs = e.target.querySelectorAll ? e.target.querySelectorAll('input[type="file"]:not(:disabled)') : [];
            for (const champ of champs) {
                if (champ.files && champ.files.length && !window.verifierFichier(champ)) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    return;
                }
            }
        }, true);
    })();
</script>
