<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\SizeUnit;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSize;
use App\Services\ProductEditor;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    #[Locked]
    public string $revision;

    public function getSubheading(): ?string
    {
        return $this->getRecord()->inquiryProducts()->exists()
            ? 'This product is linked to an inquiry and cannot be deleted. Choose Draft to take it out of the catalog.'
            : null;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();
        $this->revision = ProductEditor::revision($product);

        $data['sizes'] = $product->sizes
            ->map(fn (ProductSize $size): array => [
                'id' => $size->id,
                'width' => ProductSize::trimDimension((string) $size->width),
                'length' => ProductSize::trimDimension((string) $size->length),
                'unit' => $size->unit instanceof SizeUnit ? $size->unit->value : (string) $size->unit,
            ])
            ->values()
            ->all();

        $data['specifications'] = $product->specifications->toArray();

        $cover = $product->images->first(fn (ProductImage $image): bool => $image->is_primary);
        $data['cover_image_id'] = $cover?->id;
        $data['cover_upload'] = $cover?->image_path;
        $data['cover_alt_text'] = $cover?->alt_text;

        $data['gallery'] = $product->images
            ->filter(fn (ProductImage $image): bool => ! $image->is_primary)
            ->map(fn (ProductImage $image): array => [
                'id' => $image->id,
                'file' => $image->image_path,
                'alt_text' => $image->alt_text,
            ])
            ->values()
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $saved = app(ProductEditor::class)->save($record, $data, $this->revision);
        $this->revision = ProductEditor::revision($saved);

        return $saved;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalHeading('Delete product?')
                ->modalDescription(fn (Product $record): string => "Are you sure you want to delete \"{$record->name}\"?")
                ->modalContent(fn (): View => view('filament.tables.single-delete-confirm'))
                ->modalSubmitActionLabel('Delete product')
                ->successNotificationTitle('Product deleted successfully.')
                ->failureNotificationTitle('The product changed or is linked to an inquiry. Reload and check it before deleting.')
                ->using(fn (Product $record): bool => app(ProductEditor::class)->delete($record, $this->revision)),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl();
    }
}
