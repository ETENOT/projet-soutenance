<?php

return [
    'telephone' => env('NEOVISION_TELEPHONE'),
    'whatsapp' => env('NEOVISION_WHATSAPP'),   // facultatif : sinon le téléphone sert pour WhatsApp
    'email' => env('NEOVISION_EMAIL'),

    // Super-administrateur créé par UserSeeder en production (voir .env.production.example)
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    // Coordonnées de contact (source : site officiel group-neovision.com)
    'adresse' => env('NEOVISION_ADRESSE', 'Immeuble BICP, Bord de mer 1474, Avenue George Pompidou, BP 3670, Libreville, Gabon'),


    // Nom affiché dans les copyrights (« © 2026 NEO VISION. Tous droits réservés. »)
    'nom' => 'NEO VISION',

    // Nom de la plateforme (objet des e-mails, en-têtes)
    'plateforme' => 'Formation NéoVision',

    // Devise du groupe
    'slogan' => 'Voir, Faire et Réaliser Différemment.',

    // Site web officiel de NEO VISION et page dédiée à ses formations
    'site_web' => env('NEOVISION_SITE_WEB', 'https://www.group-neovision.com'),
    'site_formations' => env('NEOVISION_SITE_FORMATIONS', 'https://group-neovision.com/services/formations/'),

    // Réseaux sociaux.
    //  - « entreprise » : pages officielles du groupe NEO VISION ;
    //  - « formation »  : pages propres à la formation NéoVision (à renseigner dans le .env quand elles existent).
    // Un lien vide n'est PAS affiché : on peut donc en ajouter ou en retirer sans toucher aux vues.
    // 'icone' = classe Remix Icon (déjà chargée par Velzon), 'libelle' = texte lu par les lecteurs d'écran.
    'reseaux' => [
        'entreprise' => [
            ['libelle' => 'Facebook',  'icone' => 'ri-facebook-fill',  'url' => env('NEOVISION_FACEBOOK', 'https://web.facebook.com/NeoVisionGabon/')],
            ['libelle' => 'LinkedIn',  'icone' => 'ri-linkedin-fill',  'url' => env('NEOVISION_LINKEDIN', 'https://www.linkedin.com/company/neovisiongabon')],
            ['libelle' => 'Instagram', 'icone' => 'ri-instagram-line', 'url' => env('NEOVISION_INSTAGRAM')],
            ['libelle' => 'YouTube',   'icone' => 'ri-youtube-fill',   'url' => env('NEOVISION_YOUTUBE')],
        ],
        'formation' => [
            ['libelle' => 'Facebook',  'icone' => 'ri-facebook-fill',  'url' => env('NEOVISION_FORMATION_FACEBOOK')],
            ['libelle' => 'LinkedIn',  'icone' => 'ri-linkedin-fill',  'url' => env('NEOVISION_FORMATION_LINKEDIN')],
            ['libelle' => 'Instagram', 'icone' => 'ri-instagram-line', 'url' => env('NEOVISION_FORMATION_INSTAGRAM')],
            ['libelle' => 'WhatsApp',  'icone' => 'ri-whatsapp-line',  'url' => env('NEOVISION_FORMATION_WHATSAPP')],
        ],
    ],

    // Charte graphique tirée du logo (rouge de l'étoile, bleus du texte) : utilisée par les e-mails,
    // qui ne peuvent pas lire le CSS du site (mêmes valeurs que $nv-red / $nv-blue dans custom.scss).
    'couleurs' => [
        'rouge' => '#d8332b',
        'bleu' => '#1c7fc4',
        'bleu_fonce' => '#155b8a',
        'bleu_clair' => '#eaf6ff',
        'texte' => '#172033',
        'bordure' => '#e3edf5',
    ],
];