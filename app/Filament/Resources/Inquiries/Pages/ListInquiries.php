<?php

namespace App\Filament\Resources\Inquiries\Pages;

use App\Enums\InquiryStatus;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\Inquiry;
use Filament\Resources\Pages\ListRecords;

class ListInquiries extends ListRecords
{
    protected static string $resource = InquiryResource::class;

    public function getSubheading(): ?string
    {
        $newCount = Inquiry::where('status', InquiryStatus::New)->count();

        if ($newCount === 0) {
            return null;
        }

        return $newCount === 1
            ? '1 new inquiry awaiting review.'
            : "{$newCount} new inquiries awaiting review.";
    }
}
