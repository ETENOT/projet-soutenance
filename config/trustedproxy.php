<?php

return [
    // À renseigner SEULEMENT si le serveur est derrière un proxy (Cloudflare, proxy de l'hébergeur…)
    // et que le site tourne en boucle de redirections avec FORCE_HTTPS=true.
    // Exemple : TRUSTED_PROXIES=127.0.0.1  (lu par le middleware TrustProxies de Laravel)
    'proxies' => env('TRUSTED_PROXIES'),
];
