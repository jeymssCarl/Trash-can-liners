<?php

namespace Tests\Feature;

use App\Filament\Pages\Profile;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Administrators\Pages\ListAdministrators;
use App\Models\Inquiry;
use App\Models\SiteSetting;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AdminAccountManager;
use App\Services\InquiryManager;
use App\Services\SiteSettingsManager;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class SettingsAndAccountTest extends DatabaseTestCase
{
    private const INITIAL_PASSWORD = 'InitialAdminPass1234!';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Filament::setCurrentPanel('admin');
        $this->admin = User::factory()->create([
            'name' => 'Original Admin',
            'email' => 'original@example.test',
            'password' => self::INITIAL_PASSWORD,
            'is_admin' => true,
        ]);
        $this->actingAs($this->admin);
    }

    public function test_company_settings_start_empty_persist_as_singleton_and_survive_refresh(): void
    {
        $this->assertDatabaseCount('site_settings', 0);
        $this->get('/admin/settings')->assertOk()->assertSeeText('Website settings');

        $payload = [
            'company_name' => '  Dirt Cheap Trash Can Liners  ',
            'short_description' => 'Commercial and retail trash can liners.',
            'company_email' => 'sales@example.test',
            'contact_number' => '+1 555-0123',
            'business_address' => "100 Supply Way\nSuite 200",
            'business_hours' => 'Mon–Fri, 8:00 AM–5:00 PM',
            'logo_alt_text' => 'Company logo',
            'facebook_url' => 'https://facebook.com/example-liners',
            'instagram_url' => 'https://instagram.com/exampleliners',
            'linkedin_url' => 'https://linkedin.com/company/example-liners',
        ];

        Livewire::test(Settings::class)
            ->fillForm($payload)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Website settings saved');

        $this->assertDatabaseCount('site_settings', 1);
        $setting = SiteSetting::current();
        $this->assertSame(SiteSetting::SINGLETON_KEY, $setting->singleton_key);
        $this->assertSame('Dirt Cheap Trash Can Liners', $setting->company_name);
        $this->assertSame('sales@example.test', $setting->company_email);
        $this->assertSame('https://facebook.com/example-liners', $setting->facebook_url);

        // Reloading the page fills the persisted values, and saving again updates the same singleton row.
        Livewire::test(Settings::class)
            ->assertSchemaStateSet([
                'company_name' => 'Dirt Cheap Trash Can Liners',
                'company_email' => 'sales@example.test',
                'facebook_url' => 'https://facebook.com/example-liners',
            ])
            ->fillForm(['facebook_url' => '   ', 'company_name' => 'Updated Company Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount('site_settings', 1);
        $this->assertSame('Updated Company Name', SiteSetting::current()->company_name);
        $this->assertNull(SiteSetting::current()->facebook_url);
    }

    public function test_settings_validation_rejects_invalid_emails_urls_and_injected_fields(): void
    {
        Livewire::test(Settings::class)
            ->fillForm([
                'company_name' => str_repeat('A', 201),
                'company_email' => 'not-an-email',
                'facebook_url' => 'javascript:alert(1)',
                'instagram_url' => 'ftp://invalid.example.test',
                'linkedin_url' => 'not a url',
                'short_description' => str_repeat('x', 501),
            ])
            ->call('save')
            ->assertHasFormErrors([
                'company_name',
                'company_email',
                'facebook_url',
                'instagram_url',
                'linkedin_url',
                'short_description',
            ]);

        $this->assertDatabaseCount('site_settings', 0);

        foreach ([
            ['logo_path' => 'products/1/hijack.png'],
            ['singleton_key' => 2],
        ] as $tampered) {
            try {
                app(SiteSettingsManager::class)->save($tampered);
                $this->fail('Tampered internal field must be rejected.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_settings_logo_upload_replacement_removal_validation_and_concurrency_check(): void
    {
        $disk = Storage::disk('public');
        $first = UploadedFile::fake()->image('logo.png', 120, 60);

        $saved = app(SiteSettingsManager::class)->save([
            'company_name' => 'Logo Test',
            'logo' => $first,
            'logo_alt_text' => 'Primary logo',
        ]);

        $this->assertNotNull($saved->logo_path);
        $this->assertStringStartsWith('site/', $saved->logo_path);
        $disk->assertExists($saved->logo_path);

        // Stale revision cannot overwrite newer settings (both text-only and logo changes).
        $stalePage = Livewire::test(Settings::class);
        $updatedName = app(SiteSettingsManager::class)->save([
            'company_name' => 'Logo V1.5',
            'logo' => $saved->logo_path,
        ], SiteSettingsManager::revision($saved));

        $stalePage->fillForm(['company_name' => 'Stale Overwrite'])
            ->call('save')
            ->assertHasFormErrors(['company_name']);
        $this->assertSame('Logo V1.5', SiteSetting::current()->company_name);

        $second = UploadedFile::fake()->image('logo-v2.webp', 120, 60);
        $updated = app(SiteSettingsManager::class)->save([
            'company_name' => 'Logo V2',
            'logo' => $second,
        ], SiteSettingsManager::revision($updatedName));

        $disk->assertMissing($saved->logo_path);
        $disk->assertExists($updated->logo_path);

        // Disguised or arbitrary logo paths are rejected while keeping existing logo intact.
        foreach ([
            UploadedFile::fake()->createWithContent('bad.png', 'not an image'),
            UploadedFile::fake()->createWithContent('wrong.jpg', $first->get()),
            'products/99/foreign.png',
        ] as $badLogo) {
            try {
                app(SiteSettingsManager::class)->save(['logo' => $badLogo]);
                $this->fail('Invalid logo input must be rejected.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.logo', $error->errors());
            }
        }
        $disk->assertExists($updated->logo_path);

        // Clearing logo removes the file cleanly.
        $cleared = app(SiteSettingsManager::class)->save([
            'company_name' => 'Logo V2',
            'logo' => null,
        ]);
        $this->assertNull($cleared->logo_path);
        $disk->assertMissing($updated->logo_path);
    }

    public function test_admin_profile_updates_name_requires_current_password_for_email_and_enforces_uniqueness(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.test', 'is_admin' => true]);

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSeeText('Administrator profile')
            ->assertSeeText('Original Admin')
            ->assertSeeText('original@example.test');

        // Updating name only succeeds without current password.
        Livewire::test(Profile::class)
            ->fillForm(['name' => 'Updated Admin Name', 'email' => 'original@example.test'], 'profileForm')
            ->call('saveProfile')
            ->assertHasNoFormErrors([], 'profileForm')
            ->assertNotified('Profile updated');

        $this->assertSame('Updated Admin Name', $this->admin->refresh()->name);

        // Changing email without current password or with wrong password fails.
        Livewire::test(Profile::class)
            ->fillForm([
                'name' => 'Updated Admin Name',
                'email' => 'new-email@example.test',
                'current_password' => '',
            ], 'profileForm')
            ->call('saveProfile')
            ->assertHasFormErrors(['current_password'], 'profileForm');

        Livewire::test(Profile::class)
            ->fillForm([
                'name' => 'Updated Admin Name',
                'email' => 'new-email@example.test',
                'current_password' => 'WrongPassword123456!',
            ], 'profileForm')
            ->call('saveProfile')
            ->assertHasFormErrors(['current_password'], 'profileForm');

        // Duplicate email (case-insensitive) fails even with correct current password.
        Livewire::test(Profile::class)
            ->fillForm([
                'name' => 'Updated Admin Name',
                'email' => strtoupper($other->email),
                'current_password' => self::INITIAL_PASSWORD,
            ], 'profileForm')
            ->call('saveProfile')
            ->assertHasFormErrors(['email'], 'profileForm');

        $this->assertSame('original@example.test', $this->admin->refresh()->email);

        // Valid email change with correct current password succeeds and normalizes lowercase.
        Livewire::test(Profile::class)
            ->fillForm([
                'name' => 'Updated Admin Name',
                'email' => '  New.Admin@Example.Test  ',
                'current_password' => self::INITIAL_PASSWORD,
            ], 'profileForm')
            ->call('saveProfile')
            ->assertHasNoFormErrors([], 'profileForm');

        $this->assertSame('new.admin@example.test', $this->admin->refresh()->email);
    }

    public function test_password_change_verifies_current_password_strength_and_hashing(): void
    {
        // Reject wrong current password, weak password, mismatched confirmation, same password, and >72 bytes.
        Livewire::test(Profile::class)
            ->fillForm([
                'current_password' => 'WrongPassword123456!',
                'password' => 'StrongNewPass987654!',
                'password_confirmation' => 'StrongNewPass987654!',
            ], 'passwordForm')
            ->call('savePassword')
            ->assertHasFormErrors(['current_password'], 'passwordForm');

        foreach ([
            ['short', 'short'],
            ['alllowercase12345678', 'alllowercase12345678'],
            ['NoNumbersPasswordHere!', 'NoNumbersPasswordHere!'],
            [self::INITIAL_PASSWORD, self::INITIAL_PASSWORD],
            ['StrongNewPass987654!', 'MismatchPass987654!'],
            ['Aa1'.str_repeat('x', 70), 'Aa1'.str_repeat('x', 70)],
        ] as [$newPass, $confirm]) {
            Livewire::test(Profile::class)
                ->fillForm([
                    'current_password' => self::INITIAL_PASSWORD,
                    'password' => $newPass,
                    'password_confirmation' => $confirm,
                ], 'passwordForm')
                ->call('savePassword')
                ->assertHasFormErrors(['password'], 'passwordForm');
        }

        $this->assertTrue(Hash::check(self::INITIAL_PASSWORD, $this->admin->refresh()->password));

        // Valid strong password succeeds and hashes securely.
        $nextPassword = 'RotatedAdminPass2026!9';
        Livewire::test(Profile::class)
            ->fillForm([
                'current_password' => self::INITIAL_PASSWORD,
                'password' => $nextPassword,
                'password_confirmation' => $nextPassword,
            ], 'passwordForm')
            ->call('savePassword')
            ->assertHasNoFormErrors([], 'passwordForm')
            ->assertNotified('Password updated');

        $this->admin->refresh();
        $this->assertNotSame($nextPassword, $this->admin->password);
        $this->assertTrue(Hash::check($nextPassword, $this->admin->password));
        $this->assertFalse(Hash::check(self::INITIAL_PASSWORD, $this->admin->password));

        // Verify login works with the new password and rejects the old one.
        auth()->logout();
        Livewire::test(Login::class)
            ->fillForm(['email' => $this->admin->email, 'password' => self::INITIAL_PASSWORD])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $this->admin->email, 'password' => $nextPassword])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect();
    }

    public function test_admin_account_management_creates_protects_and_safely_deletes_secondary_admins(): void
    {
        $this->assertSame($this->admin->id, UserPolicy::originalAdminId());
        $this->assertFalse(Gate::allows('delete', $this->admin));

        // Create a secondary admin via Filament modal action.
        Livewire::test(ListAdministrators::class)
            ->assertSeeText('Original Admin')
            ->assertSeeText('Original administrator')
            ->callAction('addAdministrator', data: [
                'name' => 'Staff Admin',
                'email' => 'staff@example.test',
                'password' => 'StaffAdminPass2026!1',
                'password_confirmation' => 'StaffAdminPass2026!1',
                'current_password' => 'WrongPassword123456!',
            ])
            ->assertHasActionErrors(['current_password']);

        $this->assertDatabaseCount('users', 1);

        Livewire::test(ListAdministrators::class)
            ->callAction('addAdministrator', data: [
                'name' => 'Staff Admin',
                'email' => 'Staff@Example.Test',
                'password' => 'StaffAdminPass2026!1',
                'password_confirmation' => 'StaffAdminPass2026!1',
                'current_password' => self::INITIAL_PASSWORD,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Administrator account created');

        $staff = User::where('email', 'staff@example.test')->sole();
        $this->assertTrue($staff->is_admin);
        $this->assertFalse($staff->isFillable('is_admin'));
        $this->assertTrue(Hash::check('StaffAdminPass2026!1', $staff->password));

        // Staff Admin cannot delete Original Admin or themselves.
        $this->actingAs($staff);
        $this->assertFalse(Gate::allows('delete', $this->admin));
        $this->assertFalse(Gate::allows('delete', $staff));
        $this->assertFalse(Gate::allows('update', $this->admin));

        // Staff Admin writes an inquiry note -> now protected from deletion too.
        $inquiry = Inquiry::factory()->create();
        $note = app(InquiryManager::class)->addNote($inquiry, ['note' => 'Authored by staff']);

        $this->actingAs($this->admin);
        $this->assertFalse(Gate::allows('delete', $staff));
        Livewire::test(ListAdministrators::class)
            ->assertActionHidden(TestAction::make(DeleteAction::getDefaultName())->table($this->admin))
            ->assertActionHidden(TestAction::make(DeleteAction::getDefaultName())->table($staff));

        // Once the note is removed, Original Admin can delete Staff Admin after confirming password.
        app(InquiryManager::class)->deleteNote($note);
        $this->assertTrue(Gate::allows('delete', $staff));

        Livewire::test(ListAdministrators::class)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($staff), data: [
                'current_password' => 'WrongPassword123456!',
            ])
            ->assertHasActionErrors(['current_password']);
        $this->assertModelExists($staff);

        Livewire::test(ListAdministrators::class)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($staff), data: [
                'current_password' => self::INITIAL_PASSWORD,
            ])
            ->assertHasNoActionErrors();

        $this->assertModelMissing($staff);
        $this->assertModelExists($this->admin);
    }

    public function test_guests_and_non_admins_cannot_access_settings_profile_or_administrators(): void
    {
        $urls = ['/admin/settings', '/admin/profile', '/admin/administrators'];

        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
        $this->get('/admin/register')->assertNotFound();
        $this->get('/register')->assertNotFound();

        $regular = User::factory()->create(['is_admin' => false, 'password' => self::INITIAL_PASSWORD])->refresh();
        $this->actingAs($regular);

        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->assertTrue(Gate::denies('viewAny', SiteSetting::class));
        $this->assertTrue(Gate::denies('create', SiteSetting::class));
        $this->assertTrue(Gate::denies('viewAny', User::class));
        $this->assertTrue(Gate::denies('create', User::class));
        $this->assertTrue(Gate::denies('update', $regular));
        $this->assertTrue(Gate::denies('delete', $this->admin));

        Livewire::test(Settings::class)->assertForbidden();
        Livewire::test(Profile::class)->assertForbidden();
        Livewire::test(ListAdministrators::class)->assertForbidden();

        foreach ([
            fn () => app(SiteSettingsManager::class)->save(['company_name' => 'Unauthorized']),
            fn () => app(AdminAccountManager::class)->updateProfile($regular, ['name' => 'Nope', 'email' => $regular->email]),
            fn () => app(AdminAccountManager::class)->changePassword($regular, [
                'current_password' => self::INITIAL_PASSWORD,
                'password' => 'EscalationPass2026!1',
                'password_confirmation' => 'EscalationPass2026!1',
            ]),
            fn () => app(AdminAccountManager::class)->createAdmin([
                'name' => 'Rogue Admin',
                'email' => 'rogue@example.test',
                'password' => 'RogueAdminPass2026!1',
                'password_confirmation' => 'RogueAdminPass2026!1',
                'current_password' => self::INITIAL_PASSWORD,
            ]),
            fn () => app(AdminAccountManager::class)->deleteAdmin($this->admin, self::INITIAL_PASSWORD),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Non-admin operation must throw AuthorizationException.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseCount('site_settings', 0);
        $this->assertModelExists($this->admin);
    }
}
