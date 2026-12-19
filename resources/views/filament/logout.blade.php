<form method="POST" action="{{ filament()->getLogoutUrl() }}" class="border-t border-gray-200 p-4">
    @csrf
    <button type="submit" class="flex min-h-11 w-full cursor-pointer items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-primary-700">
        <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" class="size-5" />
        Log out
    </button>
</form>
