/*
 * Plein écran conservé sur toutes les pages
 * ------------------------------------------
 * Problème : le navigateur quitte TOUJOURS le plein écran quand une nouvelle page
 * se charge, et il interdit à une page de le relancer toute seule.
 *
 * Solution (« coquille ») : au clic sur le bouton plein écran de la topbar,
 *  1. la page actuelle passe en plein écran ;
 *  2. elle se transforme en coquille : un cadre (iframe) qui occupe tout l'écran
 *     et dans lequel on recharge la page en cours ;
 *  3. toute la navigation (liens, formulaires, redirections) se fait ensuite DANS
 *     ce cadre : la page du dessus n'est jamais rechargée, donc le plein écran reste ;
 *  4. un nouveau clic sur le bouton plein écran (dans le cadre) quitte le plein écran
 *     et réaffiche normalement la page où l'on se trouve.
 *
 * L'adresse et le titre de l'onglet suivent la page affichée dans le cadre, et les
 * boutons Précédent / Suivant du navigateur continuent de fonctionner.
 *
 * Seule exception imposée par le navigateur : la touche Échap fait toujours sortir
 * du plein écran (on réaffiche alors la page normalement).
 *
 * Ce script remplace le comportement du bouton fourni par app.js (Velzon) : il
 * intercepte le clic AVANT lui (phase de capture), app.js ne le reçoit donc plus.
 */
