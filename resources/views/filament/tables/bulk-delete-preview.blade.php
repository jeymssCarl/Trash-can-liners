@php
    $count = count($items);
@endphp

<div
    class="bulk-delete-preview"
    x-data
    x-init="$nextTick(() => {
        const modal = $el.closest('.fi-modal-window');
        const cancelBtn = modal?.querySelector('.fi-modal-footer-actions button:not([type=submit]):not(.fi-color-danger)');
        cancelBtn?.focus();
    })"
>
    <p class="bulk-delete-summary">
        {{ $count === 1 ? 'Review the selected product before continuing.' : 'Review the selected products before continuing.' }}
    </p>

    @if ($count > 0)
        <ul class="bulk-delete-list" aria-label="Selected products to delete">
            @foreach ($items as $item)
                <li class="bulk-delete-item">
                    @if ($item['thumb'])
                        <img
                            src="{{ $item['thumb'] }}"
                            alt="{{ $item['alt'] }}"
                            class="bulk-delete-thumb"
                        />
                    @else
                        <span class="bulk-delete-thumb bulk-delete-thumb-empty" aria-hidden="true">
                            <x-filament::icon icon="heroicon-o-photo" class="size-4" />
                        </span>
                    @endif
                    <div class="bulk-delete-item-meta">
                        <span class="bulk-delete-item-name">{{ $item['name'] }}</span>
                        @if ($item['category'])
                            <span class="bulk-delete-item-category">{{ $item['category'] }}</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <p class="bulk-delete-warning">
        This action cannot be undone.
    </p>
</div>
