<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Validation\CatalogRules;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class CatalogTest extends DatabaseTestCase
{
    public function test_category_products_defaults_and_backend_validation(): void
    {
        $category = Category::factory()->create()->refresh();
        $this->assertTrue($category->is_active);
        $this->assertSame(0, $category->sort_order);
        $this->assertTrue(Validator::make($category->toArray(), CatalogRules::category($category))->passes());

        $draft = Product::factory()->for($category)->create()->refresh();
        $published = Product::factory()->for($category)->published()->create();
        $this->assertTrue($draft->category->is($category));
        $this->assertTrue($category->products->contains($published));
        $this->assertSame(ProductStatus::Draft, $draft->status);
        $this->assertFalse($draft->is_featured);
        $this->assertNull($draft->sku);
        $this->assertNull($published->sku);
        $this->assertTrue(Validator::make($draft->toArray(), CatalogRules::product($draft))->passes());

        $errors = Validator::make([
            'category_id' => 9999, 'slug' => $draft->slug, 'status' => 'invalid', 'sort_order' => -1,
        ], CatalogRules::product())->errors();
        foreach (['category_id', 'name', 'slug', 'status', 'sort_order'] as $field) {
            $this->assertTrue($errors->has($field));
        }
    }

    public function test_images_are_ordered_and_each_product_can_have_its_own_primary(): void
    {
        $product = Product::factory()->create();
        $images = $product->images()->createMany([
            ['image_path' => 'products/test-a.webp', 'sort_order' => 5],
            ['image_path' => 'products/test-b.webp', 'sort_order' => 2],
            ['image_path' => 'products/test-c.webp', 'is_primary' => true, 'sort_order' => 1],
        ]);
        $this->assertSame([$images[2]->id, $images[1]->id, $images[0]->id], $product->images->modelKeys());
        $this->assertTrue($product->primaryImage->is($images[2]));
        $this->assertTrue($images[0]->product->is($product));
        $this->assertArrayNotHasKey('primary_slot', $product->primaryImage->toArray());
        Product::factory()->create()->images()->create(['image_path' => 'products/test-d.jpg', 'is_primary' => true]);

        $this->expectException(QueryException::class);
        $images[0]->update(['is_primary' => true]);
    }

    public function test_upload_rules_accept_images_and_reject_non_images_and_client_paths(): void
    {
        $this->assertTrue(Validator::make([
            'image' => UploadedFile::fake()->image('sample.png', 40, 40),
        ], CatalogRules::imageUpload())->passes());

        $errors = Validator::make([
            'image' => UploadedFile::fake()->create('sample.txt', 20, 'text/plain'),
            'image_path' => 'private/example.txt',
        ], CatalogRules::imageUpload())->errors();
        $this->assertTrue($errors->has('image'));
        $this->assertTrue($errors->has('image_path'));
    }

    public function test_specifications_are_optional_and_unique_within_each_product(): void
    {
        $first = Product::factory()->create();
        $second = Product::factory()->create();
        $spec = ['specification_name' => 'Test label', 'specification_value' => 'Test value'];
        $row = $first->specifications()->create($spec);
        $this->assertTrue($row->product->is($first));
        $this->assertCount(0, $second->specifications);
        $this->assertTrue(Validator::make($spec, CatalogRules::specification($first))->fails());
        $this->assertTrue(Validator::make($spec, CatalogRules::specification($first, $row))->passes());
        $second->specifications()->create($spec);
        $this->expectException(QueryException::class);
        $first->specifications()->create($spec);
    }

    public function test_category_deletion_is_restricted_until_products_are_removed(): void
    {
        $product = Product::factory()->create();
        $this->expectException(QueryException::class);
        $product->category->delete();
    }

    public function test_unreferenced_product_deletion_cascades_only_to_its_metadata(): void
    {
        $product = Product::factory()->create();
        $product->images()->create(['image_path' => 'products/test.webp']);
        $product->specifications()->create(['specification_name' => 'Test label', 'specification_value' => 'Test value']);
        $product->delete();
        $this->assertDatabaseCount('product_images', 0);
        $this->assertDatabaseCount('product_specifications', 0);
        $this->assertDatabaseCount('categories', 1);
    }

    public static function invalidChanges(): array
    {
        return [
            'category slug' => ['categories', 'slug', 'duplicate'],
            'product slug' => ['products', 'slug', 'duplicate'],
            'product code' => ['products', 'sku', 'shared'],
            'invalid status' => ['products', 'status', 'removed'],
            'unknown category' => ['products', 'category_id', 999],
        ];
    }

    #[DataProvider('invalidChanges')]
    public function test_database_rejects_conflicting_or_invalid_values(string $table, string $field, mixed $value): void
    {
        Category::factory()->create(['slug' => 'duplicate']);
        Product::factory()->create(['sku' => 'shared', 'slug' => 'duplicate']);
        $other = Product::factory()->create();
        $id = $table === 'categories' ? $other->category_id : $other->id;
        $this->expectException(QueryException::class);
        DB::table($table)->where('id', $id)->update([$field => $value]);
    }
}
