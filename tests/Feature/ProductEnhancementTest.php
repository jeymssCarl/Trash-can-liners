<?php

namespace Tests\Feature;

use App\Enums\CurrencyCode;
use App\Enums\ProductStatus;
use App\Enums\SizeUnit;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ProductEditor;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Resources\Events\RecordCreated;
use Filament\Resources\Events\RecordSaved;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Tests\DatabaseTestCase;

class ProductEnhancementTest extends DatabaseTestCase
{
    private Category $category;

    private Category $secondCategory;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
        $this->category = Category::factory()->create(['name' => 'Heavy Duty Liners']);
        $this->secondCategory = Category::factory()->create(['name' => 'Clear Liners']);
    }

    private function photo(string $name = 'cover.png', int $width = 80, int $height = 60): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    private function entry(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Standard Liner',
            'category_id' => $this->category->id,
            'price' => '19.95',
            'status' => ProductStatus::Draft->value,
            'sort_order' => 0,
            'is_featured' => false,
            'sizes' => [],
            'specifications' => [],
            'cover_upload' => [],
            'cover_alt_text' => null,
            'uploads' => [],
        ];
    }

    private function makeProductWithPhotos(string $name, array $extra = []): Product
    {
        return app(ProductEditor::class)->save(new Product, $this->entry([
            'name' => $name,
            'cover_upload' => $this->photo('cover.png'),
            'cover_alt_text' => "{$name} cover",
            'uploads' => [$this->photo('gallery.jpg')],
        ] + $extra));
    }

    // -------------------------------------------------------------------------
    // PRODUCT TABLE & DELETION (Test Scenarios 01 - 15)
    // -------------------------------------------------------------------------

    public function test_individual_delete_action_confirmation_cancel_and_confirm(): void
    {
        $target = $this->makeProductWithPhotos('Removable Liner');
        $keeper = $this->makeProductWithPhotos('Unrelated Liner');
        $targetPaths = $target->images->pluck('image_path')->all();
        $keeperPaths = $keeper->images->pluck('image_path')->all();

        // Mount table Delete action (cancel by not calling mounted action): product & files stay intact.
        $page = Livewire::test(ListProducts::class)
            ->assertActionVisible(TestAction::make(DeleteAction::getDefaultName())->table($target))
            ->mountAction(TestAction::make(DeleteAction::getDefaultName())->table($target))
            ->assertActionMounted(TestAction::make(DeleteAction::getDefaultName())->table($target));

        $mounted = $page->instance()->getMountedAction();
        $this->assertSame('Delete product?', $mounted->getModalHeading());
        $this->assertSame('Are you sure you want to delete "Removable Liner"?', $mounted->getModalDescription());
        $this->assertStringNotContainsString('Are you sure you would like to do this?', (string) $mounted->getModalDescription());
        $this->assertSame('Delete product', $mounted->getModalSubmitActionLabel());
        $modalHtml = $mounted->getModalContent()->render();
        $this->assertStringContainsString('sizes, specifications, and photos, will be permanently removed.', $modalHtml);
        $this->assertStringContainsString('This action cannot be undone.', $modalHtml);

        $this->assertModelExists($target);
        Storage::disk('public')->assertExists($targetPaths);

        // Confirm individual deletion: only target and its files are deleted.
        $page->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Product deleted successfully.');

        $this->assertModelMissing($target);
        $this->assertModelExists($keeper);
        Storage::disk('public')->assertMissing($targetPaths);
        Storage::disk('public')->assertExists($keeperPaths);
    }

    public function test_selection_controls_toolbar_bulk_delete_cancel_and_confirm(): void
    {
        $a = $this->makeProductWithPhotos('Alpha Liner');
        $b = $this->makeProductWithPhotos('Beta Liner');
        $c = $this->makeProductWithPhotos('Gamma Liner');
        $keeper = $this->makeProductWithPhotos('Keeper Liner');
        $linked = $this->makeProductWithPhotos('Quoted Liner');
        Inquiry::factory()->quote()->create()->inquiryProducts()->create(['product_id' => $linked->id]);

        $page = Livewire::test(ListProducts::class)
            ->assertSeeText('Delete selected')
            ->assertActionVisible(TestAction::make(DeleteAction::getDefaultName())->table($a))
            ->assertActionHidden(TestAction::make(DeleteAction::getDefaultName())->table($linked));

        // Zero selection warns cleanly and does not open bulk deletion.
        $page->call('openBulkDeleteModal', [])
            ->assertNotified('Select at least one eligible product to delete.');

        // Select 3 eligible products + open bulk delete modal (cancel path leaves all intact).
        $page->call('openBulkDeleteModal', [$a->id, $b->id, $c->id])
            ->assertActionMounted('bulkDelete');

        $mountedBulk = $page->instance()->getMountedAction();
        $this->assertSame('Delete 3 products?', $mountedBulk->getModalHeading());
        $this->assertSame('You are about to delete 3 selected products.', $mountedBulk->getModalDescription());
        $this->assertStringNotContainsString('Are you sure you would like to do this?', (string) $mountedBulk->getModalDescription());
        $this->assertSame('Delete 3 products', $mountedBulk->getModalSubmitActionLabel());
        $bulkModalHtml = $mountedBulk->getModalContent()->render();
        $this->assertStringContainsString('Alpha Liner', $bulkModalHtml);
        $this->assertStringContainsString('Beta Liner', $bulkModalHtml);
        $this->assertStringContainsString('Gamma Liner', $bulkModalHtml);
        $this->assertStringContainsString('Review the selected products before continuing.', $bulkModalHtml);
        $this->assertStringContainsString('This action cannot be undone.', $bulkModalHtml);

        $this->assertDatabaseCount('products', 5);

        // Confirm bulk deletion: 3 deleted atomically, keeper & linked remain completely intact.
        $deletedPaths = collect([$a, $b, $c])->flatMap(fn (Product $p) => $p->images->pluck('image_path'))->all();
        $keptPaths = collect([$keeper, $linked])->flatMap(fn (Product $p) => $p->images->pluck('image_path'))->all();

        $page->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('3 products deleted successfully.');

        $this->assertModelMissing($a);
        $this->assertModelMissing($b);
        $this->assertModelMissing($c);
        $this->assertModelExists($keeper);
        $this->assertModelExists($linked);
        Storage::disk('public')->assertMissing($deletedPaths);
        Storage::disk('public')->assertExists($keptPaths);
    }

    public function test_current_page_select_all_excludes_ineligible_records_and_reconciles_on_filter_search_sort_and_pagination(): void
    {
        $products = collect(range(1, 12))->map(fn (int $i) => Product::factory()->for($this->category)->create([
            'name' => sprintf('Liner %02d', $i),
            'created_at' => now()->subMinutes($i),
        ]));
        $linkedOnPage1 = $products[0];
        Inquiry::factory()->quote()->create()->inquiryProducts()->create(['product_id' => $linkedOnPage1->id]);

        $page = Livewire::test(ListProducts::class);

        // Select current page only: page 1 has 10 records, 1 is inquiry-linked => 9 eligible keys.
        $table = $page->instance()->getTable();
        $this->assertTrue($table->isSelectionEnabled());
        $this->assertTrue($table->selectsCurrentPageOnly());
        $this->assertTrue($table->shouldDeselectAllRecordsWhenFiltered());
        $this->assertFalse($table->isRecordSelectable($linkedOnPage1));
        $this->assertTrue($table->isRecordSelectable($products[1]));

        // Verify search, filter, sort, per-page, and page changes dispatch deselectAllTableRecords to clear stale selections.
        $page->searchTable('Liner 02')
            ->assertDispatched('deselectAllTableRecords');

        $page->searchTable('')
            ->filterTable('status', ProductStatus::Draft->value)
            ->assertDispatched('deselectAllTableRecords');

        $page->resetTableFilters()
            ->sortTable('name', 'asc')
            ->assertDispatched('deselectAllTableRecords');

        $page->call('gotoPage', 2)
            ->assertDispatched('deselectAllTableRecords');

        // Deleting all records on page 2 reconciles back to page 1 cleanly.
        $page2Records = $products->slice(10, 2);
        $page->call('openBulkDeleteModal', $page2Records->pluck('id')->all())
            ->callMountedAction()
            ->assertNotified('2 products deleted successfully.');
        $this->assertSame(1, $page->get('paginators.page'));
    }

    public function test_bulk_delete_detects_stale_selection_and_rolls_back_on_inquiry_conflict(): void
    {
        $a = $this->makeProductWithPhotos('First Batch');
        $b = $this->makeProductWithPhotos('Second Batch');
        $c = $this->makeProductWithPhotos('Third Batch');
        $allPaths = collect([$a, $b, $c])->flatMap(fn (Product $p) => $p->images->pluck('image_path'))->all();

        // Stale selection: product B is edited after the modal opened -> abort with 0 deletions.
        $page = Livewire::test(ListProducts::class)
            ->call('openBulkDeleteModal', [$a->id, $b->id, $c->id])
            ->assertActionMounted('bulkDelete');

        $b->update(['name' => 'Edited Concurrently']);

        $page->callMountedAction()
            ->assertNotified('Bulk deletion cancelled');

        $this->assertDatabaseCount('products', 3);
        Storage::disk('public')->assertExists($allPaths);

        // Inquiry-linked rollback: product C becomes linked after modal opens -> 0 partial deletions.
        $page2 = Livewire::test(ListProducts::class)
            ->call('openBulkDeleteModal', [$a->id, $b->id, $c->id])
            ->assertActionMounted('bulkDelete');

        Inquiry::factory()->quote()->create()->inquiryProducts()->create(['product_id' => $c->id]);

        $page2->callMountedAction()
            ->assertNotified('Bulk deletion cancelled');

        $this->assertDatabaseCount('products', 3);
        Storage::disk('public')->assertExists($allPaths);

        // Missing record in selection -> abort all-or-nothing.
        try {
            app(ProductEditor::class)->deleteMany([
                $a->id => ProductEditor::revision($a),
                999999 => 'missing',
            ]);
            $this->fail('Missing record must abort bulk deletion.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('selection', $error->errors());
        }
        $this->assertModelExists($a);
    }

    public function test_unauthorized_users_cannot_run_single_or_bulk_product_deletions(): void
    {
        $product = $this->makeProductWithPhotos('Protected Liner');
        $revision = ProductEditor::revision($product);

        $nonAdmin = User::factory()->create(['is_admin' => false]);
        $this->actingAs($nonAdmin);

        Livewire::test(ListProducts::class)->assertForbidden();

        try {
            app(ProductEditor::class)->delete($product, $revision);
            $this->fail('Non-admin must not delete product.');
        } catch (AuthorizationException) {
            $this->assertModelExists($product);
        }

        try {
            app(ProductEditor::class)->deleteMany([$product->id => $revision]);
            $this->fail('Non-admin must not bulk delete products.');
        } catch (AuthorizationException) {
            $this->assertModelExists($product);
        }
    }

    // -------------------------------------------------------------------------
    // CURRENCY & PRICING (Test Scenarios 16 - 21)
    // -------------------------------------------------------------------------

    public function test_currency_configuration_formatting_and_price_preservation(): void
    {
        // Default state: no official currency assumed.
        $this->assertNull(SiteSetting::businessCurrency());

        // Create products with decimal price, zero price, and blank price.
        Livewire::test(CreateProduct::class)
            ->assertSeeText('Price (Currency unset)')
            ->fillForm([
                'products' => [
                    $this->entry(['name' => 'Decimal Liner', 'price' => '24.95']),
                    $this->entry(['name' => 'Zero Liner', 'price' => '0.00']),
                    $this->entry(['name' => 'Unpriced Liner', 'price' => '']),
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $decimal = Product::where('name', 'Decimal Liner')->sole();
        $zero = Product::where('name', 'Zero Liner')->sole();
        $blank = Product::where('name', 'Unpriced Liner')->sole();

        $this->assertSame('24.95', $decimal->price);
        $this->assertSame('0.00', $zero->price);
        $this->assertNull($blank->price);
        $this->assertSame('24.95', $decimal->formattedPrice(null));
        $this->assertSame('0.00', $zero->formattedPrice(null));
        $this->assertNull($blank->formattedPrice(null));

        // Configure USD in Website Settings: existing numeric prices stay untouched (no conversion).
        Livewire::test(Settings::class)
            ->fillForm(['currency_code' => 'INVALID'])
            ->call('save')
            ->assertHasFormErrors(['currency_code'])
            ->fillForm(['currency_code' => CurrencyCode::USD->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(CurrencyCode::USD, SiteSetting::businessCurrency());
        $this->assertSame('24.95', $decimal->refresh()->price);
        $this->assertSame('$24.95', $decimal->formattedPrice(SiteSetting::businessCurrency()));
        $this->assertSame('$0.00', $zero->formattedPrice(SiteSetting::businessCurrency()));

        Livewire::test(ListProducts::class)
            ->assertSeeText('Price (USD)')
            ->assertSeeText('$24.95')
            ->assertSeeText('$0.00');

        Livewire::test(CreateProduct::class)->assertSeeText('Price (USD)');
        Livewire::test(EditProduct::class, ['record' => $decimal->id])->assertSeeText('Price (USD)');

        // Switch to PHP: still zero conversion, symbol updates cleanly.
        Livewire::test(Settings::class)
            ->fillForm(['currency_code' => CurrencyCode::PHP->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('24.95', $decimal->refresh()->price);
        $this->assertSame('₱24.95', $decimal->formattedPrice(SiteSetting::businessCurrency()));
        Livewire::test(ListProducts::class)
            ->assertSeeText('Price (PHP)')
            ->assertSeeText('₱24.95');
    }

    public function test_invalid_monetary_values_are_rejected(): void
    {
        foreach (['-0.01', '-50', 'abc', '12.345', '10000000000'] as $badPrice) {
            try {
                app(ProductEditor::class)->save(new Product, $this->entry(['price' => $badPrice]));
                $this->fail("Invalid price [{$badPrice}] should be rejected.");
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.price', $error->errors());
            }
        }
        $this->assertDatabaseCount('products', 0);
    }

    // -------------------------------------------------------------------------
    // PRODUCT SIZES & SKU PRESERVATION (Test Scenarios 22 - 29)
    // -------------------------------------------------------------------------

    public function test_sizes_create_multiple_remove_middle_edit_and_display_in_table(): void
    {
        // Create single-size product & multi-size product (with 5 sizes for "+3 more").
        Livewire::test(CreateProduct::class)
            ->assertDontSeeText('SKU')
            ->assertSeeText('Available Sizes')
            ->fillForm([
                'products' => [
                    $this->entry([
                        'name' => 'Single Size Bag',
                        'sizes' => [
                            ['width' => '12', 'length' => '12', 'unit' => SizeUnit::Inches->value],
                        ],
                    ]),
                    $this->entry([
                        'name' => 'Multi Size Bag',
                        'sizes' => [
                            ['width' => '12', 'length' => '12', 'unit' => SizeUnit::Inches->value],
                            ['width' => '15.5', 'length' => '18.25', 'unit' => SizeUnit::Inches->value],
                            ['width' => '24', 'length' => '24', 'unit' => SizeUnit::Inches->value],
                            ['width' => '30', 'length' => '36', 'unit' => SizeUnit::Inches->value],
                            ['width' => '60', 'length' => '90', 'unit' => SizeUnit::Centimeters->value],
                        ],
                    ]),
                    $this->entry([
                        'name' => 'No Size Bag',
                        'sizes' => [],
                    ]),
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $single = Product::where('name', 'Single Size Bag')->sole();
        $multi = Product::where('name', 'Multi Size Bag')->sole();
        $none = Product::where('name', 'No Size Bag')->sole();

        $this->assertSame(['12 × 12 in'], $single->sizes->map->formatted()->all());
        $this->assertSame([
            '12 × 12 in',
            '15.5 × 18.25 in',
            '24 × 24 in',
            '30 × 36 in',
            '60 × 90 cm',
        ], $multi->sizes->map->formatted()->all());
        $this->assertCount(0, $none->sizes);

        // Table shows Sizes column with badges, "+3 more", and empty state without visible SKU column.
        Livewire::test(ListProducts::class)
            ->assertSeeText('Sizes')
            ->assertSeeText('12 × 12 in')
            ->assertSeeText('15.5 × 18.25 in')
            ->assertSeeText('+3 more');

        // Edit product: remove middle size entry, edit another, verify remaining preserved & existing SKU untouched.
        $multi->update(['sku' => 'LEGACY-SKU-900']);
        $savedSizes = $multi->sizes()->get()->values();

        Livewire::test(EditProduct::class, ['record' => $multi->id])
            ->assertDontSeeText('SKU')
            ->fillForm([
                'sizes' => [
                    ['id' => $savedSizes[0]->id, 'width' => '12', 'length' => '12', 'unit' => 'in'],
                    // Skip middle entries (index 1 & 2)
                    ['id' => $savedSizes[3]->id, 'width' => '33', 'length' => '40', 'unit' => 'in'],
                    ['id' => $savedSizes[4]->id, 'width' => '60', 'length' => '90', 'unit' => 'cm'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('LEGACY-SKU-900', $multi->refresh()->sku);
        $this->assertSame(['12 × 12 in', '33 × 40 in', '60 × 90 cm'], $multi->sizes()->get()->map->formatted()->all());

        // Internal SKU remains searchable even though the visible SKU column is replaced by Sizes.
        Livewire::test(ListProducts::class)
            ->searchTable('LEGACY-SKU-900')
            ->assertCanSeeTableRecords([$multi])
            ->assertCanNotSeeTableRecords([$single, $none]);
    }

    public function test_invalid_incomplete_and_duplicate_size_entries_are_rejected(): void
    {
        $cases = [
            [['width' => '0', 'length' => '12', 'unit' => 'in']],
            [['width' => '-5', 'length' => '12', 'unit' => 'in']],
            [['width' => '12', 'length' => '', 'unit' => 'in']],
            [['width' => '12', 'length' => '12', 'unit' => 'mm']],
            [
                ['width' => '12', 'length' => '12', 'unit' => 'in'],
                ['width' => '12.00', 'length' => '12.0', 'unit' => 'in'],
            ],
        ];

        foreach ($cases as $badSizes) {
            try {
                app(ProductEditor::class)->save(new Product, $this->entry(['sizes' => $badSizes]));
                $this->fail('Invalid or duplicate sizes must be rejected.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_sizes', 0);
    }

    // -------------------------------------------------------------------------
    // COVER IMAGE & ADDITIONAL GALLERY IMAGES (Test Scenarios 30 - 38)
    // -------------------------------------------------------------------------

    public function test_separate_cover_and_gallery_uploads_reordering_promotion_and_legacy_compatibility(): void
    {
        // Create with explicit Cover Image + 2 Additional Images.
        Livewire::test(CreateProduct::class)
            ->assertSeeText('Cover Image')
            ->assertSeeText('Additional Images')
            ->fillForm([
                'products' => [$this->entry([
                    'name' => 'Gallery Liner',
                    'cover_upload' => [$this->photo('main.png')],
                    'cover_alt_text' => 'Main box view',
                    'uploads' => [
                        $this->photo('side.jpg'),
                        $this->photo('detail.webp'),
                    ],
                ])],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::sole();
        $cover = $product->primaryImage;
        $gallery = $product->images()->where('is_primary', false)->get()->values();
        $this->assertNotNull($cover);
        $this->assertSame('Main box view', $cover->alt_text);
        $this->assertCount(2, $gallery);
        $this->assertTrue($product->displayImage()->is($cover));

        // Reorder gallery images on EditProduct: Cover Image MUST remain unchanged.
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm([
                'gallery' => [
                    ['id' => $gallery[1]->id, 'file' => [$gallery[1]->image_path], 'alt_text' => 'Detail shot'],
                    ['id' => $gallery[0]->id, 'file' => [$gallery[0]->image_path], 'alt_text' => 'Side shot'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertTrue($product->primaryImage->is($cover));
        $reorderedGallery = $product->images()->where('is_primary', false)->get()->values();
        $this->assertSame([$gallery[1]->id, $gallery[0]->id], $reorderedGallery->pluck('id')->all());
        $this->assertSame(['Detail shot', 'Side shot'], $reorderedGallery->pluck('alt_text')->all());

        // Promote first gallery image to Cover Image via the built-in "Set as cover" action.
        $editPage = Livewire::test(EditProduct::class, ['record' => $product->id]);
        $galleryKeys = array_keys($editPage->get('data.gallery'));
        $editPage->call('mountAction', 'promoteToCover', ['item' => $galleryKeys[0]], ['schemaComponent' => 'form.gallery'])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertTrue($product->primaryImage->is($gallery[1]));
        $this->assertSame('Detail shot', $product->primaryImage->alt_text);
        $this->assertTrue($product->images()->where('is_primary', false)->pluck('id')->contains($cover->id));

        // Remove a gallery image and verify its file is cleaned up while cover & other gallery remain.
        $removedPath = $gallery[0]->image_path;
        $remainingGallery = $product->images()->where('is_primary', false)->where('id', $cover->id)->sole();
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm([
                'gallery' => [
                    ['id' => $remainingGallery->id, 'file' => [$remainingGallery->image_path], 'alt_text' => $remainingGallery->alt_text],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertMissing($removedPath);
        Storage::disk('public')->assertExists([$product->primaryImage->image_path, $remainingGallery->image_path]);
    }

    public function test_cover_upload_rejects_invalid_and_oversized_files_and_fallback_thumbnail_works(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('bad.png', 'not-an-image'),
            $this->photo('too-big.png')->size(2049),
            UploadedFile::fake()->image('too-wide.png', 6001, 20),
            UploadedFile::fake()->createWithContent('wrong.jpg', $this->photo('a.png')->get()),
        ] as $invalid) {
            try {
                app(ProductEditor::class)->save(new Product, $this->entry(['cover_upload' => $invalid]));
                $this->fail('Invalid cover upload must be rejected.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.cover_upload', $error->errors());
            }
        }
        $this->assertDatabaseCount('products', 0);
        $this->assertEmpty(Storage::disk('public')->allFiles());

        // Fallback thumbnail: product with NO cover image but 2 additional images uses first gallery image for listing display.
        $galleryOnly = app(ProductEditor::class)->save(new Product, $this->entry([
            'name' => 'Fallback Photo Bag',
            'uploads' => [$this->photo('first.png'), $this->photo('second.png')],
        ]));

        $this->assertNull($galleryOnly->primaryImage);
        $this->assertNotNull($galleryOnly->displayImage());
        $this->assertTrue($galleryOnly->displayImage()->is($galleryOnly->images->first()));

        // Duplicate image path protection: database unique index prevents cross-product image path sharing,
        // and ProductPhotos::discardObsolete() refuses to delete any file still referenced in product_images.
        $other = Product::factory()->for($this->category)->create();
        $sharedPath = $galleryOnly->images->first()->image_path;
        $this->expectException(UniqueConstraintViolationException::class);
        $other->images()->create([
            'image_path' => $sharedPath,
            'sort_order' => 0,
            'is_primary' => true,
        ]);
    }

    // -------------------------------------------------------------------------
    // MULTIPLE PRODUCT CREATION & ROLLBACK (Test Scenarios 39 - 55)
    // -------------------------------------------------------------------------

    public function test_multiple_product_creation_add_remove_confirmation_dynamic_count_and_five_independent_products(): void
    {
        $page = Livewire::test(CreateProduct::class)
            ->assertSeeText('Create')
            ->assertSeeText('Add another product')
            ->assertDontSeeText('Create & create another');

        $firstKey = array_key_first($page->get('data.products'));
        $context = ['schemaComponent' => 'form.products'];

        // Blank initial form has no unsaved changes.
        $this->assertFalse($page->instance()->hasUnsavedChanges());

        $page->set("data.products.{$firstKey}.name", 'Product Alpha')
            ->call('mountAction', 'add', [], $context)
            ->assertDispatched('product-added')
            ->assertSeeText('Create 2 products')
            ->call('mountAction', 'add', [], $context)
            ->assertSeeText('Create 3 products');

        $this->assertTrue($page->instance()->hasUnsavedChanges());

        [$k1, $k2, $k3] = array_keys($page->get('data.products'));
        $this->assertSame($firstKey, $k1);

        // New cards start with clean independent defaults.
        $page->assertSet("data.products.{$k2}.name", null)
            ->assertSet("data.products.{$k2}.status", ProductStatus::Draft->value)
            ->assertSet("data.products.{$k2}.sort_order", 0)
            ->assertSet("data.products.{$k2}.is_featured", false);

        // Removing an untouched middle entry removes immediately without confirmation modal.
        $page->set("data.products.{$k3}.name", 'Product Gamma')
            ->call('mountAction', 'delete', ['item' => $k2], $context)
            ->assertSeeText('Create 2 products')
            ->assertSet("data.products.{$k1}.name", 'Product Alpha')
            ->assertSet("data.products.{$k3}.name", 'Product Gamma');

        // Removing a dirty entry opens confirmation modal; confirming removes it and preserves remaining entry.
        $page->call('mountAction', 'delete', ['item' => $k3], $context)
            ->assertSet("data.products.{$k3}.name", 'Product Gamma');
        $mountedRemove = $page->instance()->getMountedAction();
        $this->assertNotNull($mountedRemove);
        $this->assertSame('Remove this unsaved product?', $mountedRemove->getModalHeading());
        $page->call('callMountedAction')
            ->assertDontSeeText('Create 2 products')
            ->assertSet("data.products.{$k1}.name", 'Product Alpha');

        $this->assertCount(1, $page->get('data.products'));
        $this->assertDatabaseCount('products', 0);

        // Create 5 completely independent products with distinct categories, prices, sizes, specs, and images.
        $events = [];
        Event::listen([RecordCreated::class, RecordSaved::class], function ($event) use (&$events): void {
            $this->assertSame(0, DB::transactionLevel());
            $events[] = [$event::class, $event->getRecord()->id];
        });

        $batch = [];
        foreach (range(1, 5) as $i) {
            $batch[] = [
                'name' => "Batch Liner {$i}",
                'category_id' => $i % 2 === 1 ? $this->category->id : $this->secondCategory->id,
                'price' => number_format($i * 10.25, 2, '.', ''),
                'short_description' => "Short summary {$i}",
                'description' => "Full details {$i}",
                'status' => $i % 2 === 1 ? ProductStatus::Published->value : ProductStatus::Draft->value,
                'sort_order' => $i,
                'is_featured' => $i === 1,
                'sizes' => [
                    ['width' => (string) (10 + $i), 'length' => (string) (14 + $i), 'unit' => $i % 2 === 1 ? 'in' : 'cm'],
                ],
                'specifications' => [
                    ['specification_name' => 'Thickness', 'specification_value' => "{$i}.0 mil"],
                ],
                'cover_upload' => [$this->photo("cover-{$i}.png")],
                'cover_alt_text' => "Cover {$i}",
                'uploads' => [$this->photo("extra-{$i}.jpg")],
            ];
        }

        $submitPage = Livewire::test(CreateProduct::class)
            ->fillForm(['products' => $batch])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('5 products created successfully.')
            ->assertRedirect(ProductResource::getUrl());

        $this->assertDatabaseCount('products', 5);
        $this->assertDatabaseCount('product_sizes', 5);
        $this->assertDatabaseCount('product_specifications', 5);
        $this->assertDatabaseCount('product_images', 10);
        $this->assertCount(10, array_unique($events, SORT_REGULAR));

        // Rapid repeat call after completion is guarded by $isCreating and does not create duplicates.
        $submitPage->call('create');
        $this->assertDatabaseCount('products', 5);

        // Verify each product owns strictly its own independent data & isolated image directory.
        foreach (range(1, 5) as $i) {
            $p = Product::where('name', "Batch Liner {$i}")->sole();
            $this->assertSame($i % 2 === 1 ? $this->category->id : $this->secondCategory->id, $p->category_id);
            $this->assertSame(number_format($i * 10.25, 2, '.', ''), $p->price);
            $this->assertSame([($i + 10).' × '.($i + 14).' '.($i % 2 === 1 ? 'in' : 'cm')], $p->sizes->map->formatted()->all());
            $this->assertSame("{$i}.0 mil", $p->specifications->sole()->specification_value);
            $this->assertStringStartsWith("products/{$p->id}/", $p->primaryImage->image_path);
            $this->assertSame("Cover {$i}", $p->primaryImage->alt_text);
            $this->assertCount(1, $p->images()->where('is_primary', false)->get());
        }
    }

    public function test_batch_validation_failure_creates_no_partial_records_or_orphaned_images(): void
    {
        $page = Livewire::test(CreateProduct::class)
            ->set('data.products', [
                'one' => $this->entry([
                    'name' => 'Valid First Liner',
                ]),
                'two' => $this->entry([
                    'name' => '  ',
                    'price' => '-5',
                    'sizes' => [
                        ['width' => '12', 'length' => '12', 'unit' => 'in'],
                        ['width' => '12.0', 'length' => '12.00', 'unit' => 'in'],
                    ],
                ]),
                'three' => $this->entry([
                    'name' => 'Valid Third Liner',
                ]),
            ])
            ->set('data.products.one.cover_upload', [$this->photo('first.png')]);

        $page->call('create')
            ->assertHasFormErrors([
                'products.two.name',
                'products.two.price',
            ])
            ->assertDispatched('form-validation-error')
            ->assertNoRedirect()
            ->assertSet('data.products.one.name', 'Valid First Liner')
            ->assertSet('data.products.three.name', 'Valid Third Liner');

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_images', 0);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_database_failure_during_batch_rolls_back_db_and_new_images_without_touching_existing_files(): void
    {
        $existing = $this->makeProductWithPhotos('Existing Catalog Liner');
        $existingFiles = $existing->images->pluck('image_path')->all();

        Event::fake([RecordCreated::class, RecordSaved::class]);

        Product::creating(function (Product $product): void {
            if ($product->name === 'Trigger Failure') {
                throw new RuntimeException('Simulated database interruption');
            }
        });

        $page = Livewire::test(CreateProduct::class)
            ->set('data.products', [
                'one' => $this->entry([
                    'name' => 'First Before Crash',
                ]),
                'two' => $this->entry([
                    'name' => 'Trigger Failure',
                ]),
            ])
            ->set('data.products.one.cover_upload', [$this->photo('before-crash.png')])
            ->set('data.products.one.uploads', [$this->photo('before-crash-extra.jpg')]);

        $page->call('create')
            ->assertNotified('No products were created.')
            ->assertNoRedirect()
            ->assertSet('isCreating', false)
            ->assertSet('data.products.one.name', 'First Before Crash');

        // Only the pre-existing product and its files survive; zero orphaned files or partial records remain.
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_images', 2);
        $this->assertEqualsCanonicalizing($existingFiles, Storage::disk('public')->allFiles());
        Event::assertNotDispatched(RecordCreated::class);
        Event::assertNotDispatched(RecordSaved::class);

        // Fix the second entry and retry cleanly.
        $page->set('data.products.two.name', 'Recovered Second Liner')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('2 products created successfully.');

        $this->assertDatabaseCount('products', 3);
    }

    public function test_cancel_with_unsaved_changes_edit_isolation_and_public_route_compatibility(): void
    {
        $tmpUpload = TemporaryUploadedFile::fake()->image('temp-cancel.png', 40, 40);
        $page = Livewire::test(CreateProduct::class);
        $key = array_key_first($page->get('data.products'));
        $page->set("data.products.{$key}.name", 'Unsaved Draft')
            ->set("data.products.{$key}.cover_upload", [$tmpUpload]);

        $this->assertTrue($page->instance()->hasUnsavedChanges());
        $page->call('mountAction', 'cancel', [], ['schemaComponent' => 'content.form-actions']);
        $mountedCancel = $page->instance()->getMountedAction();
        $this->assertNotNull($mountedCancel);
        $this->assertSame('Discard unsaved products?', $mountedCancel->getModalHeading());
        $page->callMountedAction()
            ->assertRedirect(ProductResource::getUrl());
        $this->assertDatabaseCount('products', 0);

        // EditProduct does NOT expose multi-product creation controls and isolates edits strictly to one record.
        $p1 = $this->makeProductWithPhotos('Product One');
        $p2 = $this->makeProductWithPhotos('Product Two');

        Livewire::test(EditProduct::class, ['record' => $p1->id])
            ->assertDontSeeText('Add another product')
            ->fillForm(['name' => 'Product One Revised'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Product One Revised', $p1->refresh()->name);
        $this->assertSame('Product Two', $p2->refresh()->name);

        // Public home route remains fully compatible and free of admin/internal data.
        auth()->logout();
        $this->get('/')
            ->assertOk()
            ->assertDontSeeText('Product One Revised');
    }
}
