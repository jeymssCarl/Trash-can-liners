<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\User;
use App\Validation\InquiryRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class InquiryTest extends DatabaseTestCase
{
    public function test_general_message_needs_no_product_or_account(): void
    {
        $input = Inquiry::factory()->raw();
        $data = Validator::make($input, InquiryRules::submission())->validate();
        $inquiry = Inquiry::create($data + ['status' => 'closed', 'inquiry_reference' => 'manual'])->refresh();

        $this->assertSame(InquiryType::General, $inquiry->inquiry_type);
        $this->assertSame(InquiryStatus::New, $inquiry->status);
        $this->assertSame(26, strlen($inquiry->inquiry_reference));
        $this->assertFalse($inquiry->inquiryProducts()->exists());
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(['id' => $inquiry->id], $inquiry->toArray());
    }

    public function test_a_quote_can_request_multiple_products_without_known_quantities(): void
    {
        $products = Product::factory()->count(2)->published()->create();
        $lines = [
            ['product_id' => $products[0]->id],
            ['product_id' => $products[1]->id, 'requested_quantity' => '2.5', 'quantity_unit' => 'test unit'],
        ];
        $data = Inquiry::factory()->quote()->raw() + ['products' => $lines];
        $this->assertTrue(Validator::make($data, InquiryRules::submission())->passes());

        $quote = Inquiry::factory()->quote()->create();
        $items = $quote->inquiryProducts()->createMany($lines);
        $this->assertCount(2, $quote->inquiryProducts);
        $this->assertNull($items[0]->requested_quantity);
        $this->assertSame('2.500', $items[1]->requested_quantity);
        $this->assertTrue($items[1]->inquiry->is($quote));
        $this->assertTrue($items[0]->product->is($products[0]));
        $this->assertTrue($products[0]->inquiryProducts->contains($items[0]));
        $this->assertArrayNotHasKey('inquiry_products', $products[0]->toArray());
        $this->assertSame(['id' => $items[0]->id], $items[0]->toArray());

        $this->expectException(QueryException::class);
        $quote->inquiryProducts()->create($lines[0]);
    }

    public function test_validation_rejects_invalid_contact_data_hidden_fields_and_bad_quote_lines(): void
    {
        $product = Product::factory()->published()->create();
        $line = ['product_id' => $product->id];
        $quote = Inquiry::factory()->quote()->raw();
        $general = Inquiry::factory()->raw();
        $draft = Product::factory()->create();
        $inactive = Product::factory()->published()->create();
        $inactive->category->update(['is_active' => false]);

        foreach ([
            $general + ['products' => [$line]],
            $general + ['notes' => 'Private'],
            $general + ['status' => 'closed'],
            $general + ['inquiry_reference' => 'submitted'],
            array_replace($general, ['email' => 'invalid']),
            array_replace($general, ['inquiry_type' => 'invalid']),
            $quote,
            $quote + ['products' => []],
            $quote + ['products' => [$line, $line]],
            $quote + ['products' => [['product_id' => $draft->id]]],
            $quote + ['products' => [['product_id' => $inactive->id]]],
            $quote + ['products' => [['product_id' => 999]]],
            $quote + ['products' => [[$line['product_id']]]],
            $quote + ['products' => [$line + ['requested_quantity' => 0]]],
            $quote + ['products' => [$line + ['requested_quantity' => -1]]],
            $quote + ['products' => [$line + ['requested_quantity' => '0.0001']]],
            $quote + ['products' => [$line + ['requested_quantity' => '1000000000']]],
        ] as $index => $input) {
            $this->assertTrue(Validator::make($input, InquiryRules::submission())->fails(), "Invalid case $index accepted");
        }
        $this->assertTrue(Validator::make(['status' => 'invalid'], InquiryRules::status())->fails());
        $this->assertTrue(Validator::make(['note' => 'Test', 'user_id' => 1], InquiryRules::note())->fails());
    }

    public function test_general_messages_cannot_receive_quote_lines(): void
    {
        $inquiry = Inquiry::factory()->create();
        $product = Product::factory()->create();
        $this->expectException(ValidationException::class);
        $inquiry->inquiryProducts()->create(['product_id' => $product->id]);
    }

    public function test_quote_with_products_cannot_be_reclassified_as_general(): void
    {
        $quote = Inquiry::factory()->quote()->create();
        $quote->inquiryProducts()->create(['product_id' => Product::factory()->create()->id]);
        $this->expectException(ValidationException::class);
        $quote->update(['inquiry_type' => InquiryType::General]);
    }

    public function test_private_notes_use_the_authenticated_admin_and_hide_loaded_relations(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create();
        $quote = Inquiry::factory()->quote()->create();
        $item = $quote->inquiryProducts()->create(['product_id' => Product::factory()->create()->id]);
        $this->actingAs($admin);
        $note = $quote->notes()->create(['note' => 'Internal test note', 'user_id' => $other->id]);
        $this->assertTrue($note->user->is($admin));
        $this->assertTrue($admin->inquiryNotes->contains($note));
        $this->assertTrue($note->inquiry->is($quote));
        $this->assertSame(['id' => $quote->id], $quote->load('notes', 'inquiryProducts')->toArray());
        $this->assertSame(['id' => $note->id], $note->toArray());
        $this->assertArrayNotHasKey('inquiry_notes', $admin->toArray());

        foreach ([$quote, $item, $note] as $record) {
            $this->assertTrue($admin->can('view', $record));
            $this->assertFalse($other->can('view', $record));
            $this->assertFalse($other->can('viewAny', $record::class));
            $this->assertFalse(Gate::forUser(null)->allows('view', $record));
        }

        $this->actingAs($other);
        $this->expectException(AuthorizationException::class);
        $note->update(['note' => 'Unapproved edit']);
    }

    public function test_a_non_admin_cannot_create_internal_notes(): void
    {
        $this->actingAs(User::factory()->create()->refresh());
        $this->expectException(AuthorizationException::class);
        Inquiry::factory()->create()->notes()->create(['note' => 'Test']);
    }

    public function test_product_with_quote_history_cannot_be_deleted(): void
    {
        $product = Product::factory()->create();
        Inquiry::factory()->quote()->create()->inquiryProducts()->create(['product_id' => $product->id]);
        $this->expectException(QueryException::class);
        $product->delete();
    }

    public function test_author_with_notes_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Inquiry::factory()->create()->notes()->create(['note' => 'Internal']);
        $this->expectException(QueryException::class);
        $admin->delete();
    }

    public function test_deleting_an_inquiry_removes_its_children_and_keeps_the_catalog_and_author(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $quote = Inquiry::factory()->quote()->create();
        $quote->notes()->create(['note' => 'Test']);
        $product = Product::factory()->create();
        $quote->inquiryProducts()->create(['product_id' => $product->id]);
        $quote->delete();

        $this->assertDatabaseCount('inquiry_notes', 0);
        $this->assertDatabaseCount('inquiry_products', 0);
        $this->assertModelExists($product);
        $this->assertModelExists($admin);
    }

    public static function invalidInquiryFields(): array
    {
        return [['status'], ['inquiry_type'], ['inquiry_reference']];
    }

    #[DataProvider('invalidInquiryFields')]
    public function test_database_rejects_invalid_enums_and_duplicate_references(string $field): void
    {
        $first = Inquiry::factory()->create();
        $second = Inquiry::factory()->create();
        $this->assertNotSame($first->inquiry_reference, $second->inquiry_reference);
        $value = $field === 'inquiry_reference' ? $first->inquiry_reference : 'invalid';
        $this->expectException(QueryException::class);
        DB::table('inquiries')->where('id', $second->id)->update([$field => $value]);
    }
}
