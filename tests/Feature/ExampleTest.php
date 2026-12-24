<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_sends_guests_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->followingRedirects()->get('/')->assertOk()->assertSee('Log in');
    }

    public function test_home_sends_admins_to_the_admin_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/')
            ->assertRedirect('/admin/dashboard');
    }

    public function test_home_sends_customers_to_the_customer_dashboard(): void
    {
        $this->actingAs(User::factory()->customer()->create())
            ->get('/')
            ->assertRedirect('/user/dashboard');
    }
}
