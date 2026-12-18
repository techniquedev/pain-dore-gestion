<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\ReleaseCashBlock;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

/*
| Confidentialité (décisions du 07/12/2026), un test par règle : la réponse du
| serveur ne contient pas les champs interdits, quel que soit l'affichage.
*/

/** Props Inertia de la page, pour le compte donné. */
function propsFor(string $email, string $url): array
{
    $props = [];
    test()->actingAs(User::query()->where('email', $email)->firstOrFail())->get($url)->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    return $props;
}

/** @return list<string> toutes les clés de la réponse, à toute profondeur */
function allKeys(array $data): array
{
    $keys = [];
    foreach ($data as $key => $value) {
        if (is_string($key)) {
            $keys[$key] = true;
        }
        if (is_array($value)) {
            $keys += array_fill_keys(allKeys($value), true);
        }
    }

    return array_keys($keys);
}

/** @param list<string> $forbidden */
function forbiddenKeys(array $props, array $forbidden): array
{
    return array_values(array_intersect(allKeys($props), $forbidden));
}

/** Débloque la caisse de SITE-02 laissée bloquée par la démo, pour pouvoir l'ouvrir. */
function confidentialityReleaseDemo(): void
{
    app(ReleaseCashBlock::class)->handle(
        (string) DB::table('users')->where('email', 'controleur.site2@paindore.demo')->value('id'),
        (string) DB::table('cash_sessions')->where('status', 'blocked')->value('id'), 'Mal saisi', 'Recompté', 20700,
    );
}

it('réserve les montants en FCFA à la direction, sur tous les écrans', function () {
    $this->seed(DemoSeeder::class);
    $bread = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');
    $flour = (string) DB::table('products')->where('sku', 'MP-0001')->value('id');
    $batch = '/production/batches/'.DB::table('production_batches')->where('line', 'bakery')->orderBy('number')->value('id');
    $ticket = '/shop/sales/'.DB::table('sales')->value('id');
    $stocks = ['/home', '/stocks', '/stocks?tab=finished', '/stocks/evolution', '/stocks/evolution?type=finished'];
    $products = ['/admin/products', "/admin/products/{$bread}", "/admin/products/{$flour}"];
    $screens = [
        'magasinier.central@paindore.demo' => [...$stocks, ...$products, '/stocks/deliveries', '/stocks/issues', '/stocks/shelf'],
        'achats@paindore.demo' => $stocks,
        'gerant@paindore.demo' => [...$stocks, ...$products, '/admin/recipes/REC-0001', '/stocks/deliveries', '/production/arrivals', '/production/dairy-requests'],
        'agent.site2@paindore.demo' => [...$stocks, '/stocks/deliveries', '/stocks/deliveries/'.DB::table('stock_transfers')->where('status', 'sent')->value('id')],
        'gerant.site1@paindore.demo' => ['/production', $batch, '/stocks/shelf', '/shop/sales', '/shop/my-sales', $ticket, "{$ticket}/print", '/shop/sessions', '/shop/handovers'],
        'boulanger@paindore.demo' => ['/home', '/production/materials', '/production/todo', '/production/kneading', '/production/my-batches', '/production/stock', '/production/scraps', '/production/yields', $batch],
        'enfourneur@paindore.demo' => ['/home', '/production/oven', '/production/dispatch', '/production/my-batches', '/production/scraps', $batch],
        'responsable.production@paindore.demo' => ['/home', '/production', '/production/targets', '/production/orders', '/production/requests', '/alerts', $batch],
        'responsable.production.site2@paindore.demo' => ['/home', '/production', '/production/targets', '/production/orders', '/production/requests', '/alerts'],
        // La caisse montre prix et totaux des tickets, jamais le chiffre d'affaires ; l'attendu, voir l'exception plus bas.
        'caissiere.site1@paindore.demo' => ['/home', '/production/orders', '/shop/register', '/shop/sales', '/shop/my-sales', $ticket, "{$ticket}/print", '/shop/sessions', '/shop/handovers'],
        'controleur.site2@paindore.demo' => ['/home', '/alerts'],
        'patissiere@paindore.demo' => ['/home', '/production/materials', '/production/todo', '/production/run', '/production/dispatch', '/production/expiries', '/production/scraps', '/production/stock'],
        'laitier@paindore.demo' => ['/home', '/production/dairy-requests', '/production/materials', '/production/run', '/production/dispatch', '/production/expiries', '/production/scraps', '/production/stock'],
    ];

    foreach ($screens as $email => $urls) {
        foreach ($urls as $url) {
            $money = array_diff([...MoneyGuard::FIELDS, 'amount'], ['value']);
            $props = propsFor($email, $url);
            // Seule exception (décision du 16/12/2026) : l'attendu de sa propre session ouverte, à cet endroit précis.
            if ($email === 'caissiere.site1@paindore.demo' && $url === '/shop/register') {
                expect($props['session'])->toHaveKey('expected_amount');
                unset($props['session']['expected_amount']);
            }
            expect(forbiddenKeys($props, $money))->toBe([], "{$email} {$url}")
                ->and(forbiddenKeys($props['overview'] ?? $props['stock']['overview'] ?? [], ['value']))->toBe([], "{$email} {$url}");
        }
    }

    // La direction les reçoit bien.
    expect(allKeys(propsFor('directeur@paindore.demo', '/admin/products')))->toContain('retail_price', 'wholesale_price', 'cost', 'reference_cost')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/stocks')['overview']))->toContain('value', 'reference_cost')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/overview')))->toContain('turnover', 'turnover_today')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/shop/sessions')))->toContain('expected_amount', 'gap_amount')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/stocks/evolution')))->toContain('values');
});

