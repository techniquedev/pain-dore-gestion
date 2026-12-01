<?php

declare(strict_types=1);

// Les autres clés viennent de la configuration par défaut d'inertia-laravel.
// Les pages du kit sont dans resources/js/pages (minuscule) : à préciser pour
// que assertInertia() les trouve sous Linux (CI).
return [
    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [resource_path('js/pages')],
        'page_extensions' => ['tsx'],
    ],
];
