<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\AdminProfile;
use App\Livewire\User\UserDashboard;
use App\Livewire\User\UserProfile;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleBasedAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    // 1 + 2. Admin can log in and is redirected to the admin dashboard.
    public function test_admin_can_login_and_is_redirected_to_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect('/admin/dashboard');

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSeeLivewire(AdminDashboard::class)
            ->assertSee('Admin Dashboard');
    }

    // 3. Customer cannot access the admin area.
    public function test_customer_cannot_access_admin_routes(): void
    {
        $customer = User::factory()->customer()->create();

        $this->actingAs($customer)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($customer)->get('/admin/profile')->assertForbidden();
    }

    // 4 + 5. Customer can log in and is redirected to the customer dashboard.
    public function test_customer_can_login_and_is_redirected_to_customer_dashboard(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->post('/login', [
            'email' => $customer->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($customer);
        $response->assertRedirect('/user/dashboard');

        $this->get('/user/dashboard')
            ->assertOk()
            ->assertSeeLivewire(UserDashboard::class)
            ->assertSee('My Account');
    }

    // 6. Admin cannot access the customer-only area.
    public function test_admin_cannot_access_customer_routes(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/user/dashboard')->assertForbidden();
        $this->actingAs($admin)->get('/user/profile')->assertForbidden();
    }

    // 7. Guests are redirected to login from every protected route.
    #[DataProvider('protectedRoutes')]
    public function test_guests_are_redirected_to_login(string $uri): void
    {
        $this->get($uri)->assertRedirect('/login');
        $this->assertGuest();
    }

    public static function protectedRoutes(): array
    {
        return [
            'admin dashboard' => ['/admin/dashboard'],
            'admin profile' => ['/admin/profile'],
            'user dashboard' => ['/user/dashboard'],
            'user profile' => ['/user/profile'],
            'breeze dashboard' => ['/dashboard'],
            'breeze profile' => ['/profile'],
        ];
    }

    // 8. A role submitted through the public registration form is ignored.
    public function test_customer_cannot_register_as_admin(): void
    {
        $response = $this->post('/register', [
            'name' => 'Sneaky User',
            'email' => 'sneaky@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'admin',
        ]);

        $user = User::where('email', 'sneaky@example.com')->firstOrFail();

        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/user/dashboard');
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Mass Assign',
            'email' => 'mass@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->assertSame(UserRole::Customer, $user->fresh()->role);
    }

    public function test_new_users_default_to_customer_role(): void
    {
        $this->post('/register', [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'customer']);
    }

    // 9. Logout works for both roles, invalidates the session and locks the areas again.
    #[DataProvider('roles')]
    public function test_logout_works_for_each_role(string $role, string $dashboard): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);

        $response = $this->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
        $this->get($dashboard)->assertRedirect('/login');
    }

    public static function roles(): array
    {
        return [
            'admin' => ['admin', '/admin/dashboard'],
            'customer' => ['customer', '/user/dashboard'],
        ];
    }

    public function test_login_regenerates_the_session(): void
    {
        $user = User::factory()->create();

        $this->startSession();
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_logout_regenerates_the_csrf_token(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->startSession();
        $before = session()->token();

        $this->post('/logout');

        $this->assertNotSame($before, session()->token());
    }

    // Guest-only pages send logged-in users to their own dashboard.
    #[DataProvider('roles')]
    public function test_authenticated_users_cannot_see_login_or_register(string $role, string $dashboard): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        $this->actingAs($user)->get('/login')->assertRedirect($dashboard);
        $this->actingAs($user)->get('/register')->assertRedirect($dashboard);
    }

    // Breeze's /dashboard keeps working and forwards to the role's dashboard.
    #[DataProvider('roles')]
    public function test_breeze_dashboard_forwards_to_role_dashboard(string $role, string $dashboard): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect($dashboard);
    }

    public function test_customer_redirected_from_admin_link_lands_on_own_dashboard_after_login(): void
    {
        $customer = User::factory()->customer()->create();

        $this->get('/admin/dashboard')->assertRedirect('/login');

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertRedirect('/user/dashboard');
    }

    public function test_admin_redirected_from_admin_link_returns_there_after_login(): void
    {
        $admin = User::factory()->admin()->create();

        $this->get('/admin/profile')->assertRedirect('/login');

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin/profile');
    }

    // Profile management (Livewire).
    #[DataProvider('profileComponents')]
    public function test_profile_information_can_be_updated(string $role, string $component, string $uri): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        $this->actingAs($user)->get($uri)->assertOk()->assertSeeLivewire($component);

        Livewire::actingAs($user)
            ->test($component)
            ->assertSet('name', $user->name)
            ->set('name', 'Updated Name')
            ->set('email', 'updated@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertDispatched('profile-updated');

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('updated@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame($role, $user->role->value);
    }

    #[DataProvider('profileComponents')]
    public function test_password_can_be_updated(string $role, string $component): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        Livewire::actingAs($user)
            ->test($component)
            ->set('current_password', 'password')
            ->set('password', 'new-Password-123')
            ->set('password_confirmation', 'new-Password-123')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSet('password', '');

        $this->assertTrue(Hash::check('new-Password-123', $user->fresh()->password));
    }

    #[DataProvider('profileComponents')]
    public function test_wrong_current_password_is_rejected(string $role, string $component): void
    {
        $user = User::factory()->state(['role' => $role])->create();

        Livewire::actingAs($user)
            ->test($component)
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-Password-123')
            ->set('password_confirmation', 'new-Password-123')
            ->call('updatePassword')
            ->assertHasErrors(['current_password']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_email_must_be_unique_on_profile_update(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UserProfile::class)
            ->set('email', 'taken@example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors(['email' => 'unique']);
    }

    public static function profileComponents(): array
    {
        return [
            'admin' => ['admin', AdminProfile::class, '/admin/profile'],
            'customer' => ['customer', UserProfile::class, '/user/profile'],
        ];
    }

    // Admin seeder.
    public function test_admin_seeder_creates_admin_and_is_idempotent(): void
    {
        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(1, User::where('email', 'admin@example.com')->count());

        $admin = User::where('email', 'admin@example.com')->first();
        $this->assertSame('Admin', $admin->name);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue(Hash::check('Admin@123456', $admin->password));

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Admin@123456'])
            ->assertRedirect('/admin/dashboard');
    }

    public function test_database_seeder_can_run_twice(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(1, User::where('email', 'admin@example.com')->count());
        $this->assertSame(1, User::where('email', 'test@example.com')->count());
    }
}
