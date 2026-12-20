<?php

namespace App\Filament\Resources\Products;

use App\Enums\CurrencyCode;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Services\ProductEditor;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ProductResource extends Resource
{
    public const DESCRIPTION = 'Manage product details, photos and publication';

    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspace';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['primaryImage', 'images', 'category', 'sizes'])
            ->withExists('inquiryProducts');
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        $currency = SiteSetting::businessCurrency();

        return $table
            ->selectable()
            ->selectCurrentPageOnly()
            ->deselectAllRecordsWhenFiltered()
            ->checkIfRecordIsSelectableUsing(fn (Product $record): bool => Gate::allows('delete', $record))
            ->columns([
                ImageColumn::make('display_image_path')
                    ->label('Photo')
                    ->getStateUsing(fn (Product $record): ?string => $record->displayImage()?->image_path)
                    ->disk('public')
                    ->visibility('public')
                    ->imageSize(48)
                    ->placeholder('No photo')
                    ->extraImgAttributes(fn (Product $record): array => [
                        'alt' => $record->displayImage()?->alt_text ?? '',
                        'style' => 'object-fit: contain',
                    ]),
                TextColumn::make('name')->label('Product name')->searchable(['name', 'sku'])->sortable()->wrap(),
                ViewColumn::make('sizes')->label('Sizes')
                    ->view('filament.tables.columns.product-sizes')
                    ->disabledClick(),
                TextColumn::make('category.name')->sortable()->wrap(),
                TextColumn::make('price')
                    ->label($currency ? "Price ({$currency->value})" : 'Price')
                    ->formatStateUsing(fn (?string $state): ?string => CurrencyCode::formatDecimal($state, $currency))
                    ->alignEnd()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ProductStatus $state): string => $state->name)
                    ->color(fn (ProductStatus $state): string => $state === ProductStatus::Published ? 'success' : 'gray'),
                TextColumn::make('sort_order')->label('Display order')->alignEnd()->sortable(),
                TextColumn::make('created_at')->label('Created')->date('M j, Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')->relationship('category', 'name'),
                SelectFilter::make('status')->options(ProductForm::statuses()),
            ])
            ->deferFilters(false)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (Product $record): bool => Gate::allows('delete', $record))
                    ->mountUsing(function (Product $record, ListProducts $livewire): void {
                        $livewire->singleDeleteRevision = ProductEditor::revision($record->refresh());
                    })
                    ->modalHeading('Delete product?')
                    ->modalDescription(fn (Product $record): string => "Are you sure you want to delete \"{$record->name}\"?")
                    ->modalContent(fn (): View => view('filament.tables.single-delete-confirm'))
                    ->modalSubmitActionLabel('Delete product')
                    ->successNotificationTitle('Product deleted successfully.')
                    ->failureNotificationTitle('This product changed or became linked to an inquiry. Reload and review it before deleting.')
                    ->using(fn (Product $record, ListProducts $livewire): bool => app(ProductEditor::class)
                        ->delete($record, $livewire->singleDeleteRevision))
                    ->after(function (ListProducts $livewire): void {
                        $livewire->deselectAllTableRecords();
                        $livewire->reconcilePaginationAfterDelete();
                    }),
            ])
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