it('ne montre à la caissière que l’attendu de sa propre caisse ouverte, sans écart, remise ni autre caisse', function () {
    $this->seed(DemoSeeder::class);
    $email = 'caissiere.site1@paindore.demo';
    $mine = DB::table('cash_sessions')->where('status', 'open')->where('cashier_id', DB::table('users')->where('email', $email)->value('id'))->sole();
    $cash = (int) DB::table('sales')->where('session_id', $mine->id)->where('status', 'completed')->where('payment_method', 'cash')->sum('total_amount');

    confidentialityReleaseDemo();
    // Une collègue a aussi une caisse ouverte sur ce site (cas d'avant la caisse unique), avec un fond reconnaissable.
    $site2 = (string) DB::table('sites')->where('code', 'SITE-02')->value('id');
    $colleague = Fixtures::user('cashier', $site2);
    app(OpenCashSession::class)->handle($colleague, $site2, 987650);
    DB::table('cash_sessions')->where('cashier_id', $colleague)->update(['site_id' => $mine->site_id]);
    $other = DB::table('cash_sessions')->where('cashier_id', $colleague)->sole();

    $session = propsFor($email, '/shop/register')['session'];
    expect(array_keys($session))->toEqualCanonicalizing(['number', 'site', 'opening_amount', 'expected_amount', 'site_id', 'opened_at'])
        ->and($session['number'])->toBe($mine->number)
        ->and($session['expected_amount'])->toBe((int) $mine->opening_amount + $cash);

    $private = ['gap_amount', 'cash_total', 'mobile_total', 'declared_amount', 'kept_amount', 'received_amount', 'direction_amount', 'direction_gap', 'remit_amount'];
    $closed = DB::table('cash_sessions')->where('status', 'closed')->where('closed_by', $mine->cashier_id)->pluck('id');
    expect($closed)->not->toBeEmpty();
    $reports = $closed->map(fn ($id) => "/shop/sessions/{$id}/report")->all();
    foreach (['/home', '/shop/register', '/shop/sales', '/shop/my-sales', '/shop/sessions', '/shop/handovers', ...$reports] as $url) {
        $props = propsFor($email, $url);
        expect(forbiddenKeys($props, $url === '/shop/register' ? $private : [...$private, 'expected_amount']))->toBe([], $url)
            ->and((string) json_encode($props))->not->toContain($other->number)->not->toContain('987650');
    }

    // Caisse clôturée : l'attendu disparaît aussitôt.
    $this->post('/shop/register/close', ['counts' => ['10000' => 1]])->assertSessionHasNoErrors();
    expect(propsFor($email, '/shop/register')['session'])->toBeNull()
        ->and(forbiddenKeys(propsFor($email, '/shop/sessions'), [...$private, 'expected_amount']))->toBe([]);
});

