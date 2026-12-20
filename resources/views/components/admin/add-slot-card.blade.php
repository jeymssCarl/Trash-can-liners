@props([
    'label' => 'Add item',
    'description' => null,
    'icon' => 'heroicon-o-plus',
    'action' => null,
    'loadingTarget' => null,
    'loadingLabel' => 'Adding…',
    'disabled' => false,
    'ariaLabel' => null,
    'size' => 'default',
    'color' => 'brand',
])

<button
    type="button"
    @if ($action)
        wire:click="{{ $action }}"
    @endif
    @if ($loadingTarget)
        wire:loading.attr="disabled"
        wire:loading.class="is-loading"
        wire:target="{{ $loadingTarget }}"
    @endif
    @disabled($disabled)
    aria-label="{{ $ariaLabel ?? ($description ? "{$label}. {$description}" : $label) }}"
    {{ $attributes->class([
        'admin-add-slot-card',
        "admin-add-slot-card--{$size}",
        "admin-add-slot-card--{$color}",
    ]) }}
>
    <span class="admin-add-slot-card__body">
        <span class="admin-add-slot-card__icon-circle" aria-hidden="true">
            @if ($loadingTarget)
                <span class="admin-add-slot-card__icon-wrap" wire:loading.remove wire:target="{{ $loadingTarget }}">
                    <x-filament::icon :icon="$icon" class="admin-add-slot-card__icon" />
                </span>
                <svg
                    wire:loading.flex
                    wire:target="{{ $loadingTarget }}"
                    class="admin-add-slot-card__spinner"
                    viewBox="0 0 24 24"
                    fill="none"
                    aria-hidden="true"
                >
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.25" opacity="0.25" />
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" />
                </svg>
            @else
                <span class="admin-add-slot-card__icon-wrap">
                    <x-filament::icon :icon="$icon" class="admin-add-slot-card__icon" />
                </span>
            @endif
        </span>

        <span class="admin-add-slot-card__label">
            @if ($loadingTarget)
                <span wire:loading.remove wire:target="{{ $loadingTarget }}">{{ $label }}</span>
                <span wire:loading.inline wire:target="{{ $loadingTarget }}">{{ $loadingLabel }}</span>
            @else
                {{ $label }}
            @endif
        </span>

        @if (filled($description))
            <span class="admin-add-slot-card__description">{{ $description }}</span>
        @endif
    </span>
</button>
