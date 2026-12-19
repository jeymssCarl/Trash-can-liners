<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Website sections</x-slot>
        <x-slot name="description">Preview the sections below. Editing will be available later.</x-slot>

        <ul class="-my-2 divide-y divide-gray-200">
            @foreach ([\App\Filament\Pages\Products::class, \App\Filament\Pages\Categories::class, \App\Filament\Pages\Inquiries::class] as $section)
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
</x-filament-panels::page>
