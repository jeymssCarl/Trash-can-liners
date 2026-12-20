<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductEditor;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Tests\DatabaseTestCase;

class ProductManagementTest extends DatabaseTestCase
{
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->category = Category::factory()->create();
    }

    private function data(array $changes = []): array
    {
        return $changes + [
            'name' => 'Sample product', 'category_id' => $this->category->id, 'status' => 'draft',
            'price' => '0.00', 'sort_order' => 3, 'is_featured' => false,
        ];
    }

    private function photo(string $name = 'sample.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 64, 32);
    }

    private function withGallery(): Product
    {
        return app(ProductEditor::class)->save(new Product, $this->data([
            'cover_upload' => $this->photo(),
            'uploads' => [$this->photo('other.jpg')],
        ]));
    }

    private function edit(Product $product)
    {
        return Livewire::test(EditProduct::class, ['record' => $product->id]);
    }

    public function test_administrator_creates_products_with_optional_fields_and_automatic_slugs(): void
    {
        Livewire::test(ListProducts::class)->assertSeeText('No products yet');
        foreach (['Sample Group', 'Sample-Group'] as $name) {
            $page = Livewire::test(CreateProduct::class);
            $key = array_key_first($page->get('data.products'));
            $page->set("data.products.{$key}.name", $name)
                ->set("data.products.{$key}.category_id", $this->category->id)
                ->set('data.id', 999)->set('data.slug', 'untrusted')
                ->call('create')->assertHasNoFormErrors()->assertRedirect();
        }
        $this->assertSame(['sample-group', 'sample-group-2'], Product::orderBy('id')->pluck('slug')->all());
        $this->assertDatabaseMissing('products', ['id' => 999]);
        $this->assertDatabaseHas('products', ['price' => null, 'sku' => null, 'status' => 'draft', 'is_featured' => false]);
        $this->assertFalse(Gate::allows('delete', $this->category));
        $this->assertDatabaseCount('product_specifications', 0);
        $this->assertDatabaseCount('product_images', 0);
        $this->assertDatabaseCount('product_sizes', 0);
    }

    public function test_form_rejects_missing_invalid_and_duplicate_fields(): void
    {
        $inactive = Category::factory()->create(['is_active' => false]);
        Product::factory()->create(['sku' => 'TAKEN']);

        $page = Livewire::test(CreateProduct::class);
        $key = array_key_first($page->get('data.products'));

        $page->set("data.products.{$key}", ['name' => ' ', 'category_id' => 99999, 'price' => -2, 'sort_order' => -1, 'status' => 'active'])
            ->call('create')->assertHasFormErrors([
                "products.{$key}.name",
                "products.{$key}.category_id",
                "products.{$key}.price",
                "products.{$key}.sort_order",
                "products.{$key}.status",
            ])
            ->set("data.products.{$key}", ['name' => str_repeat('A', 201), 'category_id' => $inactive->id, 'price' => '1.234', 'status' => 'draft', 'sort_order' => 0])
            ->call('create')->assertHasFormErrors([
                "products.{$key}.name",
                "products.{$key}.category_id",
                "products.{$key}.price",
            ])
            ->set("data.products.{$key}", [
                'name' => 'Valid',
                'category_id' => $this->category->id,
                'status' => 'draft',
                'sort_order' => 0,
                'short_description' => str_repeat('x', 501),
                'description' => str_repeat('x', 15001),
                'price' => '10000000000',
            ])
            ->call('create')->assertHasFormErrors([
                "products.{$key}.short_description",
                "products.{$key}.description",
                "products.{$key}.price",
            ]);

        // Internal SKU uniqueness and length constraints remain enforced at the service layer.
        foreach ([' TAKEN ', str_repeat('a', 81)] as $badSku) {
            try {
                app(ProductEditor::class)->save(new Product, $this->data(['sku' => $badSku]));
                $this->fail('Invalid internal SKU was accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.sku', $error->errors());
            }
        }

        $this->assertDatabaseCount('products', 1);
    }

    public function test_update_preserves_slug_supports_publication_category_and_price_changes(): void
    {
        $product = Product::factory()->for($this->category)->create(['sku' => 'PRODUCT-1']);
        $next = Category::factory()->create();
        $other = Product::factory()->create(['sku' => 'PRODUCT-2']);
        $changes = [
            'category_id' => $next->id, 'name' => 'Updated product', 'price' => '12.45',
            'status' => 'published', 'description' => 'Full text', 'short_description' => 'Short text',
            'sort_order' => 15, 'is_featured' => true,
        ];

        // Editing through the form preserves the existing internal SKU untouched.
        $this->edit($product)->fillForm($changes)->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('products', $changes + ['id' => $product->id, 'slug' => $product->slug, 'sku' => 'PRODUCT-1']);
        $this->assertSame('12.45', $product->refresh()->price);
        $this->assertSame(ProductStatus::Published, $product->status);
        $this->assertTrue(Gate::allows('delete', $this->category));
        $this->assertFalse(Gate::allows('delete', $next));

        // Service-level internal SKU duplicate check remains enforced.
        try {
            app(ProductEditor::class)->save($product, $changes + ['sku' => $other->sku], ProductEditor::revision($product));
            $this->fail('Duplicate internal SKU accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('data.sku', $error->errors());
        }

        $next->update(['is_active' => false]);
        $this->edit($product)->call('save')->assertHasFormErrors(['category_id'])
            ->fillForm(['status' => 'draft', 'price' => null])->call('save')->assertHasNoFormErrors();
        $this->assertSame(ProductStatus::Draft, $product->refresh()->status);
        $this->assertSame('PRODUCT-1', $product->sku);
        $this->assertNull($product->price);
    }

    public function test_search_and_filter_products_by_name_sku_category_and_status(): void
    {
        $a = Product::factory()->for($this->category)->published()->create(['name' => 'First', 'sku' => 'CODE-A']);
        $b = Product::factory()->create(['name' => 'Second', 'sku' => 'CODE-B']);

        Livewire::test(ListProducts::class)
            ->sortTable('name', 'asc')->assertCanSeeTableRecords([$a, $b], inOrder: true)
            ->assertSeeText($this->category->name)->assertSeeText('Published')->assertSeeText('Draft')
            ->searchTable('First')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
            ->searchTable('CODE-B')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a])
            ->searchTable('missing')->assertSeeText('No matching products')
            ->searchTable('')->filterTable('status', 'draft')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a])
            ->filterTable('status', 'published')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
            ->resetTableFilters()->filterTable('category', $b->category_id)
            ->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    }

    public function test_sorting_and_pagination(): void
    {
        $records = collect(range(1, 11))->map(fn (int $i) => Product::factory()->for($this->category)->create([
            'sort_order' => $i, 'created_at' => now()->subDays($i),
        ]));
        Livewire::test(ListProducts::class)->sortTable('created_at', 'desc')
            ->assertCanSeeTableRecords($records->take(10), inOrder: true)
            ->assertCanNotSeeTableRecords([$records->last()])
            ->call('gotoPage', 2)->assertCanSeeTableRecords([$records->last()])
            ->call('gotoPage', 1)->sortTable('sort_order', 'desc')
            ->assertCanSeeTableRecords($records->reverse()->take(10), inOrder: true);
    }

    public function test_specifications_can_be_added_edited_reordered_and_removed(): void
    {
        $rows = [
            ['specification_name' => 'First', 'specification_value' => 'A'],
            ['specification_name' => 'Second', 'specification_value' => 'B'],
        ];
        Livewire::test(CreateProduct::class)->fillForm(['products' => [$this->data(['specifications' => $rows])]])
            ->call('create')->assertHasNoFormErrors();
        $product = Product::sole();
        [$a, $b] = $product->specifications;
        $this->edit($product)->fillForm(['specifications' => [
            ['id' => $b->id, 'specification_name' => 'First', 'specification_value' => 'Updated'],
            ['id' => $a->id, 'specification_name' => 'Second', 'specification_value' => 'A'],
        ]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([$b->id, $a->id], $product->specifications()->get()->modelKeys());
        $this->assertSame('Updated', $b->refresh()->specification_value);
        $this->edit($product)->fillForm(['specifications' => [$b->toArray()]])->call('save')->assertHasNoFormErrors();
        $this->assertModelMissing($a);
        $this->assertModelExists($b);
    }

    public function test_empty_and_duplicate_specifications_are_rejected(): void
    {
        foreach ([['', ''], ['Sample', 'Sample'], ['Sample', 'sample']] as [$first, $second]) {
            Livewire::test(CreateProduct::class)->fillForm(['products' => [$this->data(['specifications' => [
                ['specification_name' => $first, 'specification_value' => $first],
                ['specification_name' => $second, 'specification_value' => 'B'],
            ]])]])->call('create')->assertHasFormErrors();
        }
        $this->assertDatabaseCount('products', 0);
    }

    public function test_upload_multiple_images_and_manage_primary_replacement_and_removal(): void
    {
        Livewire::test(CreateProduct::class)->fillForm(['products' => [$this->data([
            'cover_upload' => [$this->photo()],
            'uploads' => [$this->photo('other.jpg')],
        ])]])->call('create')->assertHasNoFormErrors();
        $product = Product::sole();
        [$a, $b] = $product->images;
        $disk = Storage::disk('public');
        $disk->assertExists([$a->image_path, $b->image_path]);
        $this->assertTrue($product->primaryImage->is($a));
        $this->assertFalse($b->is_primary);
        $this->assertStringStartsWith("products/{$product->id}/", $a->image_path);

        // Swap cover image to $b and move $a to gallery.
        $this->edit($product)->fillForm([
            'cover_upload' => [$b->image_path],
            'cover_alt_text' => 'Sample description',
            'gallery' => [
                ['id' => $a->id, 'file' => [$a->image_path]],
            ],
        ])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($product->refresh()->primaryImage->is($b));
        $this->assertSame('Sample description', $b->refresh()->alt_text);
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());

        // Replace cover with a brand-new upload and clear gallery.
        $oldCoverPath = $b->image_path;
        $oldGalleryPath = $a->image_path;
        $this->edit($product)->fillForm([
            'cover_upload' => [$this->photo('replacement.png')],
            'gallery' => [],
        ])->call('save')->assertHasNoFormErrors();
        $disk->assertMissing([$oldCoverPath, $oldGalleryPath]);
        $this->assertTrue($product->refresh()->primaryImage->is($b));
        $disk->assertExists($b->refresh()->image_path);

        // Remove cover image completely.
        $this->edit($product)->fillForm(['cover_upload' => [], 'gallery' => []])->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('product_images', 0);
        $this->assertEmpty($disk->allFiles());
    }

    public function test_reject_invalid_oversized_and_disguised_images(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
            $this->photo()->size(2049),
            UploadedFile::fake()->image('large.png', 6001, 10),
            UploadedFile::fake()->createWithContent('wrong.txt', $this->photo()->get()),
            UploadedFile::fake()->createWithContent('wrong.jpg', $this->photo()->get()),
        ] as $invalid) {
            try {
                app(ProductEditor::class)->save(new Product, $this->data(['uploads' => [$this->photo(), $invalid]]));
                $this->fail('Invalid image accepted');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.uploads', $error->errors());
            }
            $this->assertDatabaseCount('products', 0);
            $this->assertDatabaseCount('product_images', 0);
            $this->assertEmpty(Storage::disk('public')->allFiles());
        }
    }

    public function test_webp_uploads_are_accepted_and_a_failed_replacement_keeps_the_saved_gallery(): void
    {
        $editor = app(ProductEditor::class);
        $product = $editor->save(new Product, $this->data(['cover_upload' => $this->photo('sample.webp')]));
        $primary = $product->primaryImage;
        $this->assertStringEndsWith('.webp', $primary->image_path);
        $disk = Storage::disk('public');
        $disk->assertExists($primary->image_path);
        $failing = Mockery::mock($disk)->makePartial();
        $failing->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($failing);

        try {
            $editor->save($product, $this->data([
                'name' => 'Unsaved change', 'cover_upload' => $this->photo(),
            ]), ProductEditor::revision($product));
            $this->fail('A failed write must abort the save.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('data.cover_upload', $error->errors());
        }
        $this->assertSame('Sample product', $product->refresh()->name);
        $this->assertSame($primary->image_path, $product->primaryImage->image_path);
        $this->assertSame([$primary->image_path], $disk->allFiles());
    }

    public function test_a_transient_storage_failure_is_retried_after_deletion(): void
    {
        $product = $this->withGallery();
        $disk = Storage::disk('public');
        $flaky = Mockery::mock($disk)->makePartial();
        $flaky->shouldReceive('delete')->once()->andReturn(false);
        $flaky->shouldReceive('delete')->twice()->andReturnUsing(fn ($path) => $disk->delete($path));
        Storage::shouldReceive('disk')->with('public')->andReturn($flaky);
        $this->assertTrue(app(ProductEditor::class)->delete($product, ProductEditor::revision($product)));
        $this->assertEmpty($disk->allFiles());
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_mismatched_photo_paths_and_foreign_specifications_are_rejected(): void
    {
        $product = $this->withGallery();
        $other = $this->withGallery();
        $foreign = $other->specifications()->create(['specification_name' => 'Label', 'specification_value' => 'Test']);
        $this->edit($product)->fillForm(['specifications' => [$foreign->toArray()]])
            ->call('save')->assertHasFormErrors();
        $this->edit($product)->fillForm(['gallery' => [[
            'id' => $product->primaryImage->id, 'file' => [$other->primaryImage->image_path],
        ]]])->call('save')->assertHasFormErrors();
        $this->assertModelExists($foreign);
        $this->assertDatabaseCount('product_images', 4);
        $this->assertCount(4, Storage::disk('public')->allFiles());
    }

    public function test_stale_form_cannot_overwrite_a_newer_save(): void
    {
        $product = Product::factory()->create();
        $page = $this->edit($product);
        $product->update(['name' => 'Newer value']);
        $page->fillForm(['name' => 'Stale value'])->call('save')->assertHasFormErrors(['name']);
        $this->assertSame('Newer value', $product->refresh()->name);
    }

    public function test_confirmed_delete_removes_only_the_selected_product_and_its_files(): void
    {
        $product = $this->withGallery();
        $other = $this->withGallery();
        $spec = $product->specifications()->create(['specification_name' => 'Example', 'specification_value' => 'A']);
        $page = $this->edit($product)->mountAction(DeleteAction::class)->assertActionMounted(DeleteAction::class);
        $this->assertModelExists($product);
        $page->callMountedAction()->assertHasNoActionErrors();
        $this->assertModelMissing($product);
        $this->assertModelMissing($spec);
        $this->assertModelExists($other);
        $this->assertDatabaseCount('product_images', 2);
        $this->assertCount(2, Storage::disk('public')->allFiles());
        Storage::disk('public')->assertExists($other->images->pluck('image_path')->all());
    }

    public function test_quoted_product_cannot_be_deleted_even_if_confirmation_was_already_open(): void
    {
        $product = $this->withGallery();
        $page = $this->edit($product)->mountAction(DeleteAction::class);
        $line = Inquiry::factory()->quote()->create()->inquiryProducts()->create(['product_id' => $product->id]);
        $this->assertFalse(Gate::allows('delete', $product));
        $page->callMountedAction();
        $this->edit($product)->assertActionHidden(DeleteAction::class)->assertSeeText('linked to an inquiry');
        $this->assertModelExists($product);
        $this->assertModelExists($line);
        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_only_administrators_can_manage_products(): void
    {
        $product = Product::factory()->create();
        $urls = ['/admin/products', '/admin/products/create', "/admin/products/{$product->id}/edit"];
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->actingAs(User::factory()->create());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach (['viewAny', 'create'] as $ability) {
            $this->assertTrue(Gate::denies($ability, Product::class));
        }
        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue(Gate::denies($ability, $product));
        }
        Livewire::test(CreateProduct::class)->assertForbidden();
        $this->edit($product)->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ProductEditor::class)->save($product, $this->data());
    }
}
