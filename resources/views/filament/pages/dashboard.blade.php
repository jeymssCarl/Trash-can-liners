@php
    use App\Enums\ProductStatus;
    use App\Filament\Pages\Profile;
    use App\Filament\Pages\Settings;
    use App\Filament\Resources\Administrators\AdministratorResource;
    use App\Filament\Resources\Categories\CategoryResource;
    use App\Filament\Resources\Inquiries\InquiryResource;
    use App\Filament\Resources\Products\ProductResource;
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Core Catalog & Inquiry Statistics --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <a href="{{ ProductResource::getUrl() }}" class="block rounded-xl bg-white p-5 shadow-xs ring-1 ring-gray-950/5 transition hover:ring-primary-600/40 focus-visible:outline-2 focus-visible:outline-primary-700">
                <p class="text-sm font-medium text-gray-600">Total products</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950">{{ $stats['products']['total'] }}</p>
                <p class="mt-2 text-xs text-gray-600">
                    {{ $stats['products']['published'] }} published &middot; {{ $stats['products']['draft'] }} draft
                </p>
            </a>

            <a href="{{ CategoryResource::getUrl() }}" class="block rounded-xl bg-white p-5 shadow-xs ring-1 ring-gray-950/5 transition hover:ring-primary-600/40 focus-visible:outline-2 focus-visible:outline-primary-700">
                <p class="text-sm font-medium text-gray-600">Total categories</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950">{{ $stats['categories']['total'] }}</p>
                <p class="mt-2 text-xs text-gray-600">
                    {{ $stats['categories']['active'] }} active &middot; {{ $stats['categories']['inactive'] }} inactive
                </p>
            </a>

            <a href="{{ InquiryResource::getUrl() }}" class="block rounded-xl bg-white p-5 shadow-xs ring-1 ring-gray-950/5 transition hover:ring-primary-600/40 focus-visible:outline-2 focus-visible:outline-primary-700">
                <p class="text-sm font-medium text-gray-600">Total inquiries</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950">{{ $stats['inquiries']['total'] }}</p>
                <p class="mt-2 text-xs text-gray-600">
                    {{ $stats['inquiries']['quote'] }} quote requests &middot; {{ $stats['inquiries']['general'] }} general
                </p>
            </a>

            <a href="{{ InquiryResource::getUrl() }}" class="block rounded-xl bg-white p-5 shadow-xs ring-1 ring-gray-950/5 transition hover:ring-primary-600/40 focus-visible:outline-2 focus-visible:outline-primary-700">
                <p class="text-sm font-medium text-gray-600">New inquiries</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight text-gray-950">{{ $stats['inquiries']['new'] }}</p>
                <p class="mt-2 text-xs text-gray-600">
                    {{ $stats['inquiries']['under_review'] }} under review &middot; {{ $stats['inquiries']['responded'] }} responded &middot; {{ $stats['inquiries']['closed'] }} closed
                </p>
            </a>
        </div>

        {{-- Inquiry Overview: Status & Type Distribution --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-filament::section>
                <x-slot name="heading">Inquiry status distribution</x-slot>
                <x-slot name="description">Breakdown across New, Under Review, Responded and Closed inquiries.</x-slot>

                <dl class="space-y-4">
                    @foreach ($stats['status_distribution'] as $row)
                        <div>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <dt>
                                    <x-filament::badge :color="$row['status']->getColor()">
                                        {{ $row['status']->getLabel() }}
                                    </x-filament::badge>
                                </dt>
                                <dd class="font-medium text-gray-950">
                                    {{ $row['count'] }}
                                    <span class="font-normal text-gray-500">({{ $row['percentage'] }}%)</span>
                                </dd>
                            </div>
                            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                                <div class="h-full rounded-full bg-primary-600" style="width: {{ $row['percentage'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Inquiry type distribution</x-slot>
                <x-slot name="description">Comparison of quote requests and general customer inquiries.</x-slot>

                <dl class="space-y-4">
                    @foreach ($stats['type_distribution'] as $row)
                        <div>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <dt>
                                    <x-filament::badge :color="$row['type']->getColor()">
                                        {{ $row['type']->getLabel() }}
                                    </x-filament::badge>
                                </dt>
                                <dd class="font-medium text-gray-950">
                                    {{ $row['count'] }}
                                    <span class="font-normal text-gray-500">({{ $row['percentage'] }}%)</span>
                                </dd>
                            </div>
                            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                                <div class="h-full rounded-full bg-primary-600" style="width: {{ $row['percentage'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </dl>

                @if ($stats['inquiries']['total'] === 0)
                    <p class="mt-4 text-sm text-gray-500">No inquiries have been recorded yet.</p>
                @endif
            </x-filament::section>
        </div>

        {{-- Recent Inquiries --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-filament::section>
                <x-slot name="heading">Recently received inquiries</x-slot>
                <x-slot name="description">Latest submissions ordered by submission date.</x-slot>

                @if ($stats['recent_received_inquiries']->isEmpty())
                    <p class="text-sm text-gray-500">No inquiries received yet.</p>
                @else
                    <ul class="-my-2 divide-y divide-gray-200">
                        @foreach ($stats['recent_received_inquiries'] as $inquiry)
                            <li class="py-3">
                                <a href="{{ InquiryResource::getUrl('view', ['record' => $inquiry]) }}" class="-mx-2 flex items-start justify-between gap-3 rounded-lg p-2 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium text-gray-950">{{ $inquiry->customer_name }}</p>
                                        <p class="mt-0.5 truncate font-mono text-xs text-gray-500">{{ $inquiry->inquiry_reference }}</p>
                                        <p class="mt-1 text-xs text-gray-600">
                                            {{ $inquiry->inquiry_type->getLabel() }}
                                            @if ($inquiry->inquiry_products_count > 0)
                                                &middot; {{ $inquiry->inquiry_products_count }} {{ $inquiry->inquiry_products_count === 1 ? 'product' : 'products' }}
                                            @endif
                                            &middot; {{ $inquiry->created_at?->format('M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <x-filament::badge :color="$inquiry->status->getColor()" class="shrink-0">
                                        {{ $inquiry->status->getLabel() }}
                                    </x-filament::badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Recently updated inquiries</x-slot>
                <x-slot name="description">Inquiries most recently modified or marked responded.</x-slot>

                @if ($stats['recent_updated_inquiries']->isEmpty())
                    <p class="text-sm text-gray-500">No inquiries updated yet.</p>
                @else
                    <ul class="-my-2 divide-y divide-gray-200">
                        @foreach ($stats['recent_updated_inquiries'] as $inquiry)
                            <li class="py-3">
                                <a href="{{ InquiryResource::getUrl('view', ['record' => $inquiry]) }}" class="-mx-2 flex items-start justify-between gap-3 rounded-lg p-2 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium text-gray-950">{{ $inquiry->customer_name }}</p>
                                        <p class="mt-0.5 truncate font-mono text-xs text-gray-500">{{ $inquiry->inquiry_reference }}</p>
                                        <p class="mt-1 text-xs text-gray-600">
                                            Updated {{ $inquiry->updated_at?->format('M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <x-filament::badge :color="$inquiry->status->getColor()" class="shrink-0">
                                        {{ $inquiry->status->getLabel() }}
                                    </x-filament::badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        </div>

        {{-- Recent Products --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-filament::section>
                <x-slot name="heading">Recently added products</x-slot>
                <x-slot name="description">Newest product listings by creation date.</x-slot>

                @if ($stats['recent_added_products']->isEmpty())
                    <p class="text-sm text-gray-500">No products added yet.</p>
                @else
                    <ul class="-my-2 divide-y divide-gray-200">
                        @foreach ($stats['recent_added_products'] as $product)
                            <li class="py-3">
                                <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" class="-mx-2 flex items-start justify-between gap-3 rounded-lg p-2 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium text-gray-950">{{ $product->name }}</p>
                                        <p class="mt-1 text-xs text-gray-600">
                                            {{ $product->category?->name ?? 'Uncategorized' }}
                                            &middot; Added {{ $product->created_at?->format('M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <x-filament::badge :color="$product->status === ProductStatus::Published ? 'success' : 'gray'" class="shrink-0">
                                        {{ $product->status->name }}
                                    </x-filament::badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Recently updated products</x-slot>
                <x-slot name="description">Latest catalog edits by last updated timestamp.</x-slot>

                @if ($stats['recent_updated_products']->isEmpty())
                    <p class="text-sm text-gray-500">No products updated yet.</p>
                @else
                    <ul class="-my-2 divide-y divide-gray-200">
                        @foreach ($stats['recent_updated_products'] as $product)
                            <li class="py-3">
                                <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" class="-mx-2 flex items-start justify-between gap-3 rounded-lg p-2 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-700">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium text-gray-950">{{ $product->name }}</p>
                                        <p class="mt-1 text-xs text-gray-600">
                                            {{ $product->category?->name ?? 'Uncategorized' }}
                                            &middot; Updated {{ $product->updated_at?->format('M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <x-filament::badge :color="$product->status === ProductStatus::Published ? 'success' : 'gray'" class="shrink-0">
                                        {{ $product->status->name }}
                                    </x-filament::badge>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        </div>

        {{-- Website Sections Navigation --}}
        <x-filament::section>
            <x-slot name="heading">Website sections</x-slot>
            <x-slot name="description">Manage catalog records, inquiries, website settings and administrator accounts.</x-slot>

            <ul class="-my-2 divide-y divide-gray-200">
                @foreach ([ProductResource::class, CategoryResource::class, InquiryResource::class, Settings::class, AdministratorResource::class, Profile::class] as $section)
                    <li>
                        <a href="{{ $section::getUrl() }}" class="-mx-2 flex items-center gap-4 rounded-lg p-2 py-5 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-700">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-800">
                                <x-filament::icon :icon="$section::getNavigationIcon()" class="size-6" />
                            </span>
                            <span class="flex-1">
                                <span class="block font-semibold text-gray-950">{{ $section::getNavigationLabel() }}</span>
                                <span class="mt-1 block text-sm text-gray-600">{{ $section::DESCRIPTION }}</span>
                            </span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="size-5 text-gray-500" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>
