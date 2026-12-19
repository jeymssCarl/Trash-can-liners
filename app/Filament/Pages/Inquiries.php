<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Inquiries extends Page
{
    public const DESCRIPTION = 'Messages and quote requests from visitors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.section';
}
