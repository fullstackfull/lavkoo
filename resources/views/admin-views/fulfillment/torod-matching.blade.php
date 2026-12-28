@extends('layouts.admin.app')

@section('title', translate('torod_product_matching'))

@section('content')
    @php
        $searchProducts = $page->url('admin.fulfillment-providers.torod.products.search');
        $searchCities = $page->url('admin.fulfillment-providers.torod.cities.search');
        $free = max(0, $counts['staged'] - $counts['mapped']);
        $asked = (string) request('q', '');
        $tabCounts = ['unmatched' => $free, 'matched' => $counts['mapped'], 'all' => $counts['staged']];
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('torod_product_matching')" :subtitle="translate('torod_product_matching_subtitle')" :back="$page->url('admin.fulfillment-providers.show', ['torod-point'])">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="settings" :href="$page->url('admin.fulfillment-providers.show', ['torod-point'])">{{ translate('settings') }}</x-k.button>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', ['torod-point', 'products']) }}">@csrf
                    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('sync_warehouse_products_now') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.fulfillment.partials._account-choice', ['route' => 'admin.fulfillment-providers.torod.matching'])

        <section class="k-pane k-night k-stage k-match__stands">
            <div><b class="k-num">{{ $counts['staged'] }}</b><span>{{ translate('warehouse_products_staged') }}</span></div>
            <i style="--k-tied: {{ $counts['staged'] > 0 ? round(min(1, $counts['mapped'] / $counts['staged']) * 100) : 0 }}%" aria-hidden="true"></i>
            <div><b class="k-num">{{ $counts['mapped'] }}</b><span>{{ translate('mapped') }}</span></div>
            <p>{{ translate('torod_matching_rules') }}</p>
        </section>

        <div class="k-parcels__ask">
            <form method="GET" class="k-parcels__find">
                @foreach (request()->except(['q', 'page']) as $name => $value)@if (is_string($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
                <input class="form-control" type="search" name="q" value="{{ $asked }}" placeholder="{{ translate('its_name_its_sku_or_its_barcode') }}" aria-label="{{ translate('its_name_its_sku_or_its_barcode') }}">
                <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
            </form>
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach (['unmatched', 'matched', 'all'] as $tab)
                    <a href="{{ $page->url('admin.fulfillment-providers.torod.matching', ['status' => $tab] + ($asked === '' ? [] : ['q' => $asked])) }}" @if ($status === $tab) aria-current="page" @endif>{{ translate('matching_tab_' . $tab) }} <span class="k-num">{{ $tabCounts[$tab] }}</span></a>
                @endforeach
            </nav>
        </div>

        @if ($rows->isEmpty())
            @if ($asked !== '' || ($counts['staged'] > 0 && $status !== 'all'))
                <x-k.empty :scene="$asked === '' ? 'rings_link' : 'search_none'" :title="translate($asked === '' ? 'nothing_waits_here' : 'nothing_by_this_name')" :text="translate($asked === '' ? 'every_product_of_this_list_has_been_seen_to' : 'try_another_name_or_its_number')" />
            @else
                <x-k.empty scene="rings_link" :title="translate('no_warehouse_products_staged')" :text="translate('no_warehouse_products_staged_help')" />
            @endif
        @else
            <ol class="k-match">
                @foreach ($rows as $row)
                    @php
                        $item = $row['item'];
                        $tied = $row['matched'] ? $mapped->firstWhere('external_id', $item->external_id) : null;
                        $ours = $tied ? ($products[$tied->product_id] ?? null) : null;
                    @endphp
                    <li @class(['is-tied' => $row['matched']])>
                        <article>
                            <h2><bdi>{{ $item->name }}</bdi></h2>
                            <p><span>{{ translate('warehouse_id') }}: <bdi class="k-num">{{ $item->external_id }}</bdi></span>@if ($item->sku)<span>{{ translate('SKU') }}: <bdi class="k-num">{{ $item->sku }}</bdi></span>@endif @if ($item->barcode)<span>{{ translate('barcode') }}: <bdi class="k-num">{{ $item->barcode }}</bdi></span>@endif</p>
                            <p><span>{{ translate('stock_reported') }}: <b class="k-num">{{ $item->stock ?? '—' }}</b></span><small>{{ translate('stock_unconfirmed_field') }}</small></p>
                        </article>
                        <i class="k-match__thread" aria-hidden="true"></i>
                        @if ($row['matched'])
                            <div class="k-match__ours"><small>{{ translate('already_matched') }}</small>@if ($tied)<h3><bdi>{{ $ours->name ?? '#' . $tied->product_id }}</bdi></h3><p class="k-num">#{{ $tied->product_id }}</p>@endif</div>
                        @endif
                        @unless ($row['matched'])
                            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.approve') }}" class="k-match__ask">@csrf
                                <input type="hidden" name="catalog_item_id" value="{{ $item->id }}">
                                @if ($row['suggestions'] === [])
                                    <p>{{ translate('no_suggestions') }}</p>
                                @else
                                    <div class="k-match__like" role="group" aria-label="{{ translate('suggestions') }}">
                                        @foreach ($row['suggestions'] as $suggestion)
                                            <button type="button" data-k-gives="{{ json_encode(['id' => $suggestion['product_id'], 'name' => $suggestion['name']]) }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><b><bdi>{{ $suggestion['name'] }}</bdi></b><small><span class="k-num">#{{ $suggestion['product_id'] }}</span>@foreach ($suggestion['reasons'] as $reason)<span>{{ translate('match_reason_' . $reason) }}</span>@endforeach</small></button>
                                        @endforeach
                                    </div>
                                @endif
                                <label class="visually-hidden" for="match-{{ $item->id }}">{{ translate('store_product') }}</label>
                                <x-k.pick :url="$searchProducts" :says="translate('our_product_by_its_name_or_its_number')" :known="isset($row['suggestions'][0]) ? ['id' => $row['suggestions'][0]['product_id'], 'name' => $row['suggestions'][0]['name']] : null"><input class="form-control" type="number" min="1" id="match-{{ $item->id }}" name="product_id" placeholder="{{ translate('store_product_id') }}" value="{{ $row['suggestions'][0]['product_id'] ?? '' }}" required></x-k.pick>
                                <div class="k-match__end">
                                    <input class="form-control" type="text" name="variant_key" placeholder="{{ translate('variant_key_optional') }}" aria-label="{{ translate('variant_key_optional') }}">
                                    <label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="assign_to_provider" value="1">{{ translate('also_assign_product_to_torod_point') }}</label>
                                    <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="link" :size="17" />{{ translate('approve_match') }}</button>
                                </div>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ol>
            {{ $paginator->links() }}
        @endif

        <section class="k-match__tied">
            <h2 class="k-title">{{ translate('approved_mappings') }}</h2>
            @if ($mapped->isEmpty())
                <p class="k-rounds__quiet">{{ translate('no_mappings_yet') }}</p>
            @else
                <ul>
                    @foreach ($mapped as $mapping)
                        @php($product = $products[$mapping->product_id] ?? null)
                        <li @class(['is-over' => $mapping->status->value !== 'approved'])>
                            <div><h3><bdi>{{ $product->name ?? '#' . $mapping->product_id }}</bdi></h3><p>@if ($mapping->variant_key !== '')<span>{{ $mapping->variant_key }}</span>@endif<span>{{ ($product->fulfillment_provider ?? null) === 'torod_point' ? translate('torod_point') : translate('not_assigned_to_torod_point') }}</span></p></div>
                            <i class="k-match__thread" aria-hidden="true"></i>
                            <div><p><span>{{ translate('warehouse_id') }}: <bdi class="k-num">{{ $mapping->external_id }}</bdi></span>@if ($mapping->external_sku)<span>{{ translate('SKU') }}: <bdi class="k-num">{{ $mapping->external_sku }}</bdi></span>@endif</p>
                                <x-k.badge :tone="$mapping->status->value === 'approved' ? 'success' : 'neutral'">{{ translate('mapping_status_' . $mapping->status->value) }}</x-k.badge></div>
                            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.stock') }}">@csrf
                                <input type="hidden" name="mapping_id" value="{{ $mapping->id }}">
                                <label for="stock-{{ $mapping->id }}">{{ translate('stock') }}: <b class="k-num">{{ $mapping->provider_stock ?? '—' }}</b> <small>{{ translate('stock_source_' . $mapping->stock_source->value) }}</small></label>
                                <span><input class="form-control" id="stock-{{ $mapping->id }}" type="number" min="0" name="quantity" placeholder="{{ translate('manual_stock') }}">
                                    <button class="k-round" type="submit" aria-label="{{ translate('save') }}" title="{{ translate('save') }}"><x-k.icon name="check" :size="17" /></button></span></form>
                            @if ($mapping->status->value === 'approved')
                                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.retire', [$mapping->id]) }}">@csrf
                                    <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ translate('are_you_sure') }}">{{ translate('retire') }}</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($cityReview !== null)
            @include('admin-views.fulfillment.partials._city-review', ['cityReview' => $cityReview])
        @endif

        <div class="k-match__apart">
            <section>
                <h2 class="k-title">{{ translate('city_mapping') }}</h2>
                @if ($cityReview !== null)<p>{{ translate('city_alias_legacy_note') }}</p>@endif
                <p>{{ translate('city_mapping_help') }}</p>
                @if ($unmappedCities !== [])
                    <p><b>{{ translate('cities_waiting_for_a_match') }}</b></p>
                    <div class="k-match__typed" data-k-writes-one="city-alias">@foreach ($unmappedCities as $city)<button type="button"><bdi>{{ $city }}</bdi></button>@endforeach</div>
                @endif
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.alias') }}">@csrf
                    <x-k.field :label="translate('city_as_customers_write_it')" for="city-alias" required><input class="form-control" id="city-alias" name="alias" required></x-k.field>
                    <x-k.field :label="translate('their_city')" for="alias-city" required>
                        <x-k.pick :url="$searchCities" :says="translate('search_torod_cities')"><input class="form-control" type="text" id="alias-city" name="external_city_id" placeholder="{{ translate('torod_city_id') }}" required></x-k.pick>
                    </x-k.field>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                </form>
            </section>
            <section>
                <h2 class="k-title">{{ translate('push_products_to_warehouse') }}</h2>
                <p>{{ translate('push_products_help') }}</p>
                @unless ($config->bool('push_products_enabled'))<p><b>{{ translate('push_products_switched_off') }}</b></p>@endunless
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.push') }}">@csrf
                    <x-k.field :label="translate('store_product')" for="push-product" required>
                        <x-k.pick :url="$searchProducts" :says="translate('our_product_by_its_name_or_its_number')"><input class="form-control" id="push-product" name="product_ids[]" type="number" min="1" placeholder="{{ translate('store_product_id') }}" required></x-k.pick>
                    </x-k.field>
                    <button class="k-btn k-btn--secondary" type="submit" @disabled(!$config->bool('push_products_enabled'))><x-k.icon name="send" :size="17" />{{ translate('push') }}</button>
                </form>
            </section>
        </div>
    </div>
@endsection
