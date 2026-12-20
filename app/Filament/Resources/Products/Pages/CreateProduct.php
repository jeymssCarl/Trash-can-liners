<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductForm;
use App\Filament\Resources\Products\ProductResource;
use App\Services\ProductEditor;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Notification;
use Filament\Resources\Events\RecordCreated;
use Filament\Resources\Events\RecordSaved;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected static bool $canCreateAnother = false;

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Repeater::make('products')
                ->hiddenLabel()
                ->columnSpanFull()
                ->defaultItems(1)
                ->required()
                ->minItems(1)
                ->reorderable(false)
                ->collapsible()
                ->partiallyRenderAfterActionsCalled(false)
                ->itemLabel(function (array $state, int $index): string {
                    $name = trim((string) ($state['name'] ?? ''));

                    return 'Product '.($index + 1).' — '.($name !== '' ? $name : 'New product');
                })
                ->columns(['xl' => 5])
                ->schema(ProductForm::entryComponents(isCreate: true))
                // Preserve UUID keys for accurate field-level error reporting and independent upload state.
                ->mutateDehydratedStateUsing(fn (array $state): array => $state)
                ->addAction(fn (Action $action): Action => $action
                    ->label('Add another product')
                    ->icon(Heroicon::OutlinedPlus)
                    ->extraAttributes(['class' => 'product-repeater-hidden-add'])
                    ->after(fn () => $this->dispatch('product-added')))
                ->extraAttributes([
                    'class' => 'product-batch-repeater',
                    'x-on:product-added.window' => <<<'JS'
                        $nextTick(() => {
                            const items = [...$el.querySelectorAll('.fi-fo-repeater-item')]
                                .filter((el) => !el.closest('.fi-fo-repeater-item-content .fi-fo-repeater'));
                            if (items.length > 1) {
                                items.slice(0, -1).forEach((card) => {
                                    const nameInput = card.querySelector('input[type=text]');
                                    const content = card.querySelector('.fi-fo-repeater-item-content');
                                    if (nameInput && nameInput.value.trim() !== '' && content && getComputedStyle(content).display !== 'none') {
                                        card.querySelector('.fi-fo-repeater-item-header')?.click();
                                    }
                                });
                            }
                            const last = items[items.length - 1];
                            if (last) {
                                last.dispatchEvent(new CustomEvent('expand'));
                                const input = last.querySelector('input[type=text]');
                                input?.focus({ preventScroll: true });
                                last.scrollIntoView({ block: 'nearest' });
                            }
                        })
                        JS,
                    'x-on:form-validation-error.window' => <<<'JS'
                        $nextTick(() => {
                            const items = [...$el.querySelectorAll('.fi-fo-repeater-item')]
                                .filter((el) => !el.closest('.fi-fo-repeater-item-content .fi-fo-repeater'));
                            let firstInvalidField = null;
                            items.forEach((card) => {
                                const invalid = card.querySelector('[data-validation-error], .fi-invalid, .fi-fo-field-wrp-error-message, .fi-fo-field-error-message');
                                if (invalid) {
                                    card.dispatchEvent(new CustomEvent('expand'));
                                    if (!firstInvalidField) {
                                        firstInvalidField = card.querySelector('.fi-invalid input, .fi-invalid select, .fi-invalid textarea') || card;
                                    }
                                }
                            });
                            if (firstInvalidField) {
                                firstInvalidField.scrollIntoView({ block: 'center' });
                                if (typeof firstInvalidField.focus === 'function') {
                                    firstInvalidField.focus({ preventScroll: true });
                                }
                            }
                        })
                        JS,
                ])
                ->deletable(fn (?array $state): bool => count($state ?? []) > 1)
                ->deleteAction(fn (Action $action): Action => $action
                    ->label(function (array $arguments): string {
                        $index = array_search($arguments['item'] ?? null, array_keys($this->data['products'] ?? []), true);

                        return 'Remove product '.(((int) $index) + 1);
                    })
                    ->requiresConfirmation()
                    ->modal(function (array $arguments): bool {
                        $item = $this->data['products'][$arguments['item'] ?? ''] ?? [];

                        return $this->entryHasUnsavedData($item);
                    })
                    ->modalHeading('Remove this unsaved product?')
                    ->modalDescription('Your entered information and temporary uploads for this product will be discarded.')
                    ->modalSubmitActionLabel('Remove product')
                    ->before(function (array $arguments): void {
                        $item = $this->data['products'][$arguments['item'] ?? ''] ?? [];
                        $this->cleanupTemporaryUploads($item);
                    })),
        ]);
    }

    /**
     * Bottom action bar: [ Create ] [ Cancel ] on left, [ + Add another product ] on far right.
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCancelFormAction(),
            Action::make('addProduct')
                ->label('Add another product')
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->extraAttributes(['class' => 'product-add'])
                ->action("mountAction('add', {}, { schemaComponent: 'form.products' })"),
        ];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label(function (): string {
                $count = count($this->data['products'] ?? []);

                return $count > 1 ? "Create {$count} products" : 'Create';
            })
            ->extraAttributes([
                'aria-live' => 'polite',
                'wire:loading.attr' => 'disabled',
            ]);
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->color('gray')
            ->requiresConfirmation()
            ->modal(fn (): bool => $this->hasUnsavedChanges())
            ->modalHeading('Discard unsaved products?')
            ->modalDescription('You have unsaved product information or temporary uploads. Leaving now will discard them.')
            ->modalSubmitActionLabel('Discard and leave')
            ->modalCancelActionLabel('Stay on page')
            ->action(function (): void {
                foreach ($this->data['products'] ?? [] as $entry) {
                    if (is_array($entry)) {
                        $this->cleanupTemporaryUploads($entry);
                    }
                }
                $this->redirect(ProductResource::getUrl());
            });
    }

    public function hasUnsavedChanges(): bool
    {
        $entries = $this->data['products'] ?? [];
        if (count($entries) > 1) {
            return true;
        }

        foreach ($entries as $entry) {
            if (is_array($entry) && $this->entryHasUnsavedData($entry)) {
                return true;
            }
        }

        return false;
    }

    private function entryHasUnsavedData(array $item): bool
    {
        return filled($item['name'] ?? null)
            || filled($item['category_id'] ?? null)
            || filled($item['price'] ?? null)
            || filled($item['short_description'] ?? null)
            || filled($item['description'] ?? null)
            || ! empty($item['sizes'])
            || ! empty($item['specifications'])
            || ! empty($item['cover_upload'])
            || filled($item['cover_alt_text'] ?? null)
            || ! empty($item['uploads'])
            || (string) ($item['sort_order'] ?? '0') !== '0'
            || ($item['status'] ?? ProductStatus::Draft->value) !== ProductStatus::Draft->value
            || (bool) ($item['is_featured'] ?? false);
    }

    private function cleanupTemporaryUploads(array $item): void
    {
        $files = [];
        foreach (['cover_upload', 'uploads'] as $field) {
            $value = $item[$field] ?? null;
            if ($value instanceof TemporaryUploadedFile) {
                $files[] = $value;
            } elseif (is_array($value)) {
                foreach ($value as $candidate) {
                    if ($candidate instanceof TemporaryUploadedFile) {
                        $files[] = $candidate;
                    }
                }
            }
        }

        foreach ($files as $file) {
            try {
                $file->delete();
            } catch (Throwable) {
                // Ignore already-cleaned temporary files.
            }
        }
    }

    #[Exposed]
    public function create(bool $another = false): void
    {
        if ($this->isCreating) {
            return;
        }

        $this->authorizeAccess();
        $this->callHook('beforeValidate');

        try {
            $data = $this->form->getState();
        } catch (ValidationException $exception) {
            $this->onValidationError($exception);
            $this->dispatch('form-validation-error', livewireId: $this->getId());
            throw $exception;
        }

        $this->callHook('afterValidate');
        $this->isCreating = true;

        try {
            $created = app(ProductEditor::class)->saveBatch($data['products'] ?? []);
        } catch (Throwable $exception) {
            $this->record = null;
            $this->isCreating = false;

            if ($exception instanceof ValidationException) {
                $this->onValidationError($exception);
                $this->dispatch('form-validation-error', livewireId: $this->getId());
                throw $exception;
            }

            report($exception);
            Notification::make()
                ->danger()
                ->title('No products were created.')
                ->body('Your entries and uploads are still here. Please review them and try saving again.')
                ->send();

            return;
        }

        foreach ($created as [$product, $values]) {
            RecordCreated::dispatch($product, $values, $this);
            RecordSaved::dispatch($product, $values, $this);
        }

        $this->rememberData();
        $count = count($created);

        Notification::make()
            ->success()
            ->title($count === 1
                ? 'Product created successfully.'
                : "{$count} products created successfully.")
            ->send();

        $this->redirect($this->getRedirectUrl());
    }

    public function getFormContentComponent(): Component
    {
        $component = parent::getFormContentComponent();

        if ($component instanceof Form) {
            // Allow server-side batch validation to run even when an invalid entry is collapsed,
            // so collapsed product cards auto-expand and display inline errors cleanly.
            $component->extraAttributes(['novalidate' => true]);
        }

        return $component;
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl();
    }
}
