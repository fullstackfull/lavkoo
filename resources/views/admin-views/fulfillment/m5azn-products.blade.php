@extends('layouts.admin.app')

@section('title', translate('m5azn_products'))

@section('content')
    @php
        $asked = (string) request('q', '');
        $least = (float) $config->get('min_margin_percent');
        $supplied = collect($counts)->sum();
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('m5azn_products')" :subtitle="translate('m5azn_products_subtitle')" :back="$page->url('admin.fulfillment-providers.show', ['m5azn'])">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="settings" :href="$page->url('admin.fulfillment-providers.show', ['m5azn'])">{{ translate('settings') }}</x-k.button>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', ['m5azn', 'products']) }}">@csrf
                    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('sync_products_now') }}</button></form>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.m5azn.import-all') }}">@csrf
                    <button class="k-btn k-btn--primary" type="submit" @disabled(!$catalogMapVerified || !$config->bool('import_enabled'))><x-k.icon name="download" :size="17" />{{ translate('import_all_pending') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.fulfillment.partials._account-choice', ['route' => 'admin.fulfillment-providers.m5azn.products'])
        @unless ($catalogMapVerified)
            <p class="k-can"><x-k.icon name="search" :size="20" /><span>{{ translate('m5azn_catalog_map_unverified') }}
                <a href="{{ $page->url('admin.fulfillment-providers.show', ['m5azn']) }}#field-maps">{{ translate('verify_field_map') }}</a></span></p>
        @endunless

        <div class="k-parcels__ask">
            <form method="GET" class="k-parcels__find">
                @foreach (request()->except(['q', 'page']) as $name => $value)@if (is_string($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
                <input class="form-control" type="search" name="q" value="{{ $asked }}" placeholder="{{ translate('its_name_or_its_number_with_them') }}" aria-label="{{ translate('its_name_or_its_number_with_them') }}">
                <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
            </form>
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach (['' => 'all', 'new' => 'new', 'imported' => 'imported', 'needs_review' => 'needs_review', 'error' => 'error'] as $value => $label)
                    <a href="{{ $page->url('admin.fulfillment-providers.m5azn.products', array_filter(['status' => $value, 'q' => $asked])) }}" @if ($status === (string) $value) aria-current="page" @endif>{{ translate('catalog_status_' . $label) }} <span class="k-num">{{ $value === '' ? $supplied : ($counts[$value] ?? 0) }}</span></a>
                @endforeach
            </nav>
        </div>

        @if ($rows->isEmpty())
            @if ($supplied > 0)
                <x-k.empty scene="search_none" :title="translate($asked === '' ? 'nothing_waits_here' : 'nothing_by_this_name')" :text="translate($asked === '' ? 'every_product_of_this_list_has_been_seen_to' : 'try_another_name_or_its_number')" />
            @else
                <x-k.empty scene="parcel_pack" :title="translate('no_m5azn_products_yet')" :text="translate('no_m5azn_products_yet_help')" />
            @endif
        @else
            <ul class="k-crates">
                @foreach ($rows as $row)
                    @php($item = $row['item'])
                    <li class="is-{{ $item->status }}">
                        <div class="k-crates__what">
                            <x-k.badge :tone="match ($item->status) { 'imported' => 'success', 'needs_review', 'error' => 'warning', default => 'neutral' }">{{ translate('catalog_status_' . $item->status) }}</x-k.badge>
                            <h2><bdi>{{ $row['product']->name ?? $item->name }}</bdi></h2>
                            <p><span>{{ translate('m5azn_id') }}: <bdi class="k-num">{{ $item->external_id }}</bdi></span>@if ($item->sku)<span>{{ translate('SKU') }}: <bdi class="k-num">{{ $item->sku }}</bdi></span>@endif @if ($item->barcode)<span>{{ translate('barcode') }}: <bdi class="k-num">{{ $item->barcode }}</bdi></span>@endif</p>
                            @if ($item->note)<p class="k-crates__note">{{ $item->note }}</p>@endif
                        </div>
                        <div class="k-crates__stock"><b class="k-num">{{ $row['mapping'] ? ($row['mapping']->provider_stock ?? '—') : ($item->stock ?? '—') }}</b><span>{{ translate('stock') }}</span>@if ($row['mapping'])<small>{{ translate('stock_source_' . $row['mapping']->stock_source->value) }}</small>@endif</div>
                        <div class="k-crates__price">
                            @if ($row['product'] === null)
                                <p>{{ translate('its_price_is_known_once_it_is_ours') }}</p>
                            @else
                            @if ($row['marginPercent'] !== null)<i style="--k-cost: {{ max(0, min(100, 100 - $row['marginPercent'])) }}%" aria-hidden="true"></i>@endif
                            <dl>
                                <div><dt>{{ translate('supplier_cost') }}</dt><dd class="k-num">{{ $row['cost'] !== null ? besideItsCode(written: amountInFigures(amount: $row['cost'], decimals: $decimals), currencyCode: $currency) : '—' }}</dd></div>
                                <div><dt>{{ translate('margin') }}</dt><dd class="k-num">@if ($row['marginPercent'] !== null)
                                    <x-k.badge :tone="$row['margin'] <= 0 || ($config->get('min_margin_percent') && $row['marginPercent'] < (float) $config->get('min_margin_percent')) ? 'danger' : 'success'">{{ amountInFigures(amount: $row['margin'], decimals: $decimals) }} ({{ percentInFigures(figure: $row['marginPercent']) }})</x-k.badge>
                                @else — @endif</dd></div>
                                <div><dt>{{ translate('selling_price') }}</dt><dd class="k-num">{{ $row['sellingPrice'] !== null ? besideItsCode(written: amountInFigures(amount: $row['sellingPrice'], decimals: $decimals), currencyCode: $currency) : '—' }}</dd></div>
                            </dl>
                            @endif
                        </div>
                        <div class="k-crates__do">
                            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.m5azn.import', [$item->id]) }}">@csrf
                                @if ($item->status === 'needs_review')
                                    <label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="force" value="1">{{ translate('import_as_new_anyway') }}</label>
                                @endif
                                <button class="k-btn k-btn--{{ $item->status === 'imported' ? 'quiet' : 'secondary' }}" type="submit" @disabled(!$catalogMapVerified)>{{ translate($item->status === 'imported' ? 'refresh' : 'import') }}</button>
                            </form>
                            @if ($row['product'])<a href="{{ route('admin.products.view', ['addedBy' => 'in-house', 'id' => $row['product']->id]) }}">{{ translate('open_store_product') }} #{{ $row['product']->id }}</a>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $paginator->links() }}
        @endif

        <div class="k-match__apart">
            <section class="k-diary">
                <h2 class="k-title">{{ translate('price_synchronization_history') }}</h2>
                @if ($priceChanges->isEmpty())
                    <p>{{ translate('no_price_changes_yet') }}</p>
                @else
                    <x-k.story>
                        @foreach ($priceChanges as $change)
                            <x-k.moment :name="translate('price_field_' . $change->field)" :when="$change->created_at ? dateForItsReaders($change->created_at, 'j M, h:i A') : null" icon="coins"><p class="k-diary__line"><span class="k-willdo__change">@if ($change->old_value !== null)<s>{{ besideItsCode(written: amountInFigures(amount: (float) $change->old_value, decimals: $decimals), currencyCode: $currency) }}</s><x-k.icon name="arrow-end" :size="14" directional />@endif<b>{{ besideItsCode(written: amountInFigures(amount: (float) $change->new_value, decimals: $decimals), currencyCode: $currency) }}</b></span><span>{{ translate('product') }}: <span class="k-num">#{{ $change->product_id }}</span></span><span>{{ translate($change->source === 'import' ? 'written_when_it_was_taken_over' : 'the_supplier_changed_it') }}</span></p></x-k.moment>
                        @endforeach
                    </x-k.story>
                @endif
            </section>
            <section>
                <h2 class="k-title">{{ translate('profit_margin') }}</h2>
                <p>{{ translate('m5azn_margin_limitation') }}</p>
                @if ($least > 0)<p><b>{{ translate('minimum_margin_percent') }}: <span class="k-num">{{ percentInFigures(figure: $config->get('min_margin_percent')) }}</span></b></p>@endif
            </section>
        </div>
    </div>
@endsection
