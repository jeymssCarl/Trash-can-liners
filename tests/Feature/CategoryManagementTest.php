<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Validation\CatalogRules;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class CategoryManagementTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_admin_can_create_categories_with_unique_automatic_slugs(): void
    {
        Livewire::test(ListCategories::class)->assertSeeText('No categories yet');

        foreach (['Test Group', 'Test-Group', 'Test Group!'] as $name) {
            $page = Livewire::test(CreateCategory::class);
            $key = array_key_first($page->get('data.categories'));
            $page->set("data.categories.$key.name", $name)
                ->set("data.categories.$key.slug", 'untrusted')
                ->set("data.categories.$key.id", 999)
                ->call('create')
                ->assertHasNoFormErrors()
                ->assertNotified('Category created successfully.')
                ->assertRedirect();
        }

        $this->assertSame(['test-group', 'test-group-2', 'test-group-3'], Category::orderBy('id')->pluck('slug')->all());
        $this->assertDatabaseMissing('categories', ['id' => 999]);
        $this->assertDatabaseHas('categories', ['name' => 'Test Group', 'description' => null, 'is_active' => true, 'sort_order' => 0]);
    }

    public function test_generated_slugs_are_nonempty_and_stay_within_the_column_limit(): void
    {
        $this->assertSame('category', Category::create(['name' => '!!!'])->slug);
        $this->assertSame('0', Category::create(['name' => '0'])->slug);
        $first = Category::create(['name' => str_repeat('Æ', 149).'A']);
        $second = Category::create(['name' => str_repeat('Æ', 149).'B']);
        $this->assertNotSame($first->slug, $second->slug);
        foreach ([$first, $second] as $record) {
            $this->assertLessThanOrEqual(180, strlen($record->slug));
            $this->assertTrue(Validator::make($record->toArray(), CatalogRules::category($record))->passes());
        }
    }

    public function test_invalid_names_descriptions_and_display_orders_are_rejected(): void
    {
        $existing = Category::factory()->create();
        $page = Livewire::test(CreateCategory::class);
        $path = 'categories.'.array_key_first($page->get('data.categories'));
        $page->set("data.$path.name", '  ')
            ->set("data.$path.description", str_repeat('a', 15001))->set("data.$path.sort_order", -1)
            ->call('create')->assertHasFormErrors(["$path.name", "$path.description", "$path.sort_order"])
            ->set("data.$path.description", null)->set("data.$path.name", str_repeat('a', 151))->set("data.$path.sort_order", '1.5')
            ->call('create')->assertHasFormErrors(["$path.name", "$path.sort_order"])
            ->set("data.$path.name", ' '.$existing->name.' ')->set("data.$path.sort_order", 4294967296)
            ->call('create')->assertHasFormErrors(["$path.name" => 'unique', "$path.sort_order"]);

        $this->assertDatabaseCount('categories', 1);
    }

    public function test_unique_name_is_also_enforced_by_the_database(): void
    {
        $existing = Category::factory()->create();
        $this->expectException(UniqueConstraintViolationException::class);
        Category::factory()->create(['name' => $existing->name]);
    }

    public function test_edit_keeps_the_slug_and_allows_deactivation_and_reactivation(): void
    {
        $category = Category::factory()->create();
        $other = Category::factory()->create();
        $original = $category->slug;
        $changes = ['name' => 'Changed', 'description' => 'Updated copy', 'sort_order' => 9, 'is_active' => false];

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->fillForm(['name' => $other->name])->call('save')->assertHasFormErrors(['name' => 'unique'])
            ->fillForm($changes)->set('data.slug', 'changed')->call('save')->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', $changes + ['id' => $category->id, 'slug' => $original]);
        $this->assertFalse(Category::active()->whereKey($category)->exists());
        $this->assertTrue(Validator::make(['category_id' => $category->id], CatalogRules::product())->errors()->has('category_id'));

        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->fillForm(['is_active' => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($category->refresh()->is_active);
        $this->assertSame($original, $category->slug);
    }

    public function test_search_status_filters_and_product_counts(): void
    {
        $first = Category::factory()->create(['name' => 'Alpha']);
        $second = Category::factory()->create(['name' => 'Beta', 'is_active' => false]);
        Product::factory()->for($first)->create();

        Livewire::test(ListCategories::class)
            ->assertCanSeeTableRecords([$first, $second])->assertSeeText($first->slug)
            ->assertTableColumnStateSet('products_count', 1, $first)
            ->searchTable('lph')->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second])
            ->searchTable('absent')->assertSeeText('No matching categories')
            ->searchTable('')->filterTable('is_active', '0')
            ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first])
            ->filterTable('is_active', '1')
            ->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second]);
    }

    public function test_table_sorts_by_name_and_display_order_and_paginates(): void
    {
        $records = collect(range(1, 11))->map(fn (int $i) => Category::factory()->create([
            'name' => sprintf('Group %02d', 12 - $i), 'sort_order' => $i,
        ]));

        Livewire::test(ListCategories::class)
            ->assertCanSeeTableRecords($records->take(10), inOrder: true)
            ->assertCanNotSeeTableRecords([$records->last()])
            ->call('gotoPage', 2)->assertCanSeeTableRecords([$records->last()])
            ->call('gotoPage', 1)->sortTable('name', 'asc')
            ->assertCanSeeTableRecords($records->reverse()->take(10), inOrder: true)
            ->sortTable('sort_order', 'asc')->assertCanSeeTableRecords($records->take(10), inOrder: true);
    }

    public function test_unlinked_category_requires_confirmation_before_deletion(): void
    {
        $category = Category::factory()->create();
        $page = Livewire::test(EditCategory::class, ['record' => $category->id])
            ->mountAction(DeleteAction::class)->assertActionMounted(DeleteAction::class);

        $this->assertModelExists($category);
        $page->callMountedAction()->assertHasNoActionErrors();
        $this->assertModelMissing($category);
    }

    public function test_categories_with_products_cannot_be_deleted_even_after_confirmation_opens(): void
    {
        $category = Category::factory()->create();
        $page = Livewire::test(EditCategory::class, ['record' => $category->id])->mountAction(DeleteAction::class);
        $product = Product::factory()->for($category)->create()->refresh();
        $before = $product->getAttributes();

        $this->assertFalse(Gate::allows('delete', $category));
        $page->callMountedAction();
        Livewire::test(EditCategory::class, ['record' => $category->id])
            ->assertActionHidden(DeleteAction::class)->assertSeeText('This category contains products')
            ->fillForm(['is_active' => false])->call('save')->assertHasNoFormErrors();
        $this->assertModelExists($category);
        $this->assertFalse($category->refresh()->is_active);
        $this->assertSame($before, $product->refresh()->getAttributes());
    }

    public function test_guests_and_non_admins_cannot_access_create_edit_or_delete(): void
    {
        $category = Category::factory()->create();
        $urls = ['/admin/categories', '/admin/categories/create', "/admin/categories/{$category->id}/edit"];
        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->actingAs(User::factory()->create());
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        foreach (['viewAny', 'create'] as $ability) {
            $this->assertTrue(Gate::denies($ability, Category::class));
        }
        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue(Gate::denies($ability, $category));
        }
        Livewire::test(CreateCategory::class)->assertForbidden();
        Livewire::test(EditCategory::class, ['record' => $category->id])->assertForbidden();
        $this->assertModelExists($category);
    }
}
