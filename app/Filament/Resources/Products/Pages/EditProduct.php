<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductEditor;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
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
        $product = $this->getRecord();
        $this->revision = ProductEditor::revision($product);
        $data['specifications'] = $product->specifications->toArray();
        $data['gallery'] = $product->images->sortByDesc('is_primary')
            ->map(fn (ProductImage $image): array => [
                'id' => $image->id, 'file' => $image->image_path, 'alt_text' => $image->alt_text,
            ])->values()->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ProductEditor::class)->save($record, $data, $this->revision);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Permanently delete the product, its photos and specifications? This cannot be undone.')
                ->failureNotificationTitle('The product changed or is linked to an inquiry. Reload and check it before deleting.')
                ->using(fn (Product $record): bool => app(ProductEditor::class)->delete($record, $this->revision)),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl();
    }
}
