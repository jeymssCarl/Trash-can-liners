<?php

namespace App\Filament\Resources\Administrators\Pages;

use App\Filament\Resources\Administrators\AdministratorResource;
use App\Models\User;
use App\Services\AdminAccountManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ListAdministrators extends ListRecords
{
    protected static string $resource = AdministratorResource::class;

    public function getSubheading(): ?string
    {
        return 'Public registration is disabled. Only signed-in administrators can add accounts here. Your own account and the original administrator cannot be removed.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addAdministrator')
                ->label('Add administrator')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => Gate::allows('create', User::class))
                ->modalHeading('Add administrator account')
                ->modalDescription('Use a unique password of 16 to 72 bytes containing uppercase letters, lowercase letters and numbers. Confirm your own password to authorize creating this account.')
                ->modalSubmitActionLabel('Create administrator')
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->trim()
                        ->string()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('Email address')
                        ->required()
                        ->email()
                        ->trim()
                        ->maxLength(254),
                    TextInput::make('password')
                        ->label('Password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->autocomplete('new-password'),
                    TextInput::make('password_confirmation')
                        ->label('Confirm password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->autocomplete('new-password'),
                    TextInput::make('current_password')
                        ->label('Your current password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->autocomplete('current-password'),
                ])
                ->action(function (array $data): void {
                    app(AdminAccountManager::class)->createAdmin($data, 'mountedActions.0.data');

                    Notification::make()
                        ->success()
                        ->title('Administrator account created')
                        ->send();
                }),
        ];
    }
}
