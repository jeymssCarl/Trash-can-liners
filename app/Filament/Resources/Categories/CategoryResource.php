<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class CategoryResource extends Resource
{
    public const DESCRIPTION = 'Organize the catalog and manage category availability';

    protected static ?string $model = Category::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspace';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            ...self::detailFields(),
            ...self::availabilityFields(),
        ]);
    }

    public static function detailFields(): array
    {
        return [
            TextInput::make('name')
                ->label('Category name')
                ->required()->trim()->string()->maxLength(150)->unique(ignoreRecord: true)
                ->helperText(fn (?Category $record): string => $record
                    ? "Saved slug: {$record->slug}. Renaming keeps this address."
                    : 'The URL slug will be generated from this name.')
                ->columnSpanFull(),
            Textarea::make('description')
                ->rows(4)->trim()->rules(['nullable', 'string'])->maxLength(15000)
                ->columnSpanFull(),
        ];
    }

    public static function availabilityFields(): array
    {
        return [
            TextInput::make('sort_order')
                ->label('Display order')
                ->required()->integer()->minValue(0)->maxValue(4294967295)->default(0)
                ->helperText('Lower numbers appear first.'),
            Toggle::make('is_active')
                ->label('Active')->default(true)->rules(['required', 'boolean'])
                ->helperText('Turn off to exclude this category from new product listings.'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Category name')->searchable()->sortable()->wrap()
                    ->description(fn (Category $record): string => $record->slug),
                TextColumn::make('description')->limit(80)->wrap()->placeholder('No description'),
                TextColumn::make('is_active')
                    ->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Inactive')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('sort_order')->label('Display order')->alignEnd()->sortable(),
                TextColumn::make('products_count')->label('Products')->alignEnd()->counts('products'),
                TextColumn::make('created_at')->label('Created')->date('M j, Y'),
            ])
            ->defaultSort('sort_order')
            ->filters([
                TernaryFilter::make('is_active')->label('Status')->placeholder('All statuses')
                    ->trueLabel('Active')->falseLabel('Inactive'),
            ])
            ->deferFilters(false)
            ->recordActions([EditAction::make()])
            ->paginated([10, 25, 50])
            ->emptyStateHeading(fn (ListCategories $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'No matching categories'
                : 'No categories yet')
            ->emptyStateDescription(fn (ListCategories $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'Clear the search or change the status filter to see more categories.'
                : 'Select Create category to start organizing your catalog.');
    }

    public static function saveCategory(Category $category, array $data, string $namePath = 'data.name'): Category
    {
        try {
            $category->fill($data)->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            // Another administrator may have saved the name or slug after validation.
            throw ValidationException::withMessages([
                $namePath => 'This name or slug was just taken. Check the name and try again.',
            ]);
        }

        return $category;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