(function () {
    'use strict';

    var SELECTEUR_BOUTON = '[data-toggle="fullscreen"]';

    // Nettoyage de l'ancienne version de ce script (choix mémorisé dans le navigateur)
    try { localStorage.removeItem('nv-plein-ecran'); } catch (e) { /* stockage indisponible */ }

    // ------------------------------------------------------------------
    // Outils plein écran (avec les préfixes des anciens navigateurs)
    // ------------------------------------------------------------------
    function estEnPleinEcran() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement);
    }

    function demanderPleinEcran() {
        var racine = document.documentElement;
        var methode = racine.requestFullscreen || racine.webkitRequestFullscreen || racine.mozRequestFullScreen;
        if (!methode) {
            return null;
        }
        try { return methode.call(racine); } catch (e) { return null; }
    }

    function quitterPleinEcran() {
        if (!estEnPleinEcran()) {
            return;
        }
        var methode = document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen;
        if (methode) {
            var promesse = methode.call(document);
            if (promesse && typeof promesse.catch === 'function') {
                promesse.catch(function () { /* déjà sorti */ });
            }
        }
    }

    // ------------------------------------------------------------------
    // 1) Cette page est affichée DANS la coquille : c'est la page du dessus
    //    qui gère tout, on lui demande juste de préparer cette page.
    // ------------------------------------------------------------------
    var coquille = null;
    try {
        if (window.top !== window && window.parent.nvPleinEcran) {
            coquille = window.parent.nvPleinEcran;
        }
    } catch (e) { /* parent d'un autre site : pas notre coquille */ }

    if (coquille) {
        coquille.preparerPage(document);
        return;
    }

    // ------------------------------------------------------------------
    // 2) Page normale (ou page du dessus une fois devenue coquille)
    // ------------------------------------------------------------------
    var cadre = null;          // l'iframe de la coquille (null tant qu'on n'est pas en plein écran)
    var urlConnue = null;      // dernière adresse affichée dans le cadre
    var derniereUrl = null;    // adresse du dernier lien cliqué dans le cadre
    var enSortie = false;      // évite de lancer deux fois la sortie

    // Adresse actuelle du cadre (null si le cadre affiche un autre site)
    function urlDuCadre() {
        try { return cadre.contentWindow.location.href; } catch (e) { return null; }
    }

    // Quitte le plein écran et réaffiche normalement la page où l'on se trouve
    function sortir() {
        if (enSortie) {
            return;
        }
        enSortie = true;
        var url = urlDuCadre() || urlConnue;
        quitterPleinEcran();
        window.location.replace(url);
    }

    // Une page d'un autre site (connexion Google, lien externe…) ne peut pas s'afficher
    // dans le cadre : on quitte la coquille et on l'ouvre normalement.
    function allerHorsCoquille(url) {
        if (enSortie) {
            return;
        }
        enSortie = true;
        quitterPleinEcran();
        window.location.assign(url || urlConnue);
    }

    // Prépare une page affichée dans le cadre (appelée par la page elle-même
    // et, par sécurité, au chargement du cadre pour les pages sans ce script)
    function preparerPage(doc) {
        if (!doc || doc.__nvPleinEcranPret) {
            return;
        }
        doc.__nvPleinEcranPret = true;

        // Icône « réduire » sur le bouton plein écran (classe utilisée par Velzon)
        if (doc.body) {
            doc.body.classList.add('fullscreen-enable');
        }

        doc.addEventListener('click', function (e) {
            var element = e.target && e.target.closest ? e.target : null;
            if (!element) {
                return;
            }

            // Bouton plein écran : on quitte le plein écran (app.js ne reçoit pas le clic)
            if (element.closest(SELECTEUR_BOUTON)) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                sortir();
                return;
            }

            // Liens : on note l'adresse, et on sort de la coquille pour un autre site
            var lien = element.closest('a[href]');
            if (!lien || lien.hasAttribute('download')) {
                return;
            }
            var cible = (lien.getAttribute('target') || '').toLowerCase();
            if (cible && cible !== '_self') {
                return;   // _blank : nouvel onglet, rien à faire
            }
            var url;
            try { url = new URL(lien.href, doc.baseURI); } catch (err) { return; }
            if (url.protocol !== 'http:' && url.protocol !== 'https:') {
                return;   // mailto:, tel:, javascript:…
            }
            if (url.origin !== window.location.origin) {
                e.preventDefault();
                e.stopPropagation();
                allerHorsCoquille(url.href);
                return;
            }
            derniereUrl = url.href;
        }, true);

        // Formulaires GET (recherches, filtres) : on note l'adresse demandée
        doc.addEventListener('submit', function (e) {
            var formulaire = e.target;
            derniereUrl = null;
            if (!formulaire || (formulaire.method || 'get').toLowerCase() !== 'get') {
                return;
            }
            try {
                var url = new URL(formulaire.action || doc.location.href);
                url.search = new URLSearchParams(new FormData(formulaire)).toString();
                derniereUrl = url.href;
            } catch (err) { /* adresse illisible : on ne note rien */ }
        }, true);
    }

    // Chaque fois qu'une page se charge dans le cadre
    function surChargementDuCadre() {
        var url = urlDuCadre();

        // Page d'un autre site (ex. redirection vers Google) : impossible dans le cadre
        if (!url || url === 'about:blank') {
            allerHorsCoquille(derniereUrl);
            return;
        }

        urlConnue = url;
        derniereUrl = null;

        // L'adresse et le titre de l'onglet suivent la page affichée
        try {
            window.history.replaceState(window.history.state, '', url);
            document.title = cadre.contentDocument.title;
        } catch (e) { /* sans importance */ }

        preparerPage(cadre.contentDocument);
    }

    // Clic sur le bouton plein écran d'une page normale : on entre en plein écran
    function entrer() {
        // La demande doit partir tout de suite, pendant le clic (exigence du navigateur)
        var demande = demanderPleinEcran();

        urlConnue = window.location.href;

        // Le cadre recouvre toute la page et y recharge la page en cours
        cadre = document.createElement('iframe');
        cadre.src = urlConnue;
        cadre.title = document.title;
        cadre.setAttribute('allow', 'fullscreen');
        cadre.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;'
            + 'border:0;margin:0;padding:0;z-index:2147483647;background:#fff;';
        cadre.addEventListener('load', surChargementDuCadre);
        document.body.appendChild(cadre);

        // Plus de barre de défilement sur la page du dessous
        document.documentElement.style.overflow = 'hidden';
        document.body.style.overflow = 'hidden';

        // Si le navigateur refuse le plein écran, on revient à la page normale
        if (demande && typeof demande.catch === 'function') {
            demande.catch(function () {
                sortir();
            });
        }
    }

    // Sortie par la touche Échap (imposée par le navigateur) : on réaffiche la page normalement
    function surChangementPleinEcran() {
        if (cadre && !estEnPleinEcran()) {
            sortir();
        }
    }
    document.addEventListener('fullscreenchange', surChangementPleinEcran);
    document.addEventListener('webkitfullscreenchange', surChangementPleinEcran);
    document.addEventListener('mozfullscreenchange', surChangementPleinEcran);

    // Le bouton de la topbar : on intercepte le clic avant app.js (capture)
    document.addEventListener('click', function (e) {
        var bouton = e.target && e.target.closest ? e.target.closest(SELECTEUR_BOUTON) : null;
        if (!bouton) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        if (cadre) {
            sortir();
        } else {
            entrer();
        }
    }, true);

    // Utilisé par les pages affichées dans le cadre (voir le point 1)
    window.nvPleinEcran = { preparerPage: preparerPage };
})();
