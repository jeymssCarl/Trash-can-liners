<?php

namespace App\Filament\Resources\Products;

use App\Enums\ProductStatus;
use App\Enums\SizeUnit;
use App\Models\Category;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Validation\CatalogRules;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class ProductForm
{
    public static function statuses(): array
    {
        return collect(ProductStatus::cases())->pluck('name', 'value')->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['xl' => 5])
            ->components(self::entryComponents(isCreate: false));
    }

    /**
     * @return list<Component>
     */
    public static function entryComponents(bool $isCreate): array
    {
        $currency = SiteSetting::businessCurrency();

        $priceInput = TextInput::make('price')
            ->label($currency ? "Price ({$currency->value})" : 'Price (Currency unset)')
            ->numeric()
            ->minValue(0)
            ->maxValue('9999999999.99')
            ->step('0.01')
            ->placeholder('0.00')
            ->rules(CatalogRules::PRICE)
            ->helperText($currency
                ? "Optional. Entered in {$currency->value} ({$currency->symbol()}). Leave blank if unconfirmed; 0.00 saves zero."
                : 'Optional. No business currency configured yet — set one in Website Settings. Leave blank if unconfirmed; 0.00 saves zero.');

        if ($currency !== null) {
            $priceInput->prefix($currency->symbol());
        } else {
            $priceInput->suffix('Unset');
        }

        $nameInput = TextInput::make('name')
            ->label('Product name')
            ->required()
            ->string()
            ->trim()
            ->maxLength(200)
            ->helperText(fn (?Product $record): string => $record
                ? "Saved slug: {$record->slug}. Renaming keeps this address."
                : 'The URL slug is generated automatically.')
            ->columnSpanFull();

        if ($isCreate) {
            $nameInput->live(onBlur: true);
        }

        $coverUpload = self::upload('cover_upload')
            ->label('Cover Image')
            ->imagePreviewHeight('180')
            ->helperText('This image will be used as the main product photo in the catalog and product listings. If left empty, the first additional image is used as the listing thumbnail fallback. JPEG, PNG or WebP up to 2 MiB and 6,000 px per side.');

        if (! $isCreate) {
            $coverUpload->preventFilePathTampering(
                allowFilePathUsing: fn (string $file, ?Product $record): bool => $record
                    && $record->images->containsStrict('image_path', $file),
            );
        }

        $galleryComponents = [];

        if (! $isCreate) {
            $galleryComponents[] = Repeater::make('gallery')
                ->label('Saved Additional Images')
                ->defaultItems(0)
                ->addable(false)
                ->reorderableWithButtons()
                ->itemNumbers()
                ->columns(2)
                ->helperText('Reorder, describe, replace or remove supporting gallery photos without changing your Cover Image. Use the star button to promote a photo to Cover Image.')
                ->extraItemActions([
                    Action::make('promoteToCover')
                        ->label('Set as cover')
                        ->tooltip('Promote this photo to Cover Image')
                        ->icon(Heroicon::OutlinedStar)
                        ->color('primary')
                        ->action(function (array $arguments, Repeater $component, Get $get, Set $set): void {
                            $itemKey = $arguments['item'] ?? null;
                            $items = $component->getRawState();
                            if ($itemKey === null || ! isset($items[$itemKey])) {
                                return;
                            }

                            $chosen = $items[$itemKey];
                            $chosenFile = $chosen['file'] ?? null;
                            $chosenPath = is_array($chosenFile) ? collect($chosenFile)->first() : $chosenFile;
                            if (empty($chosenPath)) {
                                return;
                            }

                            $previousCover = $get('cover_upload');
                            $previousCoverPath = is_array($previousCover) ? collect($previousCover)->first() : $previousCover;
                            $previousCoverAlt = $get('cover_alt_text');
                            $previousCoverId = $get('cover_image_id');

                            unset($items[$itemKey]);

                            if (! empty($previousCoverPath) && filled($previousCoverId)) {
                                $items = ['promoted-prev-'.$previousCoverId => [
                                    'id' => $previousCoverId,
                                    'file' => [(string) Str::uuid() => $previousCoverPath],
                                    'alt_text' => $previousCoverAlt,
                                ]] + $items;
                            }

                            $set('cover_image_id', $chosen['id'] ?? null);
                            $set('cover_upload', [(string) Str::uuid() => $chosenPath]);
                            $set('cover_alt_text', $chosen['alt_text'] ?? null);
                            $component->rawState($items);
                        }),
                ])
                ->schema([
                    Hidden::make('id'),
                    self::upload('file')
                        ->label('Photo')
                        ->required()
                        ->preventFilePathTampering(
                            allowFilePathUsing: fn (string $file, ?Product $record): bool => $record
                                && $record->images->containsStrict('image_path', $file),
                        ),
                    TextInput::make('alt_text')
                        ->label('Image description (alt text)')
                        ->trim()
                        ->maxLength(255),
                ]);
        }

        $galleryComponents[] = self::upload('uploads')
            ->label($isCreate ? 'Additional Images' : 'Add Additional Images')
            ->multiple()
            ->appendFiles()
            ->reorderable()
            ->imagePreviewHeight('120')
            ->helperText('Upload additional product photos to display in the product gallery. Drag to reorder. Reordering gallery photos will not change your selected Cover Image. JPEG, PNG or WebP up to 2 MiB each.');

        return [
            Section::make('Product details')
                ->columnSpan(['xl' => 3])
                ->columns(2)
                ->schema([
                    $nameInput,
                    Select::make('category_id')
                        ->label('Category')
                        ->required()
                        ->options(fn (?Product $record): array => Category::active()
                            ->when($record, fn ($query) => $query->orWhereKey($record->category_id))
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Category $category): array => [
                                $category->id => $category->name.($category->is_active ? '' : ' (inactive)'),
                            ])
                            ->all())
                        ->helperText('Choose an active category. If none appear, create or activate one in Categories.'),
                    $priceInput,
                    Repeater::make('sizes')
                        ->label('Available Sizes')
                        ->columnSpanFull()
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel('Add another size')
                        ->addAction(fn (Action $action): Action => $action->icon(Heroicon::OutlinedPlus))
                        ->extraAttributes(['class' => 'product-sizes-repeater'])
                        ->helperText('Optional. Specify width × length dimensions and unit (e.g., 12 × 12 in). Leave empty if dimensions are not confirmed.')
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('width')
                                ->label('Width')
                                ->placeholder('12')
                                ->numeric()
                                ->required()
                                ->gt(0)
                                ->maxValue('999999.99')
                                ->step('0.01')
                                ->rules(CatalogRules::SIZE_DIMENSION)
                                ->extraFieldWrapperAttributes(['class' => 'size-width-field']),
                            TextInput::make('length')
                                ->label('Length')
                                ->placeholder('12')
                                ->numeric()
                                ->required()
                                ->gt(0)
                                ->maxValue('999999.99')
                                ->step('0.01')
                                ->rules(CatalogRules::SIZE_DIMENSION)
                                ->extraFieldWrapperAttributes(['class' => 'size-length-field']),
                            Select::make('unit')
                                ->label('Unit')
                                ->options(SizeUnit::class)
                                ->default(SizeUnit::Inches->value)
                                ->required()
                                ->selectablePlaceholder(false)
                                ->extraFieldWrapperAttributes(['class' => 'size-unit-field']),
                        ]),
                    Textarea::make('short_description')
                        ->trim()
                        ->maxLength(500)
                        ->rows(2)
                        ->columnSpanFull(),
                    Textarea::make('description')
                        ->label('Full description')
                        ->trim()
                        ->maxLength(15000)
                        ->rows(4)
                        ->columnSpanFull(),
                ]),
            Group::make([
                Section::make('Publication')->schema([
                    Select::make('status')
                        ->required()
                        ->options(self::statuses())
                        ->default(ProductStatus::Draft->value)
                        ->helperText('Only published products in active categories are eligible for the catalog.'),
                    TextInput::make('sort_order')
                        ->label('Display order')
                        ->required()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(4294967295)
                        ->default(0)
                        ->helperText('Lower numbers appear first.'),
                    Toggle::make('is_featured')
                        ->label('Featured product')
                        ->default(false),
                ]),
                Section::make('Specifications')->schema([
                    Repeater::make('specifications')
                        ->hiddenLabel()
                        ->defaultItems(0)
                        ->columns(2)
                        ->addActionLabel('Add specification')
                        ->reorderableWithButtons()
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('specification_name')
                                ->label('Specification')
                                ->required()
                                ->trim()
                                ->string()
                                ->maxLength(120)
                                ->distinct(),
                            Textarea::make('specification_value')
                                ->label('Value')
                                ->required()
                                ->trim()
                                ->rows(2)
                                ->maxLength(15000),
                        ]),
                ]),
            ])->columnSpan(['xl' => 2]),
            Section::make('Product images')
                ->columnSpanFull()
                ->description('Upload a dedicated Cover Image for listings and optional Additional Images for the product gallery.')
                ->columns(['lg' => 20])
                ->schema([
                    Group::make([
                        Hidden::make('cover_image_id'),
                        $coverUpload,
                        TextInput::make('cover_alt_text')
                            ->label('Cover image description (alt text)')
                            ->trim()
                            ->maxLength(255)
                            ->placeholder('Concise description of the cover photo'),
                    ])
                        ->columnSpan(['lg' => 7])
                        ->extraAttributes(['class' => 'product-image-panel product-cover-panel']),
                    Group::make($galleryComponents)
                        ->columnSpan(['lg' => 13])
                        ->extraAttributes(['class' => 'product-image-panel product-gallery-panel']),
                ]),
        ];
    }

    private static function upload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->disk('public')
            ->visibility('public')
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(CatalogRules::IMAGE_MAX_KB)
            ->maxParallelUploads(1)
            ->preventFilePathTampering()
            ->storeFiles(false);
    }
}
