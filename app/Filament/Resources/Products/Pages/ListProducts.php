<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\ProductEditor;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    #[Locked]
    public ?string $singleDeleteRevision = null;

    /**
     * @var array<int, string>
     */
    #[Locked]
    public array $bulkDeleteSnapshot = [];

    /**
     * @var list<array{id: int, name: string, category: ?string, thumb: ?string, alt: string}>
     */
    #[Locked]
    public array $bulkDeletePreview = [];

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Create product')->icon('heroicon-o-plus')];
    }

    public function updatedTableSearch(): void
    {
        parent::updatedTableSearch();
        $this->deselectAllTableRecords();
    }

    public function updatedTableFilters(): void
    {
        parent::updatedTableFilters();
        $this->deselectAllTableRecords();
    }

    public function updatedTableSortColumn(): void
    {
        $this->deselectAllTableRecords();
    }

    public function updatedTableSortDirection(): void
    {
        $this->deselectAllTableRecords();
    }

    public function updatedTableRecordsPerPage(): void
    {
        parent::updatedTableRecordsPerPage();
        $this->deselectAllTableRecords();
    }

    public function setPage(int|string $page, ?string $pageName = null): void
    {
        $this->deselectAllTableRecords();
        parent::setPage($page, $pageName);
    }

    /**
     * Validate selection server-side, snapshot revisions, and open the bulk delete confirmation modal.
     *
     * @param  array<int, int|string>  $recordKeys
     */
    public function openBulkDeleteModal(array $recordKeys): void
    {
        Gate::authorize('viewAny', Product::class);

        $ids = collect($recordKeys)
            ->map(fn ($key): int => (int) $key)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            $this->deselectAllTableRecords();
            Notification::make()
                ->warning()
                ->title('Select at least one eligible product to delete.')
                ->send();

            return;
        }

        $products = Product::query()
            ->whereIn('id', $ids->all())
            ->with(['primaryImage', 'images', 'category'])
            ->withExists('inquiryProducts')
            ->get()
            ->keyBy('id');

        $snapshot = [];
        $preview = [];
        $staleOrBlocked = false;

        foreach ($ids as $id) {
            /** @var ?Product $product */
            $product = $products->get($id);
            if (! $product || ! Gate::allows('delete', $product)) {
                $staleOrBlocked = true;

                continue;
            }

            $snapshot[$product->id] = ProductEditor::revision($product);
            $displayImage = $product->displayImage();
            $imagePath = $displayImage?->image_path;
            $preview[] = [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category?->name,
                'thumb' => filled($imagePath) ? Storage::disk('public')->url($imagePath) : null,
                'alt' => $displayImage?->alt_text ?? $product->name,
            ];
        }

        if ($staleOrBlocked || $snapshot === []) {
            $this->bulkDeleteSnapshot = [];
            $this->bulkDeletePreview = [];
            $this->deselectAllTableRecords();

            Notification::make()
                ->warning()
                ->title('Selection updated — please review before deleting.')
                ->body('One or more selected products were removed, became linked to an inquiry, or cannot be deleted.')
                ->send();

            return;
        }

        $this->bulkDeleteSnapshot = $snapshot;
        $this->bulkDeletePreview = $preview;
        $this->mountAction('bulkDelete');
    }

    public function bulkDeleteAction(): Action
    {
        return Action::make('bulkDelete')
            ->requiresConfirmation()
            ->color('danger')
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading(function (): string {
                $count = count($this->bulkDeleteSnapshot);

                return $count === 1 ? 'Delete 1 product?' : "Delete {$count} products?";
            })
            ->modalDescription(function (): string {
                $count = count($this->bulkDeleteSnapshot);

                return $count === 1
                    ? 'You are about to delete 1 selected product.'
                    : "You are about to delete {$count} selected products.";
            })
            ->modalContent(fn (): View => view('filament.tables.bulk-delete-preview', [
                'items' => $this->bulkDeletePreview,
            ]))
            ->modalSubmitActionLabel(function (): string {
                $count = count($this->bulkDeleteSnapshot);

                return $count === 1 ? 'Delete 1 product' : "Delete {$count} products";
            })
            ->action(function (): void {
                try {
                    $deleted = app(ProductEditor::class)->deleteMany($this->bulkDeleteSnapshot);
                } catch (ValidationException $error) {
                    $this->bulkDeleteSnapshot = [];
                    $this->bulkDeletePreview = [];
                    $this->deselectAllTableRecords();
                    $message = collect($error->errors())->flatten()->first()
                        ?? 'Selected products could not be deleted. No products were removed.';

                    Notification::make()
                        ->danger()
                        ->title('Bulk deletion cancelled')
                        ->body((string) $message)
                        ->send();

                    return;
                } catch (Throwable $error) {
                    report($error);
                    $this->bulkDeleteSnapshot = [];
                    $this->bulkDeletePreview = [];

                    Notification::make()
                        ->danger()
                        ->title('No products were deleted.')
                        ->body('An unexpected error occurred while deleting products. Please try again.')
                        ->send();

                    return;
                }

                $this->bulkDeleteSnapshot = [];
                $this->bulkDeletePreview = [];
                $this->deselectAllTableRecords();
                $this->reconcilePaginationAfterDelete();

                Notification::make()
                    ->success()
                    ->title($deleted === 1
                        ? '1 product deleted successfully.'
                        : "{$deleted} products deleted successfully.")
                    ->send();
            });
    }

    public function reconcilePaginationAfterDelete(): void
    {
        $this->flushCachedTableRecords();
        $page = (int) $this->getTablePage();
        if ($page > 1 && $this->getTableRecords()->isEmpty()) {
            $this->setPage(max(1, $page - 1), $this->getTablePaginationPageName());
        }
    }
}
