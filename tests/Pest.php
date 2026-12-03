<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| Les tests de module vivent dans app/Modules/<Module>/Tests et déclarent
| eux-mêmes leur stratégie de base (RefreshDatabase ou DatabaseTruncation).
| Toujours une vraie base PostgreSQL, jamais SQLite : voir phpunit.xml.
*/

pest()->extend(Tests\TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(Tests\TestCase::class)->in('Unit', 'Arch', '../app/Modules');
