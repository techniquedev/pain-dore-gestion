<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TagOfflineUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * PWA : en-tête d'identité pour les caches hors connexion, routes inchangées, fichiers produits par
 * le build (manifeste, service worker). Les tests du service worker lui-même sont dans tests/js.
 */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_responses_name_the_user_for_the_offline_caches(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/home');

        $response->assertOk();
        $response->assertHeader(TagOfflineUser::HEADER, (string) $user->getAuthIdentifier());
    }

    public function test_guest_pages_carry_no_user_so_the_service_worker_purges_offline_data(): void
    {
        $this->get('/login')->assertOk()->assertHeaderMissing(TagOfflineUser::HEADER);
    }

    public function test_logout_response_carries_no_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/logout')
            ->assertRedirect()
            ->assertHeaderMissing(TagOfflineUser::HEADER);
    }

    public function test_proxies_are_not_trusted_unless_configured(): void
    {
        config(['app.trusted_proxies' => null]);
        $this->get('/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'demo.example'])
            ->assertOk()
            ->assertDontSee('https://demo.example', false);

        config(['app.trusted_proxies' => '*']);
        $this->get('/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'demo.example'])
            ->assertOk()
            ->assertSee('https://demo.example', false);
    }

    public function test_routes_are_unchanged(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
            ->sort()
            ->values()
            ->all();

        $expected = [
            'DELETE admin/products/{product}',
            'DELETE login/pin/{account}',
            'GET|HEAD admin/products',
            'GET|HEAD admin/products/{product}',
            'GET|HEAD admin/products/{product}/photo',
            'GET|HEAD admin/recipes/create',
            'GET|HEAD admin/recipes/{code}',
            'GET|HEAD admin/recipes/{code}/new-version',
            'GET|HEAD admin/roles',
            'GET|HEAD admin/sites',
            'GET|HEAD admin/users',
            'GET|HEAD admin/users/create',
            'GET|HEAD alerts',
            'GET|HEAD confirm-password',
            'GET|HEAD dashboard',
            'GET|HEAD forgot-password',
            'GET|HEAD home',
            'GET|HEAD login',
            'GET|HEAD overview',
            'GET|HEAD production',
            'GET|HEAD production/arrivals',
            'GET|HEAD production/batches/{batch}',
            'GET|HEAD production/batches/{batch}/bake',
            'GET|HEAD production/batches/{batch}/scraps/{scrap}/photo',
            'GET|HEAD production/dairy-requests',
            'GET|HEAD production/dispatch',
            'GET|HEAD production/expiries',
            'GET|HEAD production/kneading',
            'GET|HEAD production/materials',
            'GET|HEAD production/my-batches',
            'GET|HEAD production/orders',
            'GET|HEAD production/oven',
            'GET|HEAD production/requests',
            'GET|HEAD production/run',
            'GET|HEAD production/scraps',
            'GET|HEAD production/stock',
            'GET|HEAD production/targets',
            'GET|HEAD production/todo',
            'GET|HEAD production/yields',
            'GET|HEAD reset-password/{token}',
            'GET|HEAD sanctum/csrf-cookie',
            'GET|HEAD settings/password',
            'GET|HEAD settings/profile',
            'GET|HEAD shop/blocks',
            'GET|HEAD shop/handovers',
            'GET|HEAD shop/my-sales',
            'GET|HEAD shop/register',
            'GET|HEAD shop/sales',
            'GET|HEAD shop/sales/{sale}',
            'GET|HEAD shop/sales/{sale}/print',
            'GET|HEAD shop/sessions',
            'GET|HEAD shop/sessions/{session}/report',
            'GET|HEAD stocks',
            'GET|HEAD stocks/counts',
            'GET|HEAD stocks/deliveries',
            'GET|HEAD stocks/deliveries/{delivery}',
            'GET|HEAD stocks/deliveries/{delivery}/lines/{line}/photo',
            'GET|HEAD stocks/deliveries/{delivery}/print',
            'GET|HEAD stocks/evolution',
            'GET|HEAD stocks/issues',
            'GET|HEAD stocks/movements',
            'GET|HEAD stocks/shelf',
            'GET|HEAD storage/{path}',
            'GET|HEAD up',
            'GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS /',
            'GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS settings',
            'PATCH settings/profile',
            'POST admin/categories',
            'POST admin/products',
            'POST admin/products/{product}/archive',
            'POST admin/products/{product}/prices',
            'POST admin/products/{product}/reference-cost',
            'POST admin/products/{product}/restore',
            'POST admin/recipes',
            'POST admin/sites',
            'POST admin/sites/{site}/deactivate',
            'POST admin/sites/{site}/reactivate',
            'POST admin/users',
            'POST admin/users/{user}/deactivate',
            'POST admin/users/{user}/reactivate',
            'POST admin/users/{user}/unlock',
            'POST alerts/{alert}/close',
            'POST alerts/{alert}/take',
            'POST confirm-password',
            'POST demo/account',
            'POST forgot-password',
            'POST login',
            'POST login/pin',
            'POST logout',
            'POST production/batches/{batch}/bake',
            'POST production/batches/{batch}/dispatch',
            'POST production/batches/{batch}/hand',
            'POST production/batches/{batch}/receive',
            'POST production/dairy-requests',
            'POST production/dairy-requests/{dairyRequest}/approve',
            'POST production/dairy-requests/{dairyRequest}/cancel',
            'POST production/dairy-requests/{dairyRequest}/close',
            'POST production/dairy-requests/{dairyRequest}/refuse',
            'POST production/dispatches/{dispatch}/receive',
            'POST production/kneading',
            'POST production/materials/{issue}/confirm',
            'POST production/materials/{issue}/refuse',
            'POST production/orders',
            'POST production/orders/lines/{line}/ready',
            'POST production/orders/{order}/cancel',
            'POST production/requests',
            'POST production/requests/{materialRequest}/cancel',
            'POST production/run',
            'POST production/targets',
            'POST production/thresholds',
            'POST reset-password',
            'POST shop/handovers/{handover}/confirm',
            'POST shop/register/close',
            'POST shop/register/open',
            'POST shop/remittances/sites/{site}',
            'POST shop/remittances/{remittance}/confirm',
            'POST shop/sales',
            'POST shop/sales/{sale}/cancel',
            'POST shop/sessions/{session}/close',
            'POST shop/sessions/{session}/explanation',
            'POST shop/sessions/{session}/handover',
            'POST shop/sessions/{session}/release',
            'POST stocks/counts',
            'POST stocks/counts/{count}/cancel',
            'POST stocks/counts/{count}/validate',
            'POST stocks/deliveries',
            'POST stocks/deliveries/{delivery}/cancel',
            'POST stocks/deliveries/{delivery}/change-request',
            'POST stocks/deliveries/{delivery}/change-request/accept',
            'POST stocks/deliveries/{delivery}/change-request/refuse',
            'POST stocks/deliveries/{delivery}/receive',
            'POST stocks/deliveries/{delivery}/send',
            'POST stocks/issues',
            'POST stocks/minimums',
            'POST stocks/movements',
            'POST stocks/shelf',
            'POST stocks/shelf/move',
            'PUT admin/products/{product}',
            'PUT admin/sites/{site}',
            'PUT production/orders/{order}',
            'PUT settings/password',
            'PUT stocks/deliveries/{delivery}',
            'PUT storage/{path}',
        ];
        sort($expected);

        $this->assertSame($expected, $routes, 'La PWA ne doit ajouter ni retirer aucune route (la page hors connexion est statique).');
    }

    public function test_build_produces_a_valid_manifest_and_a_service_worker(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $workerPath = public_path('sw.js');
        if (! is_file($manifestPath) || ! is_file($workerPath)) {
            if (getenv('CI') !== false) {
                $this->fail('npm run build doit produire public/manifest.webmanifest et public/sw.js.');
            }
            $this->markTestSkipped('Build absent : lancer npm run build.');
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($manifest);
        $this->assertSame('Le Pain Doré — Gestion', $manifest['name']);
        $this->assertSame('Pain Doré', $manifest['short_name']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#122238', $manifest['theme_color']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        $worker = (string) file_get_contents($workerPath);
        $this->assertStringContainsString('sw-data.js', $worker, 'le service worker importe la gestion hors connexion');
        $this->assertStringContainsString('offline.html', $worker, 'la page hors connexion est précachée');
        $this->assertMatchesRegularExpression('#build/assets/app-[^"]+\.js#', $worker, 'le shell JS est précaché');
    }
}
