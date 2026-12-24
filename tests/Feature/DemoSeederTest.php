<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Domain\Permissions;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @return array<string, int> */
function demoCounts(): array
{
    return collect(['sites', 'users', 'user_site_roles', 'units', 'product_categories', 'products', 'product_prices', 'warehouses', 'stock_transfers', 'alerts', 'material_requests', 'workshop_issues', 'production_batches', 'production_scraps', 'production_dispatches', 'production_targets', 'production_orders', 'dairy_requests', 'stock_movements', 'cash_sessions', 'sales'])
        ->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
}

it('crée le jeu de démonstration et reste idempotent', function () {
    $this->seed(DemoSeeder::class);
    $first = demoCounts();
    $this->seed(DemoSeeder::class);

    expect($first)->toBe([
        'sites' => 4, 'users' => 24, 'user_site_roles' => 24, 'units' => 16, 'product_categories' => 6,
        'products' => 28, 'product_prices' => 30, 'warehouses' => 15, 'stock_transfers' => 2, 'alerts' => 8,
        'material_requests' => 8, 'workshop_issues' => 8, 'production_batches' => 8, 'production_scraps' => 6,
        'production_dispatches' => 11, 'production_targets' => 8, 'production_orders' => 2, 'dairy_requests' => 4, 'stock_movements' => 196,
        'cash_sessions' => 8, 'sales' => 10,
    ])->and(demoCounts())->toBe($first)
        ->and(DB::table('products')->where('type', 'raw')->count())->toBe(12)
        ->and(DB::table('product_prices as pp')->join('products as p', 'p.id', '=', 'pp.product_id')
            ->where('p.sku', 'PF-0001')->where('pp.price_type', 'retail')->value('pp.amount'))->toBe(150);
});

it('crée les 4 sites typés et les emplacements des sites 1 à 3', function () {
    $this->seed(DemoSeeder::class);

    expect(DB::table('sites')->orderBy('code')->get(['code', 'name', 'type'])->map(fn ($s) => (array) $s)->all())->toBe([
        ['code' => 'SITE-01', 'name' => 'Unité de production et magasin général', 'type' => 'production'],
        ['code' => 'SITE-02', 'name' => 'Boutique A', 'type' => 'shop'],
        ['code' => 'SITE-03', 'name' => 'Boutique B', 'type' => 'shop'],
        ['code' => 'SITE-04', 'name' => 'Direction Générale', 'type' => 'headquarters'],
    ]);

    $site1 = DB::table('sites')->where('code', 'SITE-01')->value('id');
    expect(DB::table('warehouses')->where('site_id', $site1)->orderBy('code')->pluck('type', 'code')->all())->toBe([
        'SITE-01-E01' => 'central_store', 'SITE-01-E02' => 'bakery_pastry', 'SITE-01-E03' => 'grocery', 'SITE-01-E04' => 'dairy',
        'SITE-01-E05' => 'workshop_bakery', 'SITE-01-E06' => 'workshop_pastry', 'SITE-01-E07' => 'workshop_dairy',
    ]);
    $site2 = DB::table('sites')->where('code', 'SITE-02')->value('id');
    expect(DB::table('warehouses')->where('site_id', $site2)->orderBy('code')->pluck('type')->all())
        ->toBe(['bakery_pastry', 'grocery', 'dairy', 'workshop_bakery', 'workshop_pastry']);
    $site3 = DB::table('sites')->where('code', 'SITE-03')->value('id');
    expect(DB::table('warehouses')->where('site_id', $site3)->orderBy('code')->pluck('name', 'code')->all())
        ->toBe(['SITE-03-E01' => 'Boulangerie-Pâtisserie', 'SITE-03-E02' => 'Alimentation générale', 'SITE-03-E03' => 'Produits laitiers']);
});

