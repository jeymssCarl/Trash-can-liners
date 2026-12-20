<?php

namespace App\Filament\Resources\Administrators;

use App\Filament\Resources\Administrators\Pages\ListAdministrators;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AdminAccountManager;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class AdministratorResource extends Resource
{
    public const DESCRIPTION = 'Manage administrator accounts and protect primary access';

    protected static ?string $model = User::class;

    protected static ?string $slug = 'administrators';

    protected static ?string $modelLabel = 'administrator';

    protected static ?string $pluralModelLabel = 'administrators';

    protected static ?string $navigationLabel = 'Administrators';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 5;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('is_admin', true)
            ->withCount('inquiryNotes');
    }

    public static function table(Table $table): Table
    {
        $originalAdminId = UserPolicy::originalAdminId();

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Administrator')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->description(function (User $record) use ($originalAdminId): ?string {
                        $tags = [];
                        if ($record->is(auth()->user())) {
                            $tags[] = 'Current session';
                        }
                        if ($record->id === $originalAdminId) {
                            $tags[] = 'Original administrator';
                        }

                        return $tags !== [] ? implode(' · ', $tags) : null;
                    }),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('inquiry_notes_count')
                    ->label('Inquiry notes')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->date('M j, Y')
                    ->sortable(),
            ])
            ->defaultSort('id')
            ->recordActions([
                DeleteAction::make()
                    ->visible(fn (User $record): bool => Gate::allows('delete', $record))
                    ->modalHeading(fn (User $record): string => "Remove administrator {$record->name}?")
                    ->modalDescription('Confirm your current password to permanently remove this administrator account. Accounts with authored inquiry notes, your own account, and the original administrator cannot be removed.')
                    ->schema([
                        TextInput::make('current_password')
                            ->label('Your current password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->rule('current_password:web')
                            ->autocomplete('current-password'),
                    ])
                    ->failureNotificationTitle('This administrator account is protected or has authored inquiry notes and cannot be removed.')
                    ->using(fn (User $record, array $data): bool => app(AdminAccountManager::class)
                        ->deleteAdmin($record, (string) ($data['current_password'] ?? ''))),
            ])
            ->paginated([10, 25, 50]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdministrators::route('/'),
        ];
    }
}