it('montre à chaque vendeur l’attendu de sa seule session ouverte, même quand ils se relaient à la même caisse', function () {
    $this->seed(DemoSeeder::class);
    $site = (string) DB::table('sites')->where('code', 'SITE-02')->value('id');
    confidentialityReleaseDemo();
    $funds = ['caissiere@paindore.demo' => 911100, 'boutiquier@paindore.demo' => 922200];
    foreach ($funds as $email => $fund) {
        $seller = (string) DB::table('users')->where('email', $email)->value('id');
        app(OpenCashSession::class)->handle($seller, $site, $fund);
        $register = propsFor($email, '/shop/register');
        $sessions = propsFor($email, '/shop/sessions');
        expect($register['session']['expected_amount'])->toBe($fund, $email)
            ->and(forbiddenKeys($register, ['gap_amount', 'cash_total', 'mobile_total']))->toBe([], $email)
            ->and(array_column($sessions['sessions'], 'number'))->toEqualCanonicalizing(DB::table('cash_sessions')->where('cashier_id', $seller)->pluck('number')->all())
            ->and(forbiddenKeys($sessions, ['expected_amount', 'gap_amount', 'cash_total', 'mobile_total']))->toBe([], $email);
        foreach (array_diff($funds, [$fund]) as $other) {
            expect((string) json_encode([$register, $sessions]))->not->toContain((string) $other);
        }
        // Compte juste : 91 ou 92 billets de 10 000, puis le reste.
        $this->post('/shop/register/close', ['counts' => ['10000' => intdiv($fund, 10000), '1000' => intdiv($fund % 10000, 1000), '100' => intdiv($fund % 1000, 100)]])->assertSessionHasNoErrors();
    }
});

it('réserve les quantités envoyées au magasinier général et à la direction', function () {
    $this->seed(DemoSeeder::class);
    $sent = DB::table('stock_transfers')->where('status', 'sent')->value('id');
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');

    foreach (['agent.site2@paindore.demo' => $sent, 'gerant@paindore.demo' => $sent, 'agent.site3@paindore.demo' => $received] as $agent => $id) {
        expect(forbiddenKeys(propsFor($agent, "/stocks/deliveries/{$id}"), ['requested', 'sent', 'gap']))->toBe([]);
    }
    foreach (['magasinier.central@paindore.demo', 'directeur@paindore.demo'] as $email) {
        expect(propsFor($email, "/stocks/deliveries/{$sent}")['delivery']['lines'][0])->toMatchArray(['requested' => '80', 'sent' => '80']);
    }
});

it('limite les achats aux matières premières, sans bons de livraison', function () {
    $this->seed(DemoSeeder::class);
    $achats = 'achats@paindore.demo';
    $bread = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');

    $stocks = propsFor($achats, '/stocks?tab=finished');
    $evolution = propsFor($achats, "/stocks/evolution?type=finished&product={$bread}");
    $movements = propsFor($achats, '/stocks/movements');
    expect($stocks['tab'])->toBe('raw')
        ->and($stocks['can']['view_finished'])->toBeFalse()
        ->and(collect($stocks['overview']['site_rows'])->pluck('sku')->filter(fn ($sku) => ! str_starts_with($sku, 'MP-'))->all())->toBe([])
        ->and($evolution['filters']['type'])->toBe('raw')
        ->and(collect($evolution['products'])->pluck('type')->unique()->all())->toBe(['raw'])
        ->and(collect($movements['products'])->pluck('type')->unique()->all())->toBe(['raw'])
        ->and($movements['history']['total'])->toBeGreaterThan(0)
        ->and(collect($movements['history']['rows'])->pluck('sku')->filter(fn ($sku) => ! str_starts_with($sku, 'MP-'))->all())->toBe([])
        ->and(propsFor($achats, "/stocks/movements?product={$bread}")['history']['total'])->toBe(0)
        ->and(collect(propsFor($achats, '/stocks/movements?type=transfer_out')['history']['rows'])->pluck('reason')->reject(fn ($r) => str_contains((string) $r, 'BS-'))->all())->toBe([]);
    $this->get('/stocks/deliveries')->assertForbidden();
    $this->get('/stocks/deliveries/'.DB::table('stock_transfers')->where('status', 'sent')->value('id'))->assertForbidden();
    // Pas de colonnes de livraison non plus en vue d'un site.
    $site = (string) DB::table('sites')->where('code', 'SITE-01')->value('id');
    expect(forbiddenKeys(propsFor($achats, "/stocks/evolution?site={$site}")['months'], ['received', 'sent']))->toBe([])
        ->and(allKeys(propsFor('directeur@paindore.demo', "/stocks/evolution?site={$site}")['months']))->toContain('received', 'sent')
        ->and(forbiddenKeys(propsFor('directeur@paindore.demo', '/stocks/evolution')['months'], ['received', 'sent']))->toBe([]);
});

