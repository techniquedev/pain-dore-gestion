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
            'GET|HEAD admin/products',
            'GET|HEAD admin/products/{product}',
            'GET|HEAD admin/recipes/create',
            'GET|HEAD admin/recipes/{code}',
            'GET|HEAD admin/recipes/{code}/new-version',
            'GET|HEAD admin/roles',
            'GET|HEAD admin/sites',
            'GET|HEAD admin/users',
            'GET|HEAD admin/users/create',
            'GET|HEAD confirm-password',
            'GET|HEAD dashboard',
            'GET|HEAD forgot-password',
            'GET|HEAD home',
            'GET|HEAD login',
            'GET|HEAD overview',
            'GET|HEAD reset-password/{token}',
            'GET|HEAD sanctum/csrf-cookie',
            'GET|HEAD settings/password',
            'GET|HEAD settings/profile',
            'GET|HEAD stocks',
            'GET|HEAD stocks/movements',
            'GET|HEAD storage/{path}',
            'GET|HEAD up',
            'GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS /',
            'GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS settings',
            'PATCH settings/profile',
            'POST admin/categories',
            'POST admin/products/{product}/prices',
            'POST admin/products/{product}/reference-cost',
            'POST admin/recipes',
            'POST admin/sites',
            'POST admin/sites/{site}/deactivate',
            'POST admin/sites/{site}/reactivate',
            'POST admin/users',
            'POST admin/users/{user}/deactivate',
            'POST admin/users/{user}/reactivate',
            'POST admin/users/{user}/unlock',
            'POST admin/warehouses',
            'POST admin/warehouses/{warehouse}/deactivate',
            'POST admin/warehouses/{warehouse}/reactivate',
            'POST confirm-password',
            'POST forgot-password',
            'POST login',
            'POST logout',
            'POST reset-password',
            'POST stocks/minimums',
            'POST stocks/movements',
            'PUT admin/products/{product}',
            'PUT admin/sites/{site}',
            'PUT admin/warehouses/{warehouse}',
            'PUT settings/password',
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
