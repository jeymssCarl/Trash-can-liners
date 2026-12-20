<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\AdminAccountManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * @property-read Schema $accountSummary
 * @property-read Schema $profileForm
 * @property-read Schema $passwordForm
 */
class Profile extends Page
{
    public const DESCRIPTION = 'Update your administrator name, email address and password';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?string $navigationLabel = 'My Profile';

    protected static ?string $title = 'Administrator profile';

    protected static ?int $navigationSort = 6;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $profileData = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $passwordData = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && Gate::allows('update', $user);
    }

    public function getSubheading(): ?string
    {
        return 'Manage your sign-in details. Changing your email address or password requires confirming your current password.';
    }

    public function mount(): void
    {
        $this->fillProfileForm();
        $this->passwordForm->fill([]);
    }

    protected function fillProfileForm(): void
    {
        /** @var User $user */
        $user = auth()->user();

        $this->profileForm->fill([
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => '',
        ]);
    }

    public function accountSummary(Schema $schema): Schema
    {
        /** @var User $user */
        $user = auth()->user();

        return $schema
            ->record($user)
            ->components([
                Section::make('Account overview')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Administrator name'),
                        TextEntry::make('email')->label('Email address'),
                        TextEntry::make('role_label')
                            ->label('Role')
                            ->state('Administrator')
                            ->badge()
                            ->color('primary'),
                        TextEntry::make('created_at')
                            ->label('Account created')
                            ->dateTime('M j, Y g:i A'),
                        TextEntry::make('updated_at')
                            ->label('Last updated')
                            ->dateTime('M j, Y g:i A'),
                    ]),
            ]);
    }

    public function profileForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('profileData')
            ->components([
                Section::make('Profile details')
                    ->description('Update your display name or sign-in email address.')
                    ->columns(2)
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
                        TextInput::make('current_password')
                            ->label('Current password')
                            ->password()
                            ->revealable()
                            ->autocomplete('current-password')
                            ->helperText('Required only when changing your email address.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function passwordForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('passwordData')
            ->components([
                Section::make('Change password')
                    ->description('Use a unique password from your password manager. Passwords must be 16 to 72 bytes and include uppercase letters, lowercase letters and numbers.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('current_password')
                            ->label('Current password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('current-password')
                            ->columnSpanFull(),
                        TextInput::make('password')
                            ->label('New password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('new-password'),
                        TextInput::make('password_confirmation')
                            ->label('Confirm new password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('new-password'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->columns(['xl' => 2])->components([
            EmbeddedSchema::make('accountSummary')->columnSpanFull(),
            Form::make([EmbeddedSchema::make('profileForm')])
                ->id('profile-form')
                ->livewireSubmitHandler('saveProfile')
                ->footer([
                    Actions::make([
                        Action::make('saveProfile')
                            ->label('Save profile')
                            ->submit('saveProfile'),
                    ]),
                ]),
            Form::make([EmbeddedSchema::make('passwordForm')])
                ->id('password-form')
                ->livewireSubmitHandler('savePassword')
                ->footer([
                    Actions::make([
                        Action::make('savePassword')
                            ->label('Update password')
                            ->submit('savePassword'),
                    ]),
                ]),
        ]);
    }

    public function saveProfile(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $state = $this->profileForm->getState();

        app(AdminAccountManager::class)->updateProfile($user, $state, 'profileData');
        $user->refresh();
        $this->cacheSchema('accountSummary', null);
        $this->fillProfileForm();

        Notification::make()
            ->success()
            ->title('Profile updated')
            ->send();
    }

    public function savePassword(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $state = $this->passwordForm->getState();

        app(AdminAccountManager::class)->changePassword($user, $state, 'passwordData');
        $user->refresh();
        $this->cacheSchema('accountSummary', null);
        $this->passwordForm->fill([
            'current_password' => '',
            'password' => '',
            'password_confirmation' => '',
        ]);

        Notification::make()
            ->success()
            ->title('Password updated')
            ->send();
    }
}