it('réserve un bon en cours à la direction, au magasinier général, à l’agent et au gérant destinataires', function () {
    $this->seed(DemoSeeder::class);
    $sent = DB::table('stock_transfers')->where('status', 'sent')->first();
    // Gérant du site de départ : le journal ne montre pas le bon en cours.
    $site1 = (string) $sent->site_id;
    foreach (['manager'] as $role) {
        $email = (string) DB::table('users')->where('id', Fixtures::user($role, $site1))->value('email');
        $reasons = collect(propsFor($email, '/stocks/movements?type=transfer_out')['history']['rows'])->pluck('reason')
            ->reject(fn ($r) => str_contains((string) $r, 'BS-') || $r === 'Mise en rayon')->values();       // pas des livraisons
        expect($reasons->contains("Envoi {$sent->number}"))->toBeFalse($role)
            ->and($reasons)->toHaveCount(3);       // l'autre bon, réceptionné, quantités masquées
        $this->get("/stocks/deliveries/{$sent->id}")->assertNotFound();
    }
    expect(collect(propsFor('magasinier.central@paindore.demo', '/stocks/movements?type=transfer_out')['history']['rows'])->pluck('reason'))->toContain("Envoi {$sent->number}");

    // Agent destinataire : les articles, aucune quantité, aucun détail dans l'historique.
    $bon = propsFor('agent.site2@paindore.demo', "/stocks/deliveries/{$sent->id}")['delivery'];
    expect($bon['lines'])->toHaveCount(3)
        ->and($bon['lines'][0])->toHaveKeys(['lot_number', 'expires_on'])      // connus à l'envoi, sans quantité
        ->and(forbiddenKeys($bon, ['requested', 'sent', 'received', 'damaged', 'gap', 'changes', 'before', 'after', 'reason', 'comment']))->toBe([]);
    $this->actingAs(User::query()->where('email', 'agent.site3@paindore.demo')->firstOrFail())->get("/stocks/deliveries/{$sent->id}")->assertNotFound();
    $bon = propsFor('gerant@paindore.demo', "/stocks/deliveries/{$sent->id}")['delivery'];
    expect($bon['can']['receive'])->toBeTrue()
        ->and(forbiddenKeys($bon, ['requested', 'sent', 'gap', 'changes', 'before', 'after']))->toBe([]);
});

it('réserve les quantités reçues aux agents du site et à la direction', function () {
    $this->seed(DemoSeeder::class);
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');
    $url = "/stocks/deliveries/{$received}";

    // L'historique a ses propres commentaires (demandes, refus), jamais celui de la réception.
    $central = propsFor('magasinier.central@paindore.demo', $url)['delivery'];
    expect(forbiddenKeys($central, ['received', 'damaged', 'damage_reason']))->toBe([])
        ->and($central)->not->toHaveKey('comment')
        ->and(collect($central['history'])->whereNotNull('comment')->all())->toBe([])
        ->and(propsFor('agent.site3@paindore.demo', $url)['delivery']['lines'][0]['received'])->toBe('55')
        ->and(propsFor('directeur@paindore.demo', $url)['delivery']['lines'][0])->toMatchArray(['received' => '55', 'gap' => '5']);

    // Un collègue du même site voit le reçu et son auteur, jamais l'envoyé ni l'écart.
    $site3 = (string) DB::table('sites')->where('code', 'SITE-03')->value('id');
    $colleague = (string) DB::table('users')->where('id', Fixtures::user('sales_agent', $site3))->value('email');
    $bon = propsFor($colleague, $url)['delivery'];
    expect($bon['lines'][0]['received'])->toBe('55')
        ->and($bon['received_by'])->toBe(DB::table('users')->where('email', 'agent.site3@paindore.demo')->value('name'))
        ->and(forbiddenKeys($bon['lines'], ['requested', 'sent', 'gap']))->toBe([])
        ->and(forbiddenKeys($bon['history'], ['changes', 'reason', 'comment']))->toBe([]);

    $visible = fn (string $email) => collect(propsFor($email, '/stocks/movements?type=transfer_in')['history']['rows'])->whereNotNull('quantity')
        ->reject(fn ($m) => str_contains((string) $m['reason'], 'BS-') || $m['reason'] === 'Mise en rayon')->count();
    expect($visible('achats@paindore.demo'))->toBe(0)
        ->and($visible('agent.site3@paindore.demo'))->toBe(4)
        ->and($visible($colleague))->toBe(4)
        ->and($visible('agent.site2@paindore.demo'))->toBe(0)
        ->and($visible('directeur@paindore.demo'))->toBe(4);
});

