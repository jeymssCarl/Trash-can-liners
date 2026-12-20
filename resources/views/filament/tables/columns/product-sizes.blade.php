@php
    $sizes = $getRecord()->sizes;
    $total = $sizes->count();
    $preview = $sizes->take(2);
    $remaining = $sizes->slice(2);
    $remainingSummary = $remaining->map->formatted()->implode(', ');
@endphp

@if ($total === 0)
    <span class="fi-ta-placeholder">—</span>
@else
    <div
        x-data="{ expanded: false }"
        class="product-sizes-cell"
        x-on:click.stop
    >
        @foreach ($preview as $size)
            <span class="product-size-badge">{{ $size->formatted() }}</span>
        @endforeach

        @if ($remaining->isNotEmpty())
            <template x-if="expanded">
                <span class="contents">
                    @foreach ($remaining as $size)
                        <span class="product-size-badge">{{ $size->formatted() }}</span>
                    @endforeach
                </span>
            </template>

            <button
                type="button"
                class="product-size-more-btn"
                title="{{ $remainingSummary }}"
                x-bind:aria-expanded="expanded.toString()"
                x-on:click.prevent.stop="expanded = !expanded"
            >
                <span x-show="!expanded">+{{ $remaining->count() }} more</span>
                <span x-show="expanded" x-cloak>Show less</span>
            </button>
        @endif
    </div>
@endif
