<?php

namespace App\Filament\Resources\Inquiries\RelationManagers;

use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\InquiryNote;
use App\Services\InquiryManager;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $title = 'Internal notes';

    protected static ?bool $isLazyLoaded = false;

    public function isReadOnly(): bool
    {
        return false;
    }

    #[On('inquiry-notes-updated')]
    public function refreshNotes(): void {}

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('note')
                ->label('Note')
                ->required()
                ->trim()
                ->string()
                ->maxLength(10000)
                ->rows(4)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Private administrator notes. Never shown to customers or public visitors.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('user')
                ->reorder('created_at', 'asc')
                ->orderBy('id', 'asc'))
            ->defaultKeySort(false)
            ->columns([
                TextColumn::make('user.name')
                    ->label('Author')
                    ->wrap()
                    ->placeholder('Administrator'),
                TextColumn::make('note')
                    ->label('Note')
                    ->wrap()
                    ->formatStateUsing(fn (?string $state): ?HtmlString => InquiryResource::multiline($state)),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->dateTime('M j, Y g:i A')
                    ->description(fn (InquiryNote $record): ?string => $record->updated_at?->gt($record->created_at)
                        ? 'Edited '.$record->updated_at->format('M j, Y g:i A')
                        : null),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add internal note')
                    ->modalHeading('Add internal note')
                    ->modalDescription('Private note visible only to administrators.')
                    ->createAnother(false)
                    ->using(fn (array $data): InquiryNote => app(InquiryManager::class)
                        ->addNote($this->getOwnerRecord(), $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalHeading('Edit internal note')
                    ->fillForm(fn (InquiryNote $record): array => ['note' => $record->note])
                    ->using(fn (InquiryNote $record, array $data): InquiryNote => app(InquiryManager::class)
                        ->updateNote($record, $data)),
                DeleteAction::make()
                    ->modalHeading('Delete internal note')
                    ->modalDescription('Permanently delete this internal note? This cannot be undone.')
                    ->using(fn (InquiryNote $record): bool => app(InquiryManager::class)
                        ->deleteNote($record)),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No internal notes yet')
            ->emptyStateDescription('Add private notes to record review details, customer conversations, or follow-up steps.');
    }
}
