<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('ne fait rien sans jeton', function () {
    DB::table('demo_resets')->insert(['token' => 'ancien', 'reset_at' => now()]);

    $this->artisan('demo:reset')->assertSuccessful();
    $this->artisan('demo:reset', ['token' => '  '])->assertSuccessful();

    expect(DB::table('demo_resets')->pluck('token')->all())->toBe(['ancien']);
});

it('refuse en production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:reset', ['token' => 'nouveau'])->assertFailed();

    expect(DB::table('demo_resets')->count())->toBe(0);
});

it('réinitialise une fois par jeton : migrate:fresh, DemoSeeder, puis le jeton gardé seul', function () {
    DB::table('demo_resets')->insert(['token' => 'ancien', 'reset_at' => now()]);
    DB::table('users')->insert(['id' => (string) Str::uuid7(), 'name' => 'À effacer', 'email' => 'efface@exemple.test', 'password' => 'x']);

    $this->artisan('demo:reset', ['token' => 'ancien'])->assertSuccessful();
    expect(DB::table('users')->where('email', 'efface@exemple.test')->exists())->toBeTrue();

    $this->artisan('demo:reset', ['token' => '2026-12-10-1600'])->assertSuccessful();
    expect(DB::table('users')->where('email', 'efface@exemple.test')->exists())->toBeFalse()
        ->and(DB::table('users')->where('email', 'directeur@paindore.demo')->exists())->toBeTrue()
        ->and(DB::table('demo_resets')->pluck('token')->all())->toBe(['2026-12-10-1600']);

    $users = DB::table('users')->count();
    $this->artisan('demo:reset', ['token' => '2026-12-10-1600'])->assertSuccessful();
    expect(DB::table('users')->count())->toBe($users);
});
