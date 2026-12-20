@php
    $user = filament()->auth()->user();
@endphp

<div class="admin-account">
    <a class="admin-identity" href="{{ \App\Filament\Pages\Profile::getUrl() }}" aria-label="My Profile">
        <span class="admin-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
        <span><strong>{{ $user->name }}</strong><small>Administrator</small></span>
    </a>
    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button type="submit" title="Log out" aria-label="Log out">
            <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" />
            <span class="fi-sr-only">Log out</span>
        </button>
    </form>
</div>
