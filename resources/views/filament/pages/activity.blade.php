@php
    use App\Enums\ProductStatus;
    use App\Filament\Resources\Inquiries\InquiryResource;
    use App\Filament\Resources\Products\ProductResource;

    $resource = $inquiries ? InquiryResource::class : ProductResource::class;
    $tabs = $inquiries ? ['Received', 'Updated'] : ['Added', 'Updated'];
@endphp

<section class="admin-panel activity" x-data="{ updated: false }" aria-labelledby="{{ $key }}-title">
    <header class="panel-heading">
        <h2 id="{{ $key }}-title">{{ $inquiries ? 'Recent inquiries' : 'Recent products' }}</h2>
        <a class="panel-link" href="{{ $resource::getUrl() }}" aria-label="View all {{ $key }}">
            View all <x-filament::icon icon="heroicon-m-arrow-right" />
        </a>
    </header>
    <div class="activity-options" role="group" aria-label="Show {{ $key }} by date">
        @foreach ($tabs as $tab)
            <button type="button" x-on:click="updated = @js($loop->last)"
                x-bind:aria-pressed="{{ $loop->last ? 'updated' : '!updated' }}">{{ $tab }}</button>
        @endforeach
    </div>
    @foreach ([$latest, $changed] as $records)
        @php $isUpdate = $loop->last; @endphp
        <div x-show="{{ $isUpdate ? 'updated' : '!updated' }}" @if ($isUpdate) x-cloak @endif>
            @if ($records->isEmpty())
                <div class="activity-empty">
                    <x-filament::icon :icon="$resource::getNavigationIcon()" />
                    <p>{{ $inquiries ? ($isUpdate ? 'No inquiries updated yet.' : 'No inquiries received yet.') : ($isUpdate ? 'No products updated yet.' : 'No products added yet.') }}</p>
                </div>
            @else
                <ul>
                    @foreach ($records as $item)
                        @php
                            $name = $inquiries ? $item->customer_name : $item->name;
                            $date = $isUpdate ? $item->updated_at : $item->created_at;
                            $color = $inquiries ? $item->status->getColor() : ($item->status === ProductStatus::Published ? 'success' : 'gray');
                        @endphp
                        <li>
                            <a class="activity-row" href="{{ $resource::getUrl($inquiries ? 'view' : 'edit', ['record' => $item]) }}">
                                <span class="activity-symbol" aria-hidden="true">
                                    @if ($inquiries)
                                        {{ str($name)->squish()->explode(' ')->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}
                                    @else
                                        <x-filament::icon :icon="ProductResource::getNavigationIcon()" />
                                    @endif
                                </span>
                                <span class="activity-detail">
                                    <strong>{{ $name }}</strong>
                                    <span>
                                        @if ($inquiries)
                                            {{ $item->inquiry_type->getLabel() }}
                                            @if ($item->inquiry_products_count)
                                                &middot; {{ $item->inquiry_products_count }} {{ str('product')->plural($item->inquiry_products_count) }}
                                            @endif
                                        @else
                                            {{ $item->category?->name ?? 'Uncategorized' }}
                                        @endif
                                        &middot; <time datetime="{{ $date?->toIso8601String() }}">{{ $date?->format('M j, Y g:i A') }}</time>
                                    </span>
                                    @if ($inquiries)
                                        <small>{{ $item->inquiry_reference }}</small>
                                    @endif
                                </span>
                                <x-filament::badge :color="$color">{{ $inquiries ? $item->status->getLabel() : $item->status->name }}</x-filament::badge>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
</section>
