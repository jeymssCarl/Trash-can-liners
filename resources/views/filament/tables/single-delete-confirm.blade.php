<div
    class="single-delete-confirm"
    x-data
    x-init="$nextTick(() => {
        const modal = $el.closest('.fi-modal-window');
        const cancelBtn = modal?.querySelector('.fi-modal-footer-actions button:not([type=submit]):not(.fi-color-danger)');
        cancelBtn?.focus();
    })"
>
    <p class="single-delete-confirm__supporting">
        This product, including its sizes, specifications, and photos, will be permanently removed.
    </p>
    <p class="single-delete-confirm__warning">
        This action cannot be undone.
    </p>
</div>
