<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Inquiry;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardStats
{
    public const RECENT_LIMIT = 5;

    /**
     * @return array{
     *     products: array{total: int, published: int, draft: int},
     *     categories: array{total: int, active: int, inactive: int},
     *     inquiries: array{
     *         total: int,
     *         new: int,
     *         under_review: int,
     *         responded: int,
     *         closed: int,
     *         quote: int,
     *         general: int,
     *     },
     *     status_distribution: list<array{status: InquiryStatus, count: int, percentage: float}>,
     *     type_distribution: list<array{type: InquiryType, count: int, percentage: float}>,
     *     recent_added_products: Collection<int, Product>,
     *     recent_updated_products: Collection<int, Product>,
     *     recent_received_inquiries: Collection<int, Inquiry>,
     *     recent_updated_inquiries: Collection<int, Inquiry>,
     * }
     */
    public function summary(int $recentLimit = self::RECENT_LIMIT): array
    {
        Gate::authorize('viewAny', Product::class);
        Gate::authorize('viewAny', Category::class);
        Gate::authorize('viewAny', Inquiry::class);

        $productRow = DB::table('products')->selectRaw(
            'COUNT(*) AS total,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS published,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft',
            [ProductStatus::Published->value, ProductStatus::Draft->value]
        )->first();

        $categoryRow = DB::table('categories')->selectRaw(
            'COUNT(*) AS total,
             SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active'
        )->first();

        $inquiryRow = DB::table('inquiries')->selectRaw(
            'COUNT(*) AS total,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS new_count,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS under_review_count,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS responded_count,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS closed_count,
             SUM(CASE WHEN inquiry_type = ? THEN 1 ELSE 0 END) AS quote_count,
             SUM(CASE WHEN inquiry_type = ? THEN 1 ELSE 0 END) AS general_count',
            [
                InquiryStatus::New->value,
                InquiryStatus::UnderReview->value,
                InquiryStatus::Responded->value,
                InquiryStatus::Closed->value,
                InquiryType::Quote->value,
                InquiryType::General->value,
            ]
        )->first();

        $totalCategories = (int) ($categoryRow->total ?? 0);
        $activeCategories = (int) ($categoryRow->active ?? 0);

        $inquiries = [
            'total' => (int) ($inquiryRow->total ?? 0),
            'new' => (int) ($inquiryRow->new_count ?? 0),
            'under_review' => (int) ($inquiryRow->under_review_count ?? 0),
            'responded' => (int) ($inquiryRow->responded_count ?? 0),
            'closed' => (int) ($inquiryRow->closed_count ?? 0),
            'quote' => (int) ($inquiryRow->quote_count ?? 0),
            'general' => (int) ($inquiryRow->general_count ?? 0),
        ];

        $totalInquiries = $inquiries['total'];

        $statusDistribution = [
            $this->distributionRow('status', InquiryStatus::New, $inquiries['new'], $totalInquiries),
            $this->distributionRow('status', InquiryStatus::UnderReview, $inquiries['under_review'], $totalInquiries),
            $this->distributionRow('status', InquiryStatus::Responded, $inquiries['responded'], $totalInquiries),
            $this->distributionRow('status', InquiryStatus::Closed, $inquiries['closed'], $totalInquiries),
        ];

        $typeDistribution = [
            $this->distributionRow('type', InquiryType::Quote, $inquiries['quote'], $totalInquiries),
            $this->distributionRow('type', InquiryType::General, $inquiries['general'], $totalInquiries),
        ];

        return [
            'products' => [
                'total' => (int) ($productRow->total ?? 0),
                'published' => (int) ($productRow->published ?? 0),
                'draft' => (int) ($productRow->draft ?? 0),
            ],
            'categories' => [
                'total' => $totalCategories,
                'active' => $activeCategories,
                'inactive' => max(0, $totalCategories - $activeCategories),
            ],
            'inquiries' => $inquiries,
            'status_distribution' => $statusDistribution,
            'type_distribution' => $typeDistribution,
            'recent_added_products' => Product::query()
                ->with('category')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($recentLimit)
                ->get(),
            'recent_updated_products' => Product::query()
                ->with('category')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit($recentLimit)
                ->get(),
            'recent_received_inquiries' => Inquiry::query()
                ->withCount('inquiryProducts')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($recentLimit)
                ->get(),
            'recent_updated_inquiries' => Inquiry::query()
                ->withCount('inquiryProducts')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit($recentLimit)
                ->get(),
        ];
    }

    private function distributionRow(string $key, InquiryStatus|InquiryType $enum, int $count, int $total): array
    {
        return [
            $key => $enum,
            'count' => $count,
            'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
        ];
    }
}