it('réserve les écarts et les alertes à la direction, sauf les péremptions et les écarts de fond pour le gérant, et la production pour son responsable', function () {
    $this->seed(DemoSeeder::class);
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');

    foreach (['magasinier.central@paindore.demo', 'agent.site3@paindore.demo'] as $email) {
        $props = propsFor($email, "/stocks/deliveries/{$received}");
        expect(forbiddenKeys($props, ['gap', 'alerts', 'open_count']))->toBe([])
            ->and(collect($props['navigation'])->pluck('screens')->flatten(1)->pluck('key')->all())->not->toContain('alerts');
        $this->get('/alerts')->assertForbidden();
        $this->get('/overview')->assertForbidden();
    }
    // Le gérant ouvre l'écran pour les seules péremptions et écarts de fond de son site : aucune autre alerte, même de son site.
    foreach (['gerant', 'gerant.site1'] as $name) {
        expect(propsFor("{$name}@paindore.demo", '/alerts')['alerts'])->toBe([]);
    }
    foreach (['achats', 'magasinier.central', 'boulanger', 'enfourneur', 'patissiere', 'laitier', 'caissiere'] as $name) {
        $this->actingAs(User::query()->where('email', "{$name}@paindore.demo")->firstOrFail())->get('/alerts')->assertForbidden();
    }
    expect(propsFor('directeur@paindore.demo', '/alerts')['alerts'])->toHaveCount(8);
    // Le responsable de production : il lit et traite la production de son site, ni livraisons ni caisse. L'écart de pain compté par SITE-03, sans production, reste à la direction.
    $gap = propsFor('responsable.production.site2@paindore.demo', '/alerts')['alerts'];
    expect($gap)->toHaveCount(1)->and($gap[0]['detail'])->toContain('80 envoyés, 78 reçus')->and($gap[0]['site'])->toStartWith('SITE-02');
    $production = propsFor('responsable.production@paindore.demo', '/alerts')['alerts'];
    expect(array_column($production, 'subject_type'))->toBe(array_fill(0, 3, 'production_batch'))
        ->and(array_unique(array_column($production, 'site')))->toBe(['SITE-01 · Unité de production et magasin général']);
    expect(array_unique(array_column($production, 'can_handle')))->toBe([true]);
    $this->post("/alerts/{$gap[0]['id']}/take")->assertForbidden();
    foreach (DB::table('alerts')->whereIn('type', ['gap', 'handover_gap'])->pluck('id') as $reserved) {
        $this->post("/alerts/{$reserved}/take")->assertForbidden();
        $this->post("/alerts/{$reserved}/close", ['comment' => 'Vu'])->assertForbidden();
    }
    expect(DB::table('alerts')->whereIn('type', ['gap', 'handover_gap'])->pluck('status')->all())->toBe(['new', 'new']);
    $this->post("/alerts/{$production[0]['id']}/take")->assertSessionHasNoErrors();
});

