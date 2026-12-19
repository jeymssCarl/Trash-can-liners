<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('website')
                ->label('View website')
                ->url(route('home'))
                ->color('gray')
                ->icon(Heroicon::OutlinedGlobeAlt),
        ];
    }
}
