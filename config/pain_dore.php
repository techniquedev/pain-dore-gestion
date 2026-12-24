<?php

declare(strict_types=1);

return [
    /*
    | Rôle de l'instance : "central" (PlanetHoster) ou "site" (boulangerie).
    | Une seule base de code, deux modes.
    */
    'demo_boutique_scope' => env('PAIN_DORE_DEMO_BOUTIQUE_SCOPE', false),
    'demo_login' => env('PAIN_DORE_DEMO_LOGIN', false),

    /*
    | Mot de passe et PIN des comptes de démonstration : dans le .env du serveur seulement, jamais dans le dépôt.
    | Sans valeur, le DemoSeeder refuse de créer les comptes (sauf en test : valeurs tirées au hasard).
    */
    'demo_password' => env('DEMO_PASSWORD'),
    'demo_pin' => env('DEMO_PIN'),

    /* Nom du site affiché sur la page de connexion (livraison pilote sur un seul site). Vide : rien d'affiché. */
    'site_label' => env('PAIN_DORE_SITE_LABEL'),

    'role' => env('APP_ROLE', 'site'),

    /* Identifiant UUIDv7 du site, écrit par `php artisan site:register`. */
    'site_id' => env('PAIN_DORE_SITE_ID'),

    'timezone_display' => 'Africa/Porto-Novo',

    'sync' => [
        'central_url' => env('PAIN_DORE_CENTRAL_URL'),
        'site_token' => env('PAIN_DORE_SITE_TOKEN'),
        'push_interval_seconds' => 30,
        'batch_size' => 500,
        'max_backoff_seconds' => 300,
        'schema_version' => 1,
    ],

    'production' => [
        // RG-01 : rendement minimum d'une unité de production (sac de farine), en EPS de 146 g.
        'min_eps_per_batch' => 400,
        // Valeurs par défaut des autres seuils ; la direction les change dans Production (table production_thresholds).
        'max_scrap_percent' => '2',             // rebuts ÷ (pièces conformes + rebuts)
        'max_recipe_gap_percent' => '10',       // consommé contre recette
        'max_consumption_gap_percent' => '0',   // reçu par l'atelier et pas déclaré consommé, à la fin des jours couverts par le bon
    ],

    'security' => [
        'session_lifetime_minutes' => 480,
        'max_failed_logins' => 5,
    ],
];
