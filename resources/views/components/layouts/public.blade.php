<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? config('app.name') }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body id="top" class="flex min-h-dvh flex-col bg-paper font-sans text-ink antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:bg-white focus:p-4">Skip to content</a>
        <header class="border-b border-rule">
            <div class="site-width flex min-h-20 items-center justify-between gap-4 py-3 sm:min-h-24">
                <a href="{{ route('home') }}" class="max-w-44 text-lg leading-tight font-semibold tracking-tight text-balance sm:max-w-none sm:text-xl">
                    {{ config('app.name') }}
                </a>
                <nav aria-label="Main" class="flex shrink-0 items-center gap-8 text-sm font-semibold">
                    <a href="{{ route('home') }}" aria-current="page" class="hidden min-h-11 items-center underline decoration-pine decoration-2 underline-offset-8 sm:flex">Home</a>
                    <a href="{{ url('/admin') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-pine px-3 text-pine hover:bg-pine hover:text-white sm:px-5">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4">
                            <rect x="4.5" y="10" width="15" height="11" rx="2.5" />
                            <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3" />
                        </svg>
                        Staff login
                    </a>
                </nav>
            </div>
        </header>

        <main id="main" tabindex="-1" class="site-width flex flex-1 items-center">
            {{ $slot }}
        </main>

        <footer class="border-t border-rule text-sm text-muted">
            <div class="site-width flex min-h-20 items-center justify-between gap-4 py-4">
                <small class="text-sm text-balance">&copy; {{ now()->year }} {{ config('app.name') }}</small>
                <a href="#top" class="inline-flex min-h-11 shrink-0 items-center gap-2 font-medium hover:text-pine hover:underline">
                    Back to top <span aria-hidden="true">↑</span>
                </a>
            </div>
        </footer>
    </body>
</html>
