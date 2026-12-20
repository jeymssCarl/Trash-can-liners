<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    private const HAS_PRODUCTS = 'This category contains products and cannot be deleted. You can deactivate it instead.';

    public function getSubheading(): ?string
    {
        return $this->getRecord()->products()->exists() ? self::HAS_PRODUCTS : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalHeading('Delete category?')
                ->modalDescription(fn (Category $record): string => "Are you sure you want to delete \"{$record->name}\"? This category will be permanently removed. This action cannot be undone.")
                ->modalSubmitActionLabel('Delete category')
                ->failureNotificationTitle(self::HAS_PRODUCTS)
                ->using(function (Category $record): bool {
                    if ($record->products()->exists()) {
                        return false;
                    }

                    try {
                        return (bool) $record->delete();
                    } catch (QueryException $exception) {
                        // A product can be linked between the check and the DELETE.
                        if ($record->products()->exists()) {
                            return false;
                        }

                        throw $exception;
                    }
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return CategoryResource::saveCategory($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return CategoryResource::getUrl();
    }
}
