<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\DashboardStats;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected static string|\UnitEnum|null $navigationGroup = 'Workspace';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('website')
                ->label('View website')
                ->url(route('home'))
                ->color('gray')
                ->icon(Heroicon::OutlinedGlobeAlt),
            Action::make('createProduct')
                ->label('Create product')
                ->visible(fn (): bool => ProductResource::canCreate())
                ->url(fn (): string => ProductResource::getUrl('create'))
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'stats' => app(DashboardStats::class)->summary(),
        ];
    }
}
