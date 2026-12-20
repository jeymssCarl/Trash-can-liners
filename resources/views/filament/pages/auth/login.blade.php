<x-filament-panels::page.simple class="admin-login-page" :heading="''" :subheading="''">
    <div class="admin-login-shell">
        <div class="admin-login-auth">
            <header class="admin-login-brand-bar">
                <a
                    href="{{ route('home') }}"
                    class="admin-login-brand-link"
                    aria-label="{{ filament()->getBrandName() }} home"
                >
                    @include('filament.brand')
                </a>
            </header>

            <div class="admin-login-mobile-banner" aria-hidden="true">
                <picture>
                    <source srcset="{{ asset('images/admin/login-liner-showcase-sm.webp') }}" type="image/webp" />
                    <img
                        src="{{ asset('images/admin/login-liner-showcase.jpg') }}"
                        alt=""
                        width="640"
                        height="853"
                        loading="eager"
                        decoding="async"
                        class="admin-login-mobile-banner__img"
                    />
                </picture>
                <div class="admin-login-mobile-banner__veil">
                    <p class="admin-login-mobile-banner__tagline">The right liner for every bin.</p>
                </div>
            </div>

            <div class="admin-login-form-area">
                <div class="admin-login-form-box">
                    <div class="admin-login-heading-group">
                        <h1 class="admin-login-heading">{{ $this->getHeading() }}</h1>
                        @if (filled($subheading = $this->getSubheading()))
                            <p class="admin-login-subheading">{{ $subheading }}</p>
                        @endif
                    </div>

                    <div class="admin-login-form-content">
                        {{ $this->content }}
                    </div>
                </div>
            </div>

            <footer class="admin-login-copyright">
                <span>&copy; {{ now()->year }} {{ filament()->getBrandName() }}</span>
            </footer>
        </div>

        <aside class="admin-login-showcase" aria-label="{{ filament()->getBrandName() }} product showcase">
            <div class="admin-login-showcase__frame">
                <picture class="admin-login-showcase__media">
                    <source
                        media="(max-width: 1024px)"
                        srcset="{{ asset('images/admin/login-liner-showcase-sm.webp') }}"
                        type="image/webp"
                    />
                    <source
                        srcset="{{ asset('images/admin/login-liner-showcase.webp') }}"
                        type="image/webp"
                    />
                    <img
                        src="{{ asset('images/admin/login-liner-showcase.jpg') }}"
                        alt=""
                        width="864"
                        height="1152"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                        class="admin-login-showcase__img"
                    />
                </picture>

                <div class="admin-login-showcase__atmosphere" aria-hidden="true"></div>

                <div class="admin-login-showcase__copy">
                    <div class="admin-login-showcase__eyebrow">
                        <span class="admin-login-showcase__mark" aria-hidden="true">
                            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m4 10 12-6 12 6-12 6z" fill="currentColor" fill-opacity=".22"/>
                                <path d="m4 16 12 6 12-6M4 22l12 6 12-6"/>
                            </svg>
                        </span>
                        <span>{{ filament()->getBrandName() }}</span>
                    </div>
                    <h2 class="admin-login-showcase__headline">The right liner for every bin.</h2>
                </div>
            </div>
        </aside>
    </div>
</x-filament-panels::page.simple>
