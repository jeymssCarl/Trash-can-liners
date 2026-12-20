<?php

namespace App\Filament\Resources\Inquiries\Pages;

use App\Enums\InquiryStatus;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\Inquiry;
use App\Services\InquiryManager;
use App\Validation\InquiryRules;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class ViewInquiry extends ViewRecord
{
    protected static string $resource = InquiryResource::class;

    #[Locked]
    public ?string $deleteRevision = null;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['inquiryProducts.product', 'notes.user']);
    }

    public function getTitle(): string
    {
        return $this->getRecord()->inquiry_type->getLabel();
    }

    public function getSubheading(): ?string
    {
        return "Reference: {$this->getRecord()->inquiry_reference}";
    }

    protected function refreshInquiry(): void
    {
        $this->record->refresh()->load(['inquiryProducts.product', 'notes.user']);
        $this->cacheSchema('infolist', null);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('markResponded')
                ->label('Mark as Responded')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (): bool => $this->getRecord()->status !== InquiryStatus::Responded
                    && Gate::allows('update', $this->getRecord()))
                ->modalHeading('Mark inquiry as responded')
                ->modalDescription('This updates the status to Responded for internal tracking. Automated customer emails are not configured; reply to the customer directly by email or phone, and optionally record a private internal note below.')
                ->modalSubmitActionLabel('Mark as Responded')
                ->schema([
                    Textarea::make('note')
                        ->label('Optional internal response note')
                        ->placeholder('For example: Sent product specifications and pricing estimate by email.')
                        ->rows(3)
                        ->trim()
                        ->maxLength(10000),
                ])
                ->action(function (array $data): void {
                    $note = $data['note'] ?? null;
                    app(InquiryManager::class)->markResponded($this->getRecord(), $note);
                    $this->refreshInquiry();

                    if (filled(is_string($note) ? trim($note) : null)) {
                        $this->dispatch('inquiry-notes-updated');
                    }

                    Notification::make()
                        ->success()
                        ->title('Inquiry marked as responded')
                        ->send();
                }),
            Action::make('updateStatus')
                ->label('Update status')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => Gate::allows('update', $this->getRecord()))
                ->modalHeading('Update inquiry status')
                ->modalSubmitActionLabel('Save status')
                ->fillForm(fn (Inquiry $record): array => ['status' => $record->status->value])
                ->schema([
                    Select::make('status')
                        ->label('Status')
                        ->options(InquiryStatus::class)
                        ->required()
                        ->rules(InquiryRules::status()['status']),
                ])
                ->action(function (array $data): void {
                    app(InquiryManager::class)->updateStatus($this->getRecord(), $data['status']);
                    $this->refreshInquiry();

                    Notification::make()
                        ->success()
                        ->title("Status updated to {$this->getRecord()->status->getLabel()}")
                        ->send();
                }),
            DeleteAction::make()
                ->visible(fn (): bool => Gate::allows('delete', $this->getRecord()))
                ->mountUsing(function (Inquiry $record): void {
                    $this->deleteRevision = InquiryManager::revision($record->refresh());
                })
                ->modalHeading(fn (Inquiry $record): string => "Delete inquiry {$record->inquiry_reference}?")
                ->modalDescription(function (Inquiry $record): string {
                    $products = $record->inquiryProducts()->count();
                    $notes = $record->notes()->count();
                    $parts = [];

                    if ($products > 0) {
                        $parts[] = $products === 1 ? '1 requested product line' : "{$products} requested product lines";
                    }

                    if ($notes > 0) {
                        $parts[] = $notes === 1 ? '1 internal note' : "{$notes} internal notes";
                    }

                    $children = $parts !== []
                        ? ' This will also permanently delete '.implode(' and ', $parts).'.'
                        : '';

                    return "Permanently delete the inquiry from {$record->customer_name}?{$children} Catalog products and administrator accounts will not be affected. To keep a record instead, cancel and update the status to Closed. This cannot be undone.";
                })
                ->failureNotificationTitle('This inquiry changed after the confirmation dialog opened. Reload and review it before deleting.')
                ->using(fn (Inquiry $record): bool => app(InquiryManager::class)->delete($record, $this->deleteRevision))
                ->successRedirectUrl(InquiryResource::getUrl()),
        ];
    }
}
