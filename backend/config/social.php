<?php

/*
 * Publication des événements sur les réseaux sociaux (module Social). Chaque réseau a son mode :
 * - « simulated » (par défaut) : comptes et publications simulés, rien ne part ; refusé en production.
 * - « off » : réseau non proposé.
 * Le mode réel arrive réseau par réseau, une fois l'application validée par chacun : voir
 * app/Modules/Social/README.md (clés à prévoir).
 *
 * max_text : longueur maximale du texte ; needs_image : le réseau ne publie qu'avec une image
 * (l'affiche de l'événement).
 */
return [
    'networks' => [
        'facebook' => ['mode' => env('SOCIAL_FACEBOOK_MODE', 'simulated'), 'max_text' => 5000, 'needs_image' => false],
        'instagram' => ['mode' => env('SOCIAL_INSTAGRAM_MODE', 'simulated'), 'max_text' => 2200, 'needs_image' => true],
        'linkedin' => ['mode' => env('SOCIAL_LINKEDIN_MODE', 'simulated'), 'max_text' => 3000, 'needs_image' => false],
        'tiktok' => ['mode' => env('SOCIAL_TIKTOK_MODE', 'simulated'), 'max_text' => 2200, 'needs_image' => true],
    ],
];