it('cache au gérant les quantités livrées par le producteur laitier, et ne lui montre que les demandes de son site', function () {
    $this->seed(DemoSeeder::class);
    $url = '/production/dairy-requests';
    foreach (['gerant' => 'SITE-02', 'gerant.site1' => 'SITE-01'] as $name => $site) {
        $props = propsFor("{$name}@paindore.demo", $url);
        expect(forbiddenKeys($props, ['delivered', 'sent']))->toBe([], $name)
            ->and($props['requests'])->toHaveCount(2)->and($props['toProduce'])->toBe([]);
        foreach ($props['requests'] as $request) {
            expect($request['site'])->toStartWith($site);
        }
        expect(forbiddenKeys(propsFor("{$name}@paindore.demo", '/production/arrivals')['arrivals'], ['sent']))->toBe([], $name);
    }
    // Le producteur ne voit que le validé, de tous les sites ; la direction voit tout.
    expect(array_unique(array_column(propsFor('laitier@paindore.demo', $url)['requests'], 'status')))->toEqualCanonicalizing(['approved', 'done'])
        ->and(propsFor('directeur@paindore.demo', $url)['requests'])->toHaveCount(4)
        ->and(allKeys(propsFor('directeur@paindore.demo', $url)))->toContain('delivered');
    foreach (['responsable.production', 'responsable.production.site2', 'patissiere', 'agent.site2', 'magasinier.central', 'caissiere'] as $name) {
        $this->actingAs(User::query()->where('email', "{$name}@paindore.demo")->firstOrFail())->get($url)->assertForbidden();
    }
});

it('réserve à la direction les seuils et les dépassements de production', function () {
    $this->seed(DemoSeeder::class);
    $low = DB::table('alerts')->where('type', 'low_yield')->value('subject_id');
    $private = ['low_yield', 'high_scrap', 'minimum', 'min_yield', 'expected', 'defaults', 'min_eps_per_bag'];

    foreach (['boulanger' => ['/production/yields', '/production/my-batches'], 'gerant.site1' => ['/production']] as $name => $urls) {
        foreach ([...$urls, "/production/batches/{$low}"] as $url) {
            expect(forbiddenKeys(propsFor("{$name}@paindore.demo", $url), $private))->toBe([], "{$name} {$url}");
        }
    }
    expect(propsFor('directeur@paindore.demo', "/production/batches/{$low}")['batch']['low_yield'])->toBeTrue();
});

it('ne montre une caisse bloquée au vendeur que sans attendu ni écart, et ses montants qu’au contrôleur du site et à la direction', function () {
    $this->seed(DemoSeeder::class);
    $money = ['expected_amount', 'gap_amount', 'final_amount'];
    foreach (['caissiere', 'boutiquier'] as $name) {
        foreach (['/home', '/shop/register', '/shop/sessions', '/shop/handovers'] as $url) {
            $props = propsFor("{$name}@paindore.demo", $url);
            expect(forbiddenKeys($props, $money))->toBe([], "{$name} {$url}");
        }
        expect(propsFor("{$name}@paindore.demo", '/shop/register')['blocked'])->toHaveCount(1);
    }
    expect(forbiddenKeys(propsFor('boutiquier@paindore.demo', '/shop/register')['blocked'], ['counted_amount']))->toBe([])
        ->and(forbiddenKeys(propsFor('gerant@paindore.demo', '/shop/sessions'), [...$money, 'counted_amount', 'entered_amount']))->toBe([]);

    expect(propsFor('controleur.site2@paindore.demo', '/shop/blocks')['blocks'])->toHaveCount(1)
        ->and(propsFor('controleur.site1@paindore.demo', '/shop/blocks')['blocks'])->toBe([])
        ->and(propsFor('controleur.site3@paindore.demo', '/shop/blocks')['blocks'])->toBe([])
        ->and(allKeys(propsFor('directeur@paindore.demo', '/shop/blocks')))->toContain('expected_amount', 'gap_amount');
    $site = propsFor('controleur.site1@paindore.demo', '/alerts')['alerts'];
    expect(array_column($site, 'type'))->toBe(['handover_gap'])
        ->and(array_column(propsFor('controleur.site2@paindore.demo', '/alerts')['alerts'], 'type'))->toBe(['cash_gap']);
    foreach (['gerant', 'caissiere', 'responsable.production', 'achats'] as $name) {
        $this->actingAs(User::query()->where('email', "{$name}@paindore.demo")->firstOrFail())->get('/shop/blocks')->assertForbidden();
    }
});
