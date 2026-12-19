<x-filament-panels::page>
    <x-filament::section>
        <div class="flex flex-col items-start gap-5 py-3">
            <x-filament::icon :icon="$this->getNavigationIcon()" class="size-8 text-primary-700" />
            <div>
                <h2 class="text-lg font-semibold text-gray-950">Coming soon</h2>
                <p class="mt-1 text-gray-600">{{ $this::DESCRIPTION }} will appear here.</p>
            </div>
            <x-filament::link :href="\App\Filament\Pages\Dashboard::getUrl()" icon="heroicon-m-arrow-left">
                Back to dashboard
            </x-filament::link>
        </div>
    </x-filament::section>
</x-filament-panels::page>
