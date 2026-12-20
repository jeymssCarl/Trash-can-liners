<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Enums\ProductStatus;
use App\Filament\Pages\Profile;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Administrators\Pages\ListAdministrators;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Inquiries\Pages\ViewInquiry;
use App\Filament\Resources\Inquiries\RelationManagers\NotesRelationManager;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\DashboardStats;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class AdminIntegrationTest extends DatabaseTestCase
{
    private const ADMIN_PASSWORD = 'IntegrationAdminPass2026!';

    public function test_complete_cross_module_admin_dashboard_end_to_end_workflow(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Filament::setCurrentPanel('admin');

        $admin = User::factory()->create([
            'name' => 'Lead Administrator',
            'email' => 'lead@example.test',
            'password' => self::ADMIN_PASSWORD,
            'is_admin' => true,
        ]);

        // 1. Verify guest protection across all 7 admin modules before sign-in.
        $adminUrls = [
            '/admin',
            '/admin/categories',
            '/admin/products',
            '/admin/inquiries',
            '/admin/settings',
            '/admin/administrators',
            '/admin/profile',
        ];
        foreach ($adminUrls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        // 2. Sign in as administrator and check empty Dashboard state.
        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => self::ADMIN_PASSWORD])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        foreach ($adminUrls as $url) {
            $this->get($url)->assertOk();
        }

        $emptySummary = app(DashboardStats::class)->summary();
        $this->assertSame(0, $emptySummary['categories']['total']);
        $this->assertSame(0, $emptySummary['products']['total']);
        $this->assertSame(0, $emptySummary['inquiries']['total']);

        // 3. Category workflow: create, edit, deactivate, reactivate.
        Livewire::test(CreateCategory::class)
            ->fillForm(['categories' => [
                ['name' => 'Commercial Liners', 'description' => 'Heavy duty liners', 'sort_order' => 1, 'is_active' => true],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::sole();
        $originalSlug = $category->slug;

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->fillForm(['name' => 'Industrial Liners', 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($originalSlug, $category->refresh()->slug);
        $this->assertFalse($category->is_active);

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->fillForm(['is_active' => true])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($category->refresh()->is_active);

        // 4. Product workflow: create with sizes, specs, cover + additional photos, swap cover, publish, search/filter.
        Livewire::test(CreateProduct::class)
            ->fillForm([
                'products' => [[
                    'name' => '55-Gallon Drum Liner',
                    'category_id' => $category->id,
                    'short_description' => 'Extra strong drum liner.',
                    'description' => 'Full commercial specification text.',
                    'status' => ProductStatus::Draft->value,
                    'sort_order' => 1,
                    'is_featured' => true,
                    'sizes' => [
                        ['width' => '38', 'length' => '58', 'unit' => 'in'],
                    ],
                    'specifications' => [
                        ['specification_name' => 'Capacity', 'specification_value' => '55 gallons'],
                        ['specification_name' => 'Color', 'specification_value' => 'Black'],
                    ],
                    'cover_upload' => [UploadedFile::fake()->image('front.png', 100, 100)],
                    'cover_alt_text' => 'Front view',
                    'uploads' => [
                        UploadedFile::fake()->image('roll.webp', 100, 100),
                    ],
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::sole();
        $product->update(['sku' => 'DRUM-55']);
        [$firstImage, $secondImage] = $product->images;
        $this->assertTrue($firstImage->is_primary);
        $this->assertFalse($secondImage->is_primary);
        $this->assertFalse(Gate::allows('delete', $category));

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm([
                'status' => ProductStatus::Published->value,
                'cover_upload' => [$secondImage->image_path],
                'cover_alt_text' => 'Roll view',
                'gallery' => [
                    ['id' => $firstImage->id, 'file' => [$firstImage->image_path], 'alt_text' => 'Front view'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($product->refresh()->primaryImage->is($secondImage));
        $this->assertSame('DRUM-55', $product->sku);
        $this->assertSame(ProductStatus::Published, $product->status);

        Livewire::test(ListProducts::class)
            ->searchTable('DRUM-55')
            ->filterTable('status', ProductStatus::Published->value)
            ->filterTable('category', $category->id)
            ->assertCanSeeTableRecords([$product]);

        // 5. Inquiry & Quote workflow: quote referencing product + general inquiry, status, notes, Mark as Responded.
        $quote = Inquiry::factory()->quote()->create([
            'customer_name' => 'Taylor Brooks',
            'email' => 'taylor@example.test',
            'company_name' => 'Brooks Facilities',
            'message' => 'Need pricing for recurring cases.',
        ]);
        $quote->inquiryProducts()->create([
            'product_id' => $product->id,
            'requested_quantity' => '40.000',
            'quantity_unit' => 'cases',
            'additional_notes' => 'Deliver monthly.',
        ]);
        $general = Inquiry::factory()->create(['customer_name' => 'Pat Rivera']);

        $this->assertFalse(Gate::allows('delete', $product));

        Livewire::test(ViewInquiry::class, ['record' => $quote->id])
            ->callAction('updateStatus', data: ['status' => InquiryStatus::UnderReview->value])
            ->assertHasNoActionErrors()
            ->assertSeeText('Under Review');

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $quote, 'pageClass' => ViewInquiry::class])
            ->callAction(TestAction::make(CreateAction::getDefaultName())->table(), data: ['note' => 'Checked bulk stock availability.'])
            ->assertHasNoActionErrors();

        Livewire::test(ViewInquiry::class, ['record' => $quote->id])
            ->callAction('markResponded', data: ['note' => 'Emailed customer with quote details.'])
            ->assertHasNoActionErrors()
            ->assertSeeText('Responded');

        $this->assertSame(2, $quote->notes()->count());

        // 6. Dashboard statistics & activity workflow: verify live counts & distributions.
        $populated = app(DashboardStats::class)->summary();
        $this->assertSame(['total' => 1, 'published' => 1, 'draft' => 0], $populated['products']);
        $this->assertSame(['total' => 1, 'active' => 1, 'inactive' => 0], $populated['categories']);
        $this->assertSame([
            'total' => 2,
            'new' => 1,
            'under_review' => 0,
            'responded' => 1,
            'closed' => 0,
            'quote' => 1,
            'general' => 1,
        ], $populated['inquiries']);
        $this->assertTrue($populated['recent_added_products']->contains('id', $product->id));
        $this->assertTrue($populated['recent_received_inquiries']->contains('id', $quote->id));

        $this->get('/admin')
            ->assertOk()
            ->assertSeeText('55-Gallon Drum Liner')
            ->assertSeeText('Taylor Brooks')
            ->assertSeeText('Pat Rivera');

        // 7. Settings, Profile & Account Management workflow.
        Livewire::test(Settings::class)
            ->fillForm([
                'company_name' => 'Dirt Cheap Trash Can Liners',
                'company_email' => 'contact@example.test',
                'contact_number' => '+1 555-0155',
                'logo' => UploadedFile::fake()->image('brand.png', 160, 80),
                'logo_alt_text' => 'Brand mark',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = SiteSetting::current();
        $this->assertSame('Dirt Cheap Trash Can Liners', $setting->company_name);
        Storage::disk('public')->assertExists($setting->logo_path);

        Livewire::test(ListAdministrators::class)
            ->callAction('addAdministrator', data: [
                'name' => 'Assistant Admin',
                'email' => 'assistant@example.test',
                'password' => 'AssistantAdminPass2026!',
                'password_confirmation' => 'AssistantAdminPass2026!',
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertHasNoActionErrors();

        $assistant = User::where('email', 'assistant@example.test')->sole();
        $this->assertTrue($assistant->is_admin);

        // Delete secondary admin safely, update Lead Admin profile & rotate password.
        Livewire::test(ListAdministrators::class)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($assistant), data: [
                'current_password' => self::ADMIN_PASSWORD,
            ])
            ->assertHasNoActionErrors();
        $this->assertModelMissing($assistant);

        $rotatedPassword = 'NewLeadAdminPassword2026!';
        Livewire::test(Profile::class)
            ->fillForm(['name' => 'Lead Admin Updated', 'email' => $admin->email], 'profileForm')
            ->call('saveProfile')
            ->assertHasNoFormErrors([], 'profileForm')
            ->fillForm([
                'current_password' => self::ADMIN_PASSWORD,
                'password' => $rotatedPassword,
                'password_confirmation' => $rotatedPassword,
            ], 'passwordForm')
            ->call('savePassword')
            ->assertHasNoFormErrors([], 'passwordForm');

        // 8. Clean deletion chain: delete quote -> product unlocks -> delete product (and files) -> category unlocks -> delete category.
        Livewire::test(ViewInquiry::class, ['record' => $quote->id])
            ->mountAction(DeleteAction::class)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertModelMissing($quote);
        $this->assertDatabaseCount('inquiry_products', 0);
        $this->assertDatabaseCount('inquiry_notes', 0);
        $this->assertTrue(Gate::allows('delete', $product));

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->mountAction(DeleteAction::class)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertModelMissing($product);
        Storage::disk('public')->assertMissing([$firstImage->image_path, $secondImage->image_path]);
        Storage::disk('public')->assertExists($setting->logo_path);
        $this->assertTrue(Gate::allows('delete', $category));

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->mountAction(DeleteAction::class)
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertModelMissing($category);

        // Dashboard statistics reflect deletions cleanly.
        $afterDeletions = app(DashboardStats::class)->summary();
        $this->assertSame(0, $afterDeletions['products']['total']);
        $this->assertSame(0, $afterDeletions['categories']['total']);
        $this->assertSame(1, $afterDeletions['inquiries']['total']);

        // 9. Public endpoint stays isolated from admin/customer data, and new password logs in cleanly.
        $this->post('/admin/logout')->assertRedirect();
        $this->assertGuest();

        $this->get('/')
            ->assertOk()
            ->assertDontSeeText('Checked bulk stock availability.')
            ->assertDontSeeText($general->inquiry_reference)
            ->assertDontSeeText('taylor@example.test');

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => $rotatedPassword])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect();
    }
}
