<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_are_sent_to_their_home_page()
    {
        $this->actingAs($user = User::factory()->create());

        // Sans vue Direction : page d'accueil (le tableau de bord DG est réservé).
        $this->get('/dashboard')->assertRedirect('/home');
        $this->get('/home')->assertOk();
    }
}
