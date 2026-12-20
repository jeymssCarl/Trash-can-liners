<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\Category;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Events\RecordCreated;
use Filament\Resources\Events\RecordSaved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use RuntimeException;
use Tests\DatabaseTestCase;

class CategoryBatchTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function entry(string $name, int $order = 0, bool $active = true): array
    {
        return ['name' => $name, 'description' => "Description for $name", 'sort_order' => $order, 'is_active' => $active];
    }

    public function test_add_and_remove_preserve_independent_keys_and_initial_defaults(): void
    {
        $page = Livewire::test(CreateCategory::class)
            ->assertSeeText('Create category')->assertDontSeeText('Create & create another');
        $first = array_key_first($page->get('data.categories'));
        $context = ['schemaComponent' => 'form.categories'];

        $page->set("data.categories.$first.name", 'Kitchen')
            ->call('mountAction', 'add', [], $context)->assertDispatched('category-added')
            ->assertSeeText('Create 2 categories')
            ->call('mountAction', 'add', [], $context)->assertSeeText('Create 3 categories');
        [$one, $two, $three] = array_keys($page->get('data.categories'));
        $this->assertSame($first, $one);
        $page->assertSet("data.categories.$two.name", null)
            ->assertSet("data.categories.$two.sort_order", 0)
            ->assertSet("data.categories.$two.is_active", true)
            ->set("data.categories.$three.name", 'Office')
            ->call('mountAction', 'delete', ['item' => $two], $context)
            ->assertSeeText('Create 2 categories')
            ->assertSet("data.categories.$one.name", 'Kitchen')
            ->assertSet("data.categories.$three.name", 'Office');

        $this->assertSame([$one, $three], array_keys($page->get('data.categories')));
        $page->call('mountAction', 'delete', ['item' => $three], $context)
            ->assertSet("data.categories.$three.name", 'Office')
            ->call('callMountedAction')->assertDontSeeText('Create 2 categories');
        $this->assertSame([$one], array_keys($page->get('data.categories')));
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_three_entries_resolve_slug_conflicts_and_dispatch_once_per_record_after_commit(): void
    {
        Category::create(['name' => 'Yard bags']);
        $events = [];
        Event::listen([RecordCreated::class, RecordSaved::class], function ($event) use (&$events) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame($event->getData()['name'], $event->getRecord()->name);
            $events[] = [$event::class, $event->getRecord()->id];
        });

        $page = Livewire::test(CreateCategory::class)
            ->fillForm(['categories' => [$this->entry('Yard-bags'), $this->entry(' Yard bags! '), $this->entry('Yard bags?')]])
            ->call('create')->assertHasNoFormErrors()->assertNotified('3 categories created successfully.')
            ->assertRedirect(CategoryResource::getUrl());

        $this->assertSame(['yard-bags', 'yard-bags-2', 'yard-bags-3', 'yard-bags-4'], Category::orderBy('id')->pluck('slug')->all());
        $this->assertCount(6, array_unique($events, SORT_REGULAR));
        $page->call('create');
        $this->assertCount(6, $events);
        $this->assertDatabaseCount('categories', 4);
    }

    public function test_five_independent_entries_are_saved_and_only_active_choices_are_available_to_products(): void
    {
        $entries = array_map(fn (int $i) => $this->entry("Liners $i", $i * 2, $i % 2 === 1), range(1, 5));
        Livewire::test(CreateCategory::class)->fillForm(['categories' => $entries])
            ->call('create')->assertHasNoFormErrors()->assertNotified('5 categories created successfully.');

        $this->assertDatabaseCount('categories', 5);
        foreach ($entries as $entry) {
            $this->assertDatabaseHas('categories', $entry);
        }

        $productForm = Livewire::test(CreateProduct::class);
        $firstProductKey = array_key_first($productForm->get('data.products'));
        $productForm->assertFormFieldExists(
            "products.{$firstProductKey}.category_id",
            fn (Select $field) => array_values($field->getOptions()) === ['Liners 1', 'Liners 3', 'Liners 5'],
        );
    }

    public function test_invalid_and_conflicting_names_are_reported_by_entry_without_partial_writes(): void
    {
        Category::create(['name' => 'Taken']);
        $page = Livewire::test(CreateCategory::class)->set('data.categories', [
            'first' => $this->entry('Kitchen'), 'second' => $this->entry('  '), 'last' => $this->entry('Office'),
        ]);
        $page->call('create')->assertHasFormErrors(['categories.second.name' => 'required'])
            ->assertSet('data.categories.last.name', 'Office')
            ->set('data.categories.second.name', ' Taken ')->call('create')
            ->assertHasFormErrors(['categories.second.name' => 'unique'])
            ->set('data.categories.second.name', ' Kitchen ')->call('create')
            ->assertHasFormErrors(['categories.first.name' => 'distinct', 'categories.second.name' => 'distinct'])
            ->assertSet('data.categories.last.name', 'Office');

        $this->assertDatabaseCount('categories', 1);
        $page->set('data.categories.second.name', 'Industrial')->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseCount('categories', 4);
    }

    public function test_failed_second_save_rolls_back_and_preserves_the_form_for_retry(): void
    {
        Event::fake([RecordCreated::class, RecordSaved::class]);
        Category::creating(function (Category $category) {
            if ($category->name === 'Fail') {
                throw new RuntimeException('Simulated persistence failure');
            }
        });

        $page = Livewire::test(CreateCategory::class)
            ->set('data.categories', ['one' => $this->entry('Kitchen'), 'two' => $this->entry('Fail')])
            ->call('create')->assertNotified('No categories were created.')->assertNoRedirect()
            ->assertSet('isCreating', false)->assertSet('data.categories.one.name', 'Kitchen');
        $this->assertDatabaseCount('categories', 0);
        Event::assertNotDispatched(RecordCreated::class);
        Event::assertNotDispatched(RecordSaved::class);

        $page->set('data.categories.two.name', 'Office')->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseCount('categories', 2);
    }

    public function test_a_late_unique_conflict_is_attached_to_the_correct_entry_and_rolls_back(): void
    {
        Category::creating(function (Category $category) {
            if ($category->name === 'Office') {
                $category->name = 'Kitchen';
            }
        });

        Livewire::test(CreateCategory::class)
            ->set('data.categories', ['one' => $this->entry('Kitchen'), 'two' => $this->entry('Office')])
            ->call('create')->assertHasFormErrors(['categories.two.name'])
            ->assertHasNoFormErrors(['categories.one.name'])->assertDispatched('form-validation-error')
            ->assertNoRedirect()->assertSet('data.categories.two.name', 'Office');
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_dashed_add_category_card_reuses_repeater_action_and_is_excluded_from_submission(): void
    {
        $page = Livewire::test(CreateCategory::class)
            ->assertSeeHtml('admin-add-slot-card')
            ->assertSeeHtml('type="button"')
            ->assertSeeText('Add another category')
            ->assertSeeText('Create multiple categories in one submission.')
            ->assertSeeText('Add category');

        $this->assertCount(1, $page->get('data.categories'));
        $first = array_key_first($page->get('data.categories'));

        $page->set("data.categories.$first.name", 'Industrial Liners')
            ->call('mountAction', 'add', [], ['schemaComponent' => 'form.categories'])
            ->assertDispatched('category-added');

        $keys = array_keys($page->get('data.categories'));
        $this->assertCount(2, $keys);
        $page->set("data.categories.{$keys[1]}.name", 'Kitchen Liners')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('2 categories created successfully.');

        $this->assertDatabaseCount('categories', 2);
        $this->assertSame(['Industrial Liners', 'Kitchen Liners'], Category::orderBy('id')->pluck('name')->all());
    }
}
