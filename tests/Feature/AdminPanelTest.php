<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\AdminLogin;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class AdminPanelTest extends DatabaseTestCase
{
    private const SECTIONS = [
        '/admin' => 'Dashboard',
        '/admin/products' => 'Products',
        '/admin/categories' => 'Categories',
        '/admin/inquiries' => 'Inquiries',
    ];

    public function test_visitors_must_sign_in_and_cannot_register(): void
    {
        foreach (array_keys(self::SECTIONS) as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->get('/admin/login')->assertOk()->assertDontSee('Register');
        $this->get('/admin/register')->assertNotFound();
        $this->get('/register')->assertNotFound();
    }

    public function test_admin_login_page_renders_split_screen_brand_experience_without_unapproved_auth_links(): void
    {
        $response = $this->get('/admin/login');

        $response
            ->assertOk()
            ->assertSee('admin-login-shell')
            ->assertSeeText('Dirt Cheap Trash Can Liners')
            ->assertSeeText('Welcome back')
            ->assertSeeText('Sign in to manage your business.')
            ->assertSeeText('The right liner for every bin.')
            ->assertSeeText('Back to website')
            ->assertSeeText(now()->year.' Dirt Cheap Trash Can Liners')
            ->assertSee('images/admin/login-liner-showcase.webp', false)
            ->assertSee('images/admin/login-liner-showcase-sm.webp', false)
            ->assertSee('images/admin/login-liner-showcase.jpg', false)
            ->assertDontSee('Register')
            ->assertDontSee('Forgot password')
            ->assertDontSee('Continue with Google');

        $this->assertFileExists(public_path('images/admin/login-liner-showcase.webp'));
        $this->assertFileExists(public_path('images/admin/login-liner-showcase-sm.webp'));
        $this->assertFileExists(public_path('images/admin/login-liner-showcase.jpg'));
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

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => $user->email, 'password' => $password])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_admin_login_validates_empty_invalid_and_incorrect_credentials_and_throttles_abuse(): void
    {
        $admin = User::factory()->create([
            'email' => 'ops-admin@example.test',
            'password' => Str::password(24),
            'is_admin' => true,
        ]);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => '', 'password' => ''])
            ->call('authenticate')
            ->assertHasFormErrors(['email' => 'required', 'password' => 'required']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'not-an-email', 'password' => 'SomePass123!'])
            ->call('authenticate')
            ->assertHasFormErrors(['email' => 'email']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => $admin->email, 'password' => 'WrongPassword123!'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'missing-account@example.test', 'password' => 'WrongPassword123!'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        // Exhaust the 5-per-minute throttle limit and verify 6th attempt stays guest without authenticating.
        for ($attempt = 0; $attempt < 4; $attempt++) {
            Livewire::test(AdminLogin::class)
                ->fillForm(['email' => $admin->email, 'password' => 'WrongPassword123!'])
                ->call('authenticate');
        }

        $this->assertGuest();
    }

    public function test_an_admin_can_sign_in_with_remember_me_open_all_sections_and_sign_out(): void
    {
        $password = Str::password(24);
        $admin = User::factory()->create(['password' => $password, 'is_admin' => true]);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => $admin->email, 'password' => $password, 'remember' => true])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->refresh()->getRememberToken());

        foreach (self::SECTIONS as $url => $title) {
            $this->get($url)
                ->assertOk()
                ->assertSeeText($title)
                ->assertSeeText('Log out')
                ->assertDontSee('admin-login-shell');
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
