<?php

namespace App\Filament\Pages;

use App\Enums\CurrencyCode;
use App\Models\SiteSetting;
use App\Services\SiteSettingsManager;
use App\Validation\CatalogRules;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    public const DESCRIPTION = 'Maintain company contact details, logo and public website settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Website settings';

    protected static ?int $navigationSort = 4;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    #[Locked]
    public string $revision = '';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', SiteSetting::class);
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'website-settings'];
    }

    public function getSubheading(): ?string
    {
        return 'Public business details used across the website. Leave any unconfirmed field blank — never store passwords or API secrets here.';
    }

    public function mount(): void
    {
        $this->loadSettings();
    }

    protected function loadSettings(): void
    {
        $setting = SiteSetting::current();
        $this->revision = SiteSettingsManager::revision($setting);

        $this->form->fill([
            'company_name' => $setting->company_name,
            'currency_code' => $setting->currency_code?->value,
            'short_description' => $setting->short_description,
            'logo' => $setting->logo_path,
            'logo_alt_text' => $setting->logo_alt_text,
            'company_email' => $setting->company_email,
            'contact_number' => $setting->contact_number,
            'business_address' => $setting->business_address,
            'business_hours' => $setting->business_hours,
            'facebook_url' => $setting->facebook_url,
            'instagram_url' => $setting->instagram_url,
            'linkedin_url' => $setting->linkedin_url,
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(['xl' => 2])->components([
            Section::make('Company identity')
                ->description('Basic company details and optional logo for the public website.')
                ->columns(2)
                ->schema([
                    TextInput::make('company_name')
                        ->label('Company name')
                        ->trim()
                        ->string()
                        ->maxLength(200)
                        ->placeholder('Confirmed business name'),
                    Select::make('currency_code')
                        ->label('Product price currency')
                        ->options(CurrencyCode::class)
                        ->placeholder('Not configured yet')
                        ->helperText('Optional. Leave unset until the client confirms the business currency. Does not convert existing prices.'),
                    Textarea::make('short_description')
                        ->label('Short company description')
                        ->trim()
                        ->rows(3)
                        ->maxLength(500)
                        ->placeholder('Brief approved summary of the business and products.')
                        ->columnSpanFull(),
                    FileUpload::make('logo')
                        ->label('Website logo')
                        ->disk('public')
                        ->visibility('public')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(CatalogRules::IMAGE_MAX_KB)
                        ->storeFiles(false)
                        ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => SiteSetting::current()->logo_path === $file)
                        ->helperText('Optional. JPEG, PNG or WebP up to 2 MiB and 6,000 pixels per side. Clear preview and save to remove.'),
                    TextInput::make('logo_alt_text')
                        ->label('Logo description (alt text)')
                        ->trim()
                        ->string()
                        ->maxLength(255)
                        ->placeholder('Company logo')
                        ->helperText('Used by screen readers and shown if the logo fails to load.'),
                ]),
            Section::make('Contact information')
                ->description('Public contact information displayed on the website contact and footer areas.')
                ->columns(2)
                ->schema([
                    TextInput::make('company_email')
                        ->label('Company email')
                        ->email()
                        ->trim()
                        ->maxLength(254)
                        ->placeholder('sales@example.com'),
                    TextInput::make('contact_number')
                        ->label('Contact number')
                        ->trim()
                        ->string()
                        ->maxLength(40)
                        ->placeholder('Business phone number'),
                    TextInput::make('business_hours')
                        ->label('Business hours')
                        ->trim()
                        ->string()
                        ->maxLength(255)
                        ->placeholder('For example: Monday–Friday, 8:00 AM–5:00 PM')
                        ->columnSpanFull(),
                    Textarea::make('business_address')
                        ->label('Business address')
                        ->trim()
                        ->rows(3)
                        ->maxLength(2000)
                        ->placeholder('Street address, city, state and postal code')
                        ->columnSpanFull(),
                ]),
            Section::make('Social media links')
                ->description('Optional public profile URLs. Use full https:// links.')
                ->columnSpanFull()
                ->columns(['md' => 3])
                ->schema([
                    TextInput::make('facebook_url')
                        ->label('Facebook URL')
                        ->url()
                        ->rules(['nullable', 'url:http,https'])
                        ->trim()
                        ->maxLength(500)
                        ->placeholder('https://facebook.com/your-page'),
                    TextInput::make('instagram_url')
                        ->label('Instagram URL')
                        ->url()
                        ->rules(['nullable', 'url:http,https'])
                        ->trim()
                        ->maxLength(500)
                        ->placeholder('https://instagram.com/your-handle'),
                    TextInput::make('linkedin_url')
                        ->label('LinkedIn URL')
                        ->url()
                        ->rules(['nullable', 'url:http,https'])
                        ->trim()
                        ->maxLength(500)
                        ->placeholder('https://linkedin.com/company/your-company'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('settings-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Save settings')
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        app(SiteSettingsManager::class)->save($state, $this->revision);
        $this->loadSettings();

        Notification::make()
            ->success()
            ->title('Website settings saved')
            ->send();
    }
}
