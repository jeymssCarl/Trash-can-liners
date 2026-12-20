<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Notification;
use Filament\Resources\Events\RecordCreated;
use Filament\Resources\Events\RecordSaved;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use RuntimeException;
use Throwable;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected static bool $canCreateAnother = false;

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Repeater::make('categories')
                ->hiddenLabel()->columnSpanFull()->defaultItems(1)->required()->minItems(1)
                ->reorderable(false)->partiallyRenderAfterActionsCalled(false)
                ->itemLabel(fn (int $index): string => 'Category '.($index + 1))
                ->columns(['md' => 3])
                ->schema([
                    Group::make(CategoryResource::detailFields())->columnSpan(['md' => 2]),
                    Group::make(CategoryResource::availabilityFields()),
                ])
                // Keep each UUID through validation and persistence for field-level errors.
                ->mutateDehydratedStateUsing(fn (array $state): array => $state)
                ->addAction(fn (Action $action) => $this->styleAddAction($action)
                    ->label('Add another category')
                    ->after(fn () => $this->dispatch('category-added')))
                ->extraAttributes([
                    'x-on:category-added.window' => <<<'JS'
                        $nextTick(() => {
                            const card = $el.querySelector('.fi-fo-repeater-item:last-child')
                            card?.querySelector('input[type=text]')?.focus({ preventScroll: true })
                            card?.scrollIntoView({ block: 'nearest' })
                        })
                        JS,
                ])
                ->deletable(fn (?array $state): bool => count($state ?? []) > 1)
                ->deleteAction(fn (Action $action) => $action
                    ->label(function (array $arguments): string {
                        $index = array_search($arguments['item'] ?? null, array_keys($this->data['categories']), true);

                        return 'Remove category '.($index + 1);
                    })
                    ->requiresConfirmation()
                    ->modal(function (array $arguments): bool {
                        $item = $this->data['categories'][$arguments['item']] ?? [];

                        return filled($item['name'] ?? null) || filled($item['description'] ?? null)
                            || (string) ($item['sort_order'] ?? '') !== '0' || ! ($item['is_active'] ?? true);
                    })
                    ->modalHeading('Remove this category?')
                    ->modalDescription('The unsaved details in this entry will be lost.')
                    ->modalSubmitActionLabel('Remove')),
            View::make('filament.categories.add-category-slot')
                ->columnSpanFull(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->styleAddAction(Action::make('addCategory'))
                ->label('Add category')
                ->action("mountAction('add', {}, { schemaComponent: 'form.categories' })"),
        ];
    }

    private function styleAddAction(Action $action): Action
    {
        return $action->icon(Heroicon::OutlinedPlus)->color('gray')
            ->extraAttributes(['class' => 'category-add']);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(function (): string {
            $count = count($this->data['categories'] ?? []);

            return $count > 1 ? "Create {$count} categories" : 'Create category';
        })->extraAttributes(['aria-live' => 'polite']);
    }

    #[Exposed]
    public function create(bool $another = false): void
    {
        if ($this->isCreating) {
            return;
        }

        $this->authorizeAccess();
        $this->callHook('beforeValidate');
        $this->withValidator(function (Validator $validator): void {
            $validator->addRules(['data.categories.*.name' => 'distinct:strict']);
            $validator->setCustomMessages([
                'data.categories.*.name.distinct' => 'Use a different name for each category.',
            ]);
        });
        $data = $this->form->getState();
        $this->callHook('afterValidate');

        // The stock CreateRecord lifecycle saves and announces one model. Run
        // each model's hooks here, then announce the complete batch once.
        $this->isCreating = true;

        try {
            $created = DB::transaction(function () use ($data): array {
                $created = [];

                foreach ($data['categories'] as $key => $entry) {
                    $values = $this->mutateFormDataBeforeCreate($entry);
                    $this->record = null;
                    $this->callHook('beforeCreate');
                    $this->record = CategoryResource::saveCategory(new Category, $values, "data.categories.{$key}.name");

                    if (! $this->record->exists) {
                        throw new RuntimeException('Category creation was cancelled.');
                    }

                    $this->callHook('afterCreate');
                    $created[] = [$this->record, $values];
                }

                return $created;
            });
        } catch (Throwable $exception) {
            $this->record = null;
            $this->isCreating = false;

            if ($exception instanceof ValidationException) {
                $this->onValidationError($exception);
                $this->dispatch('form-validation-error', livewireId: $this->getId());
                throw $exception;
            }

            report($exception);
            Notification::make()->danger()->title('No categories were created.')
                ->body('Your entries are still here. Please try saving again.')->send();

            return;
        }

        foreach ($created as [$category, $values]) {
            RecordCreated::dispatch($category, $values, $this);
            RecordSaved::dispatch($category, $values, $this);
        }

        $this->rememberData();
        $count = count($created);
        Notification::make()->success()->title($count === 1
            ? 'Category created successfully.'
            : "{$count} categories created successfully.")->send();
        $this->redirect($this->getRedirectUrl());
    }

    protected function getRedirectUrl(): string
    {
        return CategoryResource::getUrl();
    }
}
