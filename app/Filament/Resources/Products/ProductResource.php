<?php

namespace App\Filament\Resources\Products;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    public const DESCRIPTION = 'Manage product details, photos and publication';

    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('primaryImage.image_path')->label('Photo')
                    ->disk('public')->visibility('public')->imageSize(48)->placeholder('No photo')
                    ->extraImgAttributes(fn (Product $record): array => [
                        'alt' => $record->primaryImage?->alt_text ?? '', 'style' => 'object-fit: contain',
                    ]),
                TextColumn::make('name')->label('Product name')->searchable()->sortable()->wrap(),
                TextColumn::make('sku')->label('SKU')->searchable()->placeholder('—'),
                TextColumn::make('category.name')->sortable()->wrap(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ProductStatus $state): string => $state->name)
                    ->color(fn (ProductStatus $state): string => $state === ProductStatus::Published ? 'success' : 'gray'),
                TextColumn::make('sort_order')->label('Display order')->sortable(),
                TextColumn::make('created_at')->label('Created')->date('M j, Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')->relationship('category', 'name'),
                SelectFilter::make('status')->options(ProductForm::statuses()),
            ])
            ->deferFilters(false)
            ->recordActions([EditAction::make()])
            ->paginated([10, 25, 50])
            ->emptyStateHeading(fn (ListProducts $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'No matching products' : 'No products yet')
            ->emptyStateDescription(fn (ListProducts $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'Clear the search or change your filters.'
                : 'Start with an active category, then select Create product.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
