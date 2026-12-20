<?php

namespace App\Filament\Resources\Inquiries;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Filament\Resources\Inquiries\Pages\ListInquiries;
use App\Filament\Resources\Inquiries\Pages\ViewInquiry;
use App\Filament\Resources\Inquiries\RelationManagers\NotesRelationManager;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Inquiry;
use App\Models\InquiryProduct;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class InquiryResource extends Resource
{
    public const DESCRIPTION = 'Review messages, quote requests and internal notes';

    protected static ?string $model = Inquiry::class;

    protected static ?string $recordTitleAttribute = 'inquiry_reference';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = 'Workspace';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status', InquiryStatus::New)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'New inquiries awaiting review';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['inquiryProducts.product'])
            ->withCount(['inquiryProducts', 'notes']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->searchable(['customer_name', 'email', 'company_name'])
                    ->sortable()
                    ->wrap()
                    ->weight(fn (Inquiry $record): FontWeight => $record->status === InquiryStatus::New
                        ? FontWeight::SemiBold
                        : FontWeight::Normal)
                    ->description(fn (Inquiry $record): string => filled($record->company_name)
                        ? "{$record->company_name} · {$record->email}"
                        : $record->email),
                TextColumn::make('company_name')
                    ->label('Company')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('inquiry_type')
                    ->label('Type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('inquiryProducts.product.name')
                    ->label('Products')
                    ->listWithLineBreaks()
                    ->limitList(2)
                    ->expandableLimitedList()
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->date('M j, Y')
                    ->tooltip(fn (Inquiry $record): ?string => $record->created_at?->format('M j, Y g:i A'))
                    ->sortable(),
                TextColumn::make('inquiry_reference')
                    ->label('Reference')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Last updated')
                    ->dateTime('M j, Y g:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('inquiry_type')
                    ->label('Inquiry type')
                    ->options(InquiryType::class),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(InquiryStatus::class),
            ])
            ->deferFilters(false)
            ->recordActions([ViewAction::make()])
            ->paginated([10, 25, 50])
            ->emptyStateHeading(fn (ListInquiries $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'No matching inquiries'
                : 'No inquiries yet')
            ->emptyStateDescription(fn (ListInquiries $livewire): string => $livewire->hasTableSearch() || $table->isFiltered()
                ? 'Clear the search or change the inquiry type or status filter to see more inquiries.'
                : 'Customer messages and quote requests will appear here once visitors submit them.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(['xl' => 2])->components([
            Section::make('Inquiry overview')
                ->columns(2)
                ->schema([
                    TextEntry::make('inquiry_reference')
                        ->label('Reference')
                        ->fontFamily(FontFamily::Mono)
                        ->copyable(),
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge(),
                    TextEntry::make('inquiry_type')
                        ->label('Inquiry type')
                        ->badge(),
                    TextEntry::make('created_at')
                        ->label('Submitted')
                        ->dateTime('M j, Y g:i A'),
                    TextEntry::make('updated_at')
                        ->label('Last updated')
                        ->dateTime('M j, Y g:i A'),
                    TextEntry::make('requested_products_summary')
                        ->label('Requested products')
                        ->state(function (Inquiry $record): string {
                            $count = $record->inquiryProducts->count();

                            if ($count === 0) {
                                return $record->inquiry_type === InquiryType::Quote
                                    ? 'No products attached'
                                    : 'None (General Inquiry)';
                            }

                            return $count === 1 ? '1 product' : "{$count} products";
                        }),
                ]),
            Section::make('Customer contact')
                ->columns(2)
                ->schema([
                    TextEntry::make('customer_name')
                        ->label('Customer name'),
                    TextEntry::make('company_name')
                        ->label('Company')
                        ->placeholder('Not provided'),
                    TextEntry::make('email')
                        ->label('Email address')
                        ->copyable()
                        ->url(fn (Inquiry $record): string => 'mailto:'.$record->email),
                    TextEntry::make('phone')
                        ->label('Phone number')
                        ->copyable()
                        ->placeholder('Not provided'),
                ]),
            Section::make('Message')
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('message')
                        ->label('Customer message')
                        ->hiddenLabel()
                        ->formatStateUsing(fn (?string $state): ?HtmlString => self::multiline($state)),
                ]),
            Section::make('Requested products')
                ->columnSpanFull()
                ->description('Products and quantities requested by the customer. No prices or binding quotes are generated automatically.')
                ->visible(fn (Inquiry $record): bool => $record->inquiry_type === InquiryType::Quote
                    || $record->inquiryProducts->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('inquiryProducts')
                        ->hiddenLabel()
                        ->placeholder('No products are associated with this quote request.')
                        ->table([
                            TableColumn::make('Product'),
                            TableColumn::make('SKU'),
                            TableColumn::make('Requested quantity'),
                            TableColumn::make('Unit'),
                            TableColumn::make('Additional notes'),
                        ])
                        ->schema([
                            TextEntry::make('product.name')
                                ->label('Product')
                                ->url(fn (InquiryProduct $record): ?string => $record->product
                                    ? ProductResource::getUrl('edit', ['record' => $record->product])
                                    : null),
                            TextEntry::make('product.sku')
                                ->label('SKU')
                                ->fontFamily(FontFamily::Mono)
                                ->placeholder('—'),
                            TextEntry::make('requested_quantity')
                                ->label('Requested quantity')
                                ->formatStateUsing(fn (?string $state): ?string => self::formatQuantity($state))
                                ->placeholder('Not specified'),
                            TextEntry::make('quantity_unit')
                                ->label('Unit')
                                ->placeholder('—'),
                            TextEntry::make('additional_notes')
                                ->label('Additional notes')
                                ->formatStateUsing(fn (?string $state): ?HtmlString => self::multiline($state))
                                ->placeholder('—'),
                        ]),
                ]),
        ]);
    }

    public static function formatQuantity(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (str_contains($value, '.')) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return $value;
    }

    public static function multiline(?string $value): ?HtmlString
    {
        if ($value === null || $value === '') {
            return null;
        }

        return new HtmlString(nl2br(e($value), false));
    }

    public static function getRelations(): array
    {
        return [
            NotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInquiries::route('/'),
            'view' => ViewInquiry::route('/{record}'),
        ];
    }
}
