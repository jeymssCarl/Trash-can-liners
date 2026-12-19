<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const SECTIONS = [
        '/admin' => 'Dashboard',
        '/admin/products' => 'Products',
        '/admin/categories' => 'Categories',
        '/admin/inquiries' => 'Inquiries',
    ];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Run php -d extension=pdo_sqlite vendor/bin/phpunit for isolated database tests.');
        }
    }

    public function test_visitors_must_sign_in_and_cannot_register(): void
    {
        foreach (array_keys(self::SECTIONS) as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->get('/admin/login')->assertOk()->assertDontSee('Register');
        $this->get('/admin/register')->assertNotFound();
        $this->get('/register')->assertNotFound();
    }

    public function test_regular_users_cannot_open_any_admin_section(): void
    {
        $user = User::factory()->create()->refresh();
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->isFillable('is_admin'));

        $this->actingAs($user);
        foreach (array_keys(self::SECTIONS) as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_the_login_form_rejects_non_admins_even_with_a_valid_password(): void
    {
        $password = Str::password(24);
        $user = User::factory()->create(['password' => $password]);
        Filament::setCurrentPanel('admin');

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => $password])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_an_admin_can_sign_in_open_all_sections_and_sign_out(): void
    {
        $password = Str::password(24);
        $admin = User::factory()->create(['password' => $password, 'is_admin' => true]);
        Filament::setCurrentPanel('admin');

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => $password])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        foreach (self::SECTIONS as $url => $title) {
            $this->get($url)->assertOk()->assertSeeText($title)->assertSeeText('Log out');
        }

        $this->post('/admin/logout')->assertRedirect();
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_first_admin_command_hashes_the_password_and_refuses_to_create_a_second_admin(): void
    {
        $password = Str::password(24);
        $this->artisan('app:create-admin')
            ->expectsQuestion('Name', 'Test Administrator')
            ->expectsQuestion('Email address', 'admin@example.test')
            ->expectsQuestion('New website password', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();

        $admin = User::sole();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check($password, $admin->password));

        $this->artisan('app:create-admin')->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }
}
