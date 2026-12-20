<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardStats;
use App\Services\InquiryManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class DashboardStatsTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
    }

    public function test_dashboard_handles_completely_empty_database_without_errors(): void
    {
        $summary = app(DashboardStats::class)->summary();

        $this->assertSame(['total' => 0, 'published' => 0, 'draft' => 0], $summary['products']);
        $this->assertSame(['total' => 0, 'active' => 0, 'inactive' => 0], $summary['categories']);
        $this->assertSame([
            'total' => 0,
            'new' => 0,
            'under_review' => 0,
            'responded' => 0,
            'closed' => 0,
            'quote' => 0,
            'general' => 0,
        ], $summary['inquiries']);

        foreach ($summary['status_distribution'] as $row) {
            $this->assertSame(0, $row['count']);
            $this->assertSame(0.0, $row['percentage']);
        }
        foreach ($summary['type_distribution'] as $row) {
            $this->assertSame(0, $row['count']);
            $this->assertSame(0.0, $row['percentage']);
        }

        $this->assertTrue($summary['recent_added_products']->isEmpty());
        $this->assertTrue($summary['recent_updated_products']->isEmpty());
        $this->assertTrue($summary['recent_received_inquiries']->isEmpty());
        $this->assertTrue($summary['recent_updated_inquiries']->isEmpty());

        $this->get('/admin')
            ->assertOk()
            ->assertSeeText('Total products')
            ->assertSeeText('Total categories')
            ->assertSeeText('Total inquiries')
            ->assertSeeText('New inquiries')
            ->assertSeeText('Inquiry status distribution')
            ->assertSeeText('Inquiry type distribution')
            ->assertSeeText('No inquiries received yet.')
            ->assertSeeText('No products added yet.');
    }

    public function test_dashboard_statistics_match_exact_database_counts_and_update_on_changes(): void
    {
        $activeCatA = Category::factory()->create(['is_active' => true]);
        $activeCatB = Category::factory()->create(['is_active' => true]);
        Category::factory()->create(['is_active' => false]);

        $publishedA = Product::factory()->for($activeCatA)->published()->create(['name' => 'Published Liner A']);
        Product::factory()->for($activeCatB)->published()->create(['name' => 'Published Liner B']);
        $draftA = Product::factory()->for($activeCatA)->create(['name' => 'Draft Liner A']);

        $newGeneral = Inquiry::factory()->create(['customer_name' => 'New General']);
        $reviewQuote = Inquiry::factory()->quote()->create(['customer_name' => 'Review Quote']);
        $reviewQuote->inquiryProducts()->create(['product_id' => $publishedA->id, 'requested_quantity' => '5']);
        $respondedQuote = Inquiry::factory()->quote()->create(['customer_name' => 'Responded Quote']);
        $respondedQuote->inquiryProducts()->create(['product_id' => $publishedA->id]);
        $closedGeneral = Inquiry::factory()->create(['customer_name' => 'Closed General']);

        $manager = app(InquiryManager::class);
        $manager->updateStatus($reviewQuote, InquiryStatus::UnderReview);
        $manager->markResponded($respondedQuote);
        $manager->updateStatus($closedGeneral, InquiryStatus::Closed);

        $summary = app(DashboardStats::class)->summary();

        $this->assertSame(['total' => 3, 'published' => 2, 'draft' => 1], $summary['products']);
        $this->assertSame(['total' => 3, 'active' => 2, 'inactive' => 1], $summary['categories']);
        $this->assertSame([
            'total' => 4,
            'new' => 1,
            'under_review' => 1,
            'responded' => 1,
            'closed' => 1,
            'quote' => 2,
            'general' => 2,
        ], $summary['inquiries']);

        foreach ($summary['status_distribution'] as $row) {
            $this->assertSame(1, $row['count']);
            $this->assertSame(25.0, $row['percentage']);
        }
        foreach ($summary['type_distribution'] as $row) {
            $this->assertSame(2, $row['count']);
            $this->assertSame(50.0, $row['percentage']);
        }

        // Mutate records and confirm statistics update accurately.
        $draftA->update(['status' => ProductStatus::Published->value]);
        $manager->updateStatus($newGeneral, InquiryStatus::Responded);

        $updated = app(DashboardStats::class)->summary();
        $this->assertSame(['total' => 3, 'published' => 3, 'draft' => 0], $updated['products']);
        $this->assertSame(0, $updated['inquiries']['new']);
        $this->assertSame(2, $updated['inquiries']['responded']);

        $this->get('/admin')
            ->assertOk()
            ->assertSeeText('Published Liner A')
            ->assertSeeText('Review Quote')
            ->assertSeeText('3 published')
            ->assertSeeText('2 active')
            ->assertSeeText('2 quote requests');
    }

    public function test_recent_activity_orders_by_actual_created_and_updated_timestamps_and_limits_results(): void
    {
        $category = Category::factory()->create();
        $products = collect(range(1, 6))->map(function (int $i) use ($category): Product {
            $product = Product::factory()->for($category)->create(['name' => "Product {$i}"]);
            DB::table('products')->where('id', $product->id)->update([
                'created_at' => Carbon::now()->subDays(10 - $i),
                'updated_at' => Carbon::now()->subDays(10 - $i),
            ]);

            return $product->refresh();
        });

        // Update the oldest product so it becomes the most recently updated product.
        DB::table('products')->where('id', $products[0]->id)->update([
            'updated_at' => Carbon::now()->addMinute(),
        ]);

        $inquiries = collect(range(1, 6))->map(function (int $i): Inquiry {
            $inquiry = Inquiry::factory()->create(['customer_name' => "Visitor {$i}"]);
            DB::table('inquiries')->where('id', $inquiry->id)->update([
                'created_at' => Carbon::now()->subHours(10 - $i),
                'updated_at' => Carbon::now()->subHours(10 - $i),
            ]);

            return $inquiry->refresh();
        });

        // Update the oldest inquiry so it appears first in recently updated inquiries.
        DB::table('inquiries')->where('id', $inquiries[0]->id)->update([
            'updated_at' => Carbon::now()->addMinute(),
        ]);

        $summary = app(DashboardStats::class)->summary();

        $this->assertCount(5, $summary['recent_added_products']);
        $this->assertSame($products[5]->id, $summary['recent_added_products']->first()->id);
        $this->assertFalse($summary['recent_added_products']->contains('id', $products[0]->id));

        $this->assertCount(5, $summary['recent_updated_products']);
        $this->assertSame($products[0]->id, $summary['recent_updated_products']->first()->id);

        $this->assertCount(5, $summary['recent_received_inquiries']);
        $this->assertSame($inquiries[5]->id, $summary['recent_received_inquiries']->first()->id);
        $this->assertFalse($summary['recent_received_inquiries']->contains('id', $inquiries[0]->id));

        $this->assertCount(5, $summary['recent_updated_inquiries']);
        $this->assertSame($inquiries[0]->id, $summary['recent_updated_inquiries']->first()->id);
    }

    public function test_dashboard_stats_service_rejects_guests_and_non_administrators(): void
    {
        auth()->logout();
        $this->get('/admin')->assertRedirect('/admin/login');

        try {
            app(DashboardStats::class)->summary();
            $this->fail('Guests must not read dashboard statistics.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $regular = User::factory()->create(['is_admin' => false])->refresh();
        $this->actingAs($regular);
        $this->get('/admin')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(DashboardStats::class)->summary();
    }

    public function test_dashboard_stats_uses_constant_aggregate_queries_without_n_plus_one(): void
    {
        $categories = Category::factory()->count(5)->create();
        $products = Product::factory()->count(12)->for($categories->first())->published()->create();
        $inquiries = Inquiry::factory()->count(12)->quote()->create();
        foreach ($inquiries as $index => $inquiry) {
            $inquiry->inquiryProducts()->create(['product_id' => $products[$index]->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $summary = app(DashboardStats::class)->summary();
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(12, $summary['products']['total']);
        $this->assertSame(12, $summary['inquiries']['total']);
        $this->assertLessThanOrEqual(10, $queryCount, "Expected constant aggregate queries, got {$queryCount}.");
    }
}
