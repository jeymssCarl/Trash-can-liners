@php
    use App\Filament\Pages\Profile;
    use App\Filament\Pages\Settings;
    use App\Filament\Resources\Administrators\AdministratorResource;
    use App\Filament\Resources\Categories\CategoryResource;
    use App\Filament\Resources\Inquiries\InquiryResource;
    use App\Filament\Resources\Products\ProductResource;

    $products = $stats['products'];
    $categories = $stats['categories'];
    $inquiries = $stats['inquiries'];
    $metrics = [
        ['Total products', $products['total'], "{$products['published']} published · {$products['draft']} draft", ProductResource::class, 'heroicon-o-cube', 'lavender'],
        ['Total categories', $categories['total'], "{$categories['active']} active · {$categories['inactive']} inactive", CategoryResource::class, 'heroicon-o-tag', 'mint'],
        ['Total inquiries', $inquiries['total'], "{$inquiries['quote']} quote requests · {$inquiries['general']} general", InquiryResource::class, 'heroicon-o-inbox', 'blue'],
        ['New inquiries', $inquiries['new'], "{$inquiries['under_review']} under review", InquiryResource::class, 'heroicon-o-envelope', 'peach'],
    ];
@endphp

<x-filament-panels::page>
    <div class="admin-overview">
        <section class="overview-metrics" aria-label="Catalog and inquiry totals">
            @foreach ($metrics as [$label, $value, $detail, $resource, $icon, $tone])
                <a href="{{ $resource::getUrl() }}" class="overview-metric tone-{{ $tone }}">
                    <span class="metric-top">
                        <span class="metric-icon"><x-filament::icon :icon="$icon" /></span>
                        <span>{{ $label }}</span>
                        <x-filament::icon icon="heroicon-m-arrow-up-right" class="metric-arrow" />
                    </span>
                    <strong>{{ $value }}</strong>
                    <span class="metric-detail">{{ $detail }}</span>
                </a>
            @endforeach
        </section>

        <div class="overview-pair distributions">
            <section class="admin-panel" aria-labelledby="status-title">
                <header class="panel-heading">
                    <h2 id="status-title">Inquiry status distribution</h2>
                    <x-filament::icon icon="heroicon-o-chart-bar" />
                </header>
                <dl class="status-distribution">
                    @foreach ($stats['status_distribution'] as $row)
                        <div class="status-row status-{{ $row['status']->value }}">
                            <dt>{{ $row['status']->getLabel() }}</dt>
                            <dd>
                                <span class="status-track" aria-hidden="true"><span style="width: {{ $row['percentage'] }}%"></span></span>
                                <strong>{{ $row['count'] }}</strong>
                                <span>{{ $row['percentage'] }}%</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            <section class="admin-panel" aria-labelledby="type-title">
                <header class="panel-heading">
                    <h2 id="type-title">Inquiry type distribution</h2>
                    <x-filament::icon icon="heroicon-o-chart-pie" />
                </header>
                <div class="type-distribution">
                    <div class="type-ring @if (!$inquiries['total']) is-empty @endif" style="--quote: {{ $stats['type_distribution'][0]['percentage'] }}%" aria-hidden="true">
                        <div><strong>{{ $inquiries['total'] }}</strong><span>Total</span></div>
                    </div>
                    <dl>
                        @foreach ($stats['type_distribution'] as $row)
                            <div class="type-{{ $row['type']->value }}">
                                <dt>{{ $row['type']->getLabel() }}</dt>
                                <dd><strong>{{ $row['count'] }}</strong> {{ $row['percentage'] }}%</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                @if (!$inquiries['total'])
                    <p class="fi-sr-only">No inquiries have been recorded yet.</p>
                @endif
            </section>
        </div>

        <div class="overview-pair">
            @include('filament.pages.activity', [
                'key' => 'inquiries', 'inquiries' => true,
                'latest' => $stats['recent_received_inquiries'], 'changed' => $stats['recent_updated_inquiries'],
            ])
            @include('filament.pages.activity', [
                'key' => 'products', 'inquiries' => false,
                'latest' => $stats['recent_added_products'], 'changed' => $stats['recent_updated_products'],
            ])
        </div>

        <section class="admin-panel overview-links" aria-labelledby="sections-title">
            <header class="panel-heading"><h2 id="sections-title">Website sections</h2></header>
            <ul>
                @foreach ([ProductResource::class, CategoryResource::class, InquiryResource::class, Settings::class, AdministratorResource::class, Profile::class] as $section)
                    <li>
                        <a href="{{ $section::getUrl() }}">
                            <x-filament::icon :icon="$section::getNavigationIcon()" />
                            <span><strong>{{ $section::getNavigationLabel() }}</strong>{{ $section::DESCRIPTION }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-filament-panels::page>
