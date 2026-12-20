<button
    type="button"
    class="fi-btn fi-size-md product-bulk-delete-btn"
    x-bind:class="getSelectedRecordsCount() > 0 ? 'fi-color-danger is-active' : 'is-disabled'"
    x-bind:disabled="getSelectedRecordsCount() === 0 || isLoading"
    x-bind:aria-disabled="(getSelectedRecordsCount() === 0 || isLoading) ? 'true' : 'false'"
    x-on:click="if (getSelectedRecordsCount() > 0) { $wire.openBulkDeleteModal([...selectedRecords]) }"
    wire:loading.attr="disabled"
    wire:target="openBulkDeleteModal,callMountedAction"
>
    <x-filament::icon icon="heroicon-o-trash" class="fi-icon" />
    <span x-text="getSelectedRecordsCount() > 0 ? `Delete selected (${getSelectedRecordsCount()})` : 'Delete selected'">
        Delete selected
    </span>
</button>
