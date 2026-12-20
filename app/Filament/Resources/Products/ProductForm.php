<?php

namespace App\Filament\Resources\Products;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Validation\CatalogRules;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function statuses(): array
    {
        return collect(ProductStatus::cases())->pluck('name', 'value')->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Product details')->columnSpanFull()->columns(2)->schema([
                TextInput::make('name')->label('Product name')->required()->string()->trim()->maxLength(200)
                    ->helperText(fn (?Product $record): string => $record
                        ? "Saved slug: {$record->slug}. Renaming keeps this address."
                        : 'The URL slug is generated automatically.'),
                TextInput::make('sku')->label('SKU')->string()->trim()->maxLength(80)->unique(ignoreRecord: true),
                Select::make('category_id')->label('Category')->required()
                    ->options(fn (?Product $record): array => Category::active()
                        ->when($record, fn ($query) => $query->orWhereKey($record->category_id))
                        ->orderBy('name')->get()->mapWithKeys(fn (Category $category): array => [
                            $category->id => $category->name.($category->is_active ? '' : ' (inactive)'),
                        ])->all())
                    ->helperText('Choose an active category. If none appear, create or activate one in Categories.'),
                TextInput::make('price')->numeric()->minValue(0)->maxValue('9999999999.99')->step('0.01')
                    ->rules(CatalogRules::PRICE)->helperText('Optional. Leave blank if no price is confirmed.'),
                Textarea::make('short_description')->trim()->maxLength(500)->rows(2)->columnSpanFull(),
                Textarea::make('description')->label('Full description')->trim()->maxLength(15000)->rows(4)->columnSpanFull(),
                Select::make('status')->required()->options(self::statuses())->default(ProductStatus::Draft->value)
                    ->helperText('Only published products in active categories are eligible for the catalog.'),
                TextInput::make('sort_order')->label('Display order')->required()->integer()
                    ->minValue(0)->maxValue(4294967295)->default(0)->helperText('Lower numbers appear first.'),
                Toggle::make('is_featured')->label('Featured product')->default(false),
            ]),
            Repeater::make('specifications')->defaultItems(0)->columnSpanFull()->columns(2)
                ->addActionLabel('Add specification')->reorderableWithButtons()
                ->schema([
                    Hidden::make('id'),
                    TextInput::make('specification_name')->label('Specification')->required()->trim()->string()
                        ->maxLength(120)->distinct(),
                    Textarea::make('specification_value')->label('Value')->required()->trim()->rows(2)->maxLength(15000),
                ]),
            Section::make('Product images')->columnSpanFull()
                ->description('The first image is primary. Move a photo to the top to make it primary. Removing it promotes the next photo.')
                ->schema([
                    Repeater::make('gallery')->label('Saved photos')->hiddenOn('create')
                        ->defaultItems(0)->addable(false)->reorderableWithButtons()->itemNumbers()->columns(2)
                        ->helperText('To replace a photo, clear its preview and choose another file. To remove it, delete its row and save.')
                        ->schema([
                            Hidden::make('id'),
                            self::upload('file')->label('Photo')->required()
                                ->preventFilePathTampering(allowFilePathUsing: fn (string $file, ?Product $record): bool => $record && $record->images->containsStrict('image_path', $file)),
                            TextInput::make('alt_text')->label('Image description (alt text)')->trim()->maxLength(255),
                        ]),
                    self::upload('uploads')->label('Add photos')->multiple()->appendFiles()->reorderable()
                        ->helperText('Choose one or more JPEG, PNG or WebP files. Up to 2 MiB each and 6,000 pixels per side. Save to edit descriptions and order.'),
                ]),
        ]);
    }

    private static function upload(string $name): FileUpload
    {
        return FileUpload::make($name)->disk('public')->visibility('public')->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(CatalogRules::IMAGE_MAX_KB)->maxParallelUploads(1)
            ->preventFilePathTampering()->storeFiles(false);
    }
}
