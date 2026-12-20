<div class="category-add-slot-wrap">
    <x-admin.add-slot-card
        label="Add another category"
        description="Create multiple categories in one submission."
        icon="heroicon-o-plus"
        action="mountAction('add', {}, { schemaComponent: 'form.categories' })"
        loading-target="mountAction"
        loading-label="Adding category…"
        size="category"
        color="brand"
    />
</div>