it('crée un compte par rôle et un agent commercial par boutique, mot de passe et PIN de DEMO_PASSWORD et DEMO_PIN hachés', function () {
    $this->seed(DemoSeeder::class);

    $roles = DB::table('user_site_roles as usr')->join('roles as r', 'r.id', '=', 'usr.role_id')->pluck('r.code')->unique()->sort()->values()->all();
    $director = DB::table('users')->where('email', 'directeur@paindore.demo')->first();

    expect($roles)->toBe(collect(Permissions::defaultRoles())->keys()->sort()->values()->all())
        ->and(Hash::check(IdentityDemoSeeder::password(), $director->password))->toBeTrue()
        ->and(Hash::check(IdentityDemoSeeder::pin(), $director->pin_hash))->toBeTrue()
        ->and(app(App\Modules\Identity\Infrastructure\Auth\PermissionResolver::class)
            ->has((string) $director->id, Permissions::SITE_MANAGE))->toBeTrue();
});

it('part d’une base vide sans aucune trace de l’ancien site COT01, et le directeur de démo se connecte', function () {
    $this->seed(DemoSeeder::class);

    $columns = DB::select("SELECT table_name AS t, column_name AS c FROM information_schema.columns
        WHERE table_schema = current_schema() AND data_type IN ('character', 'character varying', 'text', 'json', 'jsonb')");
    $traces = collect($columns)->filter(fn (object $col) => DB::table($col->t)->whereRaw("\"{$col->c}\"::text LIKE ?", ['%COT01%'])->exists())
        ->map(fn (object $col) => "{$col->t}.{$col->c}")->values()->all();

    expect($traces)->toBe([])
        ->and(DB::table('stock_movements')->count())->toBe(196);

    $this->post('/login', ['email' => 'directeur@paindore.demo', 'password' => IdentityDemoSeeder::password()])
        ->assertRedirect('/dashboard');
    $this->assertAuthenticated();
    $this->get('/dashboard')->assertRedirect('/overview');
    $this->get('/overview')->assertOk();
});

it('prépare un bon en cours de livraison vers SITE-02 et un bon réceptionné avec écart', function () {
    $this->seed(DemoSeeder::class);
    $year = now('Africa/Porto-Novo')->format('Y');
    $bons = DB::table('stock_transfers as t')->join('sites as s', 's.id', '=', 't.to_site_id')->orderBy('t.number')->get(['t.number', 't.status', 's.code']);

    expect($bons->map(fn ($b) => (array) $b)->all())->toBe([
        ['number' => "BL-{$year}-0001", 'status' => 'received', 'code' => 'SITE-03'],
        ['number' => "BL-{$year}-0002", 'status' => 'sent', 'code' => 'SITE-02'],
    ])->and(DB::table('alerts')->orderBy('number')->first())->number->toBe("AL-{$year}-0001")->status->toBe('new')->type->toBe('gap');
});

it('prépare trois jours de production sur SITE-01 et une journée sur SITE-02, du pâton à la réception', function () {
    Storage::fake();
    $this->seed(DemoSeeder::class);
    $batches = DB::table('production_batches as b')->join('production_runs as r', 'r.id', '=', 'b.run_id')->orderBy('b.number')
        ->get(['b.line', 'b.status', 'b.scrap_total', 'b.manufactured_on', 'b.expires_on', 'r.yield_per_bag']);

    expect($batches->pluck('status')->all())->toBe(['closed', 'closed', 'closed', 'baked', 'baked', 'in_oven', 'handed', 'dispatched'])
        ->and((float) $batches[1]->yield_per_bag)->toBeLessThan(400.0)
        ->and($batches[3])->line->toBe('dairy')->expires_on->toBeGreaterThan($batches[3]->manufactured_on)
        ->and($batches[4])->line->toBe('pastry')->expires_on->toBeGreaterThan($batches[4]->manufactured_on)
        ->and(DB::table('alerts')->where('subject_type', 'production_batch')->orderBy('number')->pluck('type')->all())->toBe(['low_yield', 'dispatch_gap', 'dough_gap', 'scrap_rate', 'dispatch_gap'])
        ->and(DB::table('workshop_issues')->where('status', 'issued')->count())->toBe(1)
        // Une seule sortie sans demande : celle de la direction, avec son motif.
        ->and(DB::table('workshop_issues')->whereNull('request_id')->sole())->status->toBe('confirmed')->direct_reason->not->toBeNull()
        ->and(Storage::exists((string) DB::table('production_scraps')->value('photo_path')))->toBeTrue()
        ->and(DB::table('material_requests')->where('status', 'requested')->count())->toBe(1)
        // Un envoi attend SITE-01 ; les deux sites de production ont leur enfourneur.
        ->and(DB::table('production_dispatches')->where('status', 'sent')->count())->toBe(1)
        ->and(DB::table('users')->where('email', 'like', 'enfourneur%')->count())->toBe(2)
        // Chaque site de production a son responsable, seul auteur des demandes de son site.
        ->and(DB::table('material_requests as r')->join('sites as s', 's.id', '=', 'r.site_id')->join('users as u', 'u.id', '=', 'r.created_by')->orderBy('s.code')->distinct()->pluck('u.email', 's.code')->all())
        ->toBe(['SITE-01' => 'responsable.production@paindore.demo', 'SITE-02' => 'responsable.production.site2@paindore.demo'])
        ->and(now()->diffInMinutes(Carbon\Carbon::createFromTimestamp(time()), true))->toBeLessThan(1);      // horloge rendue
});

it('montre chaque étape des produits laitiers : livrée, validée à produire, à valider', function () {
    $this->seed(DemoSeeder::class);
    $sites = DB::table('dairy_requests as r')->join('sites as s', 's.id', '=', 'r.site_id')->orderBy('r.number')->get(['s.code', 'r.status'])->map(fn ($r) => array_values((array) $r))->all();
    $level = fn (string $site) => (float) DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')->join('sites as s', 's.id', '=', 'w.site_id')
        ->where('s.code', $site)->where('m.reference_type', 'production_dispatch')->where('m.product_id', DB::table('products')->where('sku', 'PF-0011')->value('id'))->sum('m.quantity');

    expect($sites)->toBe([['SITE-01', 'done'], ['SITE-02', 'done'], ['SITE-01', 'approved'], ['SITE-02', 'requested']])
        ->and($level('SITE-01'))->toBe(120.0)->and($level('SITE-02'))->toBe(78.0)
        ->and(DB::table('alerts')->where('type', 'dispatch_gap')->orderByDesc('number')->value('detail'))->toContain('80 envoyés, 78 reçus, écart -2');
});

it('ouvre une caisse sur SITE-01 avec quelques ventes, dont une annulée, et montre les confirmations de la remise', function () {
    $this->seed(DemoSeeder::class);
    $session = DB::table('cash_sessions as c')->join('sites as s', 's.id', '=', 'c.site_id')->where('c.status', 'open')->sole(['s.code', 'c.status', 'c.opening_amount']);
    $open = DB::table('cash_sessions')->where('status', 'open')->value('id');

    expect((array) $session)->toBe(['code' => 'SITE-01', 'status' => 'open', 'opening_amount' => 20000])
        ->and(DB::table('sales')->where('session_id', $open)->orderBy('number')->pluck('status')->all())->toBe(['completed', 'completed', 'completed', 'cancelled'])
        ->and(DB::table('sales')->where('payment_method', 'mobile_money')->count())->toBe(1)
        // Un même ticket sort des trois emplacements.
        ->and(DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->where('m.reference_id', DB::table('sales')->where('session_id', $open)->orderBy('number')->value('id'))
            ->orderBy('w.type')->pluck('w.type')->all())->toBe(['bakery_pastry', 'dairy', 'grocery'])
        // Remises (écart gérant, écart direction, versement) : versée et reçue ; versée avec manquant, à confirmer ; à confirmer ;
        // reçue par la direction elle-même, le gérant peut encore confirmer ; SITE-03 sans gérant ; SITE-02 à confirmer.
        ->and(DB::table('cash_handovers as h')->leftJoin('cash_remittances as r', 'r.id', '=', 'h.remittance_id')->orderBy('h.number')
            ->get(['h.status', 'h.gap_amount', 'h.direction_gap', 'r.status as remittance'])->map(fn ($h) => array_values((array) $h))->all())->toBe([
                ['confirmed', 0, null, 'confirmed'], ['confirmed', -500, null, 'pending'], ['pending', null, null, null], ['confirmed', null, 0, null], ['pending', null, null, null], ['pending', null, null, null],
            ])
        ->and(DB::table('cash_remittances')->where('status', 'confirmed')->value('gap_amount'))->toBe(0)
        ->and(DB::table('alerts')->where('type', 'handover_gap')->count())->toBe(1);
    // SITE-02 : le boutiquier vend, jamais un agent commercial.
    expect(DB::table('sales as v')->join('sites as s', 's.id', '=', 'v.site_id')->join('users as u', 'u.id', '=', 'v.created_by')->where('s.code', 'SITE-02')->pluck('u.email')->all())
        ->toEqualCanonicalizing(['boutiquier@paindore.demo', 'caissiere@paindore.demo'])
        ->and(DB::table('cash_sessions as c')->join('users as u', 'u.id', '=', 'c.cashier_id')->where('u.email', 'like', 'agent.%')->exists())->toBeFalse();
    $this->artisan('inventory:verify')->assertSuccessful();
});

it('laisse une caisse bloquée et expliquée sur SITE-02, que son contrôleur peut débloquer', function () {
    $this->seed(DemoSeeder::class);
    $block = DB::table('cash_blocks as b')->join('sites as s', 's.id', '=', 'b.site_id')->join('cash_sessions as c', 'c.id', '=', 'b.session_id')
        ->sole(['s.code', 'c.status', 'b.expected_amount', 'b.counted_amount', 'b.explanation_kind', 'b.released_at']);

    expect((array) $block)->toBe(['code' => 'SITE-02', 'status' => 'blocked', 'expected_amount' => 20700, 'counted_amount' => 10700, 'explanation_kind' => 'typing', 'released_at' => null])
        ->and(DB::table('users')->where('email', 'like', 'controleur.%')->orderBy('email')->pluck('email')->all())
        ->toBe(['controleur.site1@paindore.demo', 'controleur.site2@paindore.demo', 'controleur.site3@paindore.demo']);
});

it('ne crée pas de comptes de démo sans DEMO_PASSWORD ni DEMO_PIN hors des tests', function () {
    config(['pain_dore.demo_password' => null, 'pain_dore.demo_pin' => null]);
    app()['env'] = 'production';

    expect(IdentityDemoSeeder::hasSecrets())->toBeFalse()
        ->and(fn () => IdentityDemoSeeder::password())->toThrow(RuntimeException::class, 'DEMO_PASSWORD manquant')
        ->and(fn () => IdentityDemoSeeder::pin())->toThrow(RuntimeException::class, 'DEMO_PIN manquant');
});

it('applique un nouveau DEMO_PASSWORD et DEMO_PIN aux seuls comptes de démo existants', function () {
    $this->seed(DemoSeeder::class);
    [$kept, $password, $pin] = [Str::password(16), Str::password(16), (string) random_int(1000, 9999)];
    DB::table('users')->insert([
        'id' => '0190c2a0-0000-7000-8000-0000000000aa', 'name' => 'Hors démo', 'email' => 'vrai@client.bj',
        'password' => Hash::make($kept), 'created_at' => now(), 'updated_at' => now(),
    ]);
    config(['pain_dore.demo_password' => $password, 'pain_dore.demo_pin' => $pin]);

    $this->artisan('demo:passwords')->assertSuccessful();

    $director = DB::table('users')->where('email', 'directeur@paindore.demo')->first();
    expect(Hash::check($password, $director->password))->toBeTrue()
        ->and(Hash::check($pin, $director->pin_hash))->toBeTrue()
        ->and(Hash::check($kept, (string) DB::table('users')->where('email', 'vrai@client.bj')->value('password')))->toBeTrue();
});
