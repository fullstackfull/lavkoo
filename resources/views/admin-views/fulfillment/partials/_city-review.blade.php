{{-- The Torod Point city review: how complete the cached city list is, our cities orders are waiting on with Torod's candidates beside them, the approved matches, and a manual match. Expects $cityReview (App\Services\Fulfillment\ProviderCityReview::overview) and $page (App\Services\Fulfillment\AccountOfThePage). --}}
@php
    $run = $cityReview['last_run'];
    $verdictTone = ['full' => 'success', 'partial' => 'warning', 'failed' => 'danger'];
    $regionTone = ['confirmed' => 'success', 'unknown' => 'neutral', 'unplaceable' => 'warning'];
    $statusTone = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'retired' => 'neutral'];
    $flagLabel = static fn (?bool $flag): string => $flag === null ? '—' : ($flag ? translate('yes') : translate('no'));
@endphp

<section class="k-roads">
    <header class="k-roads__book">
        <div>
            <h2>{{ translate('city_directory') }}</h2>
            @if ($run === null)
                <p>{{ translate('city_sync_never_run') }}</p>
            @else
                <p><x-k.badge :tone="$verdictTone[$run->verdict] ?? 'neutral'">{{ translate('city_sync_' . $run->verdict) }}</x-k.badge>
                    <span>{{ translate('city_sync_cities_read') }}: <b class="k-num">{{ $run->distinct_ids }}</b></span>
                    @if ($run->expected_total !== null)<span>{{ translate('city_sync_provider_total') }}: <b class="k-num">{{ $run->expected_total }}</b></span>@endif
                    <span>{{ translate('address_provider_requests') }}: <b class="k-num">{{ $run->pages }}</b></span>
                    <span>{{ $run->finished_at?->diffForHumans() }}</span></p>
                @if ($run->reason)<p>{{ translate('reason') }}: {{ $run->reason }}</p>@endif
                @if ($run->verdict !== 'full')<p><b>{{ translate('city_sync_incomplete_help') }}</b></p>@endif
            @endif
            <p>
                <span>{{ translate('city_directory_cached') }}: <b class="k-num">{{ $cityReview['directory']['total'] }}</b></span>
                <span>{{ translate('city_directory_selected') }}: <b class="k-num">{{ $cityReview['directory']['selected'] }}</b></span>
                <span>{{ translate('city_directory_missing') }}: <b class="k-num">{{ $cityReview['directory']['missing'] }}</b></span>
            </p>
        </div>
        <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', ['torod-point', 'cities']) }}">@csrf
            <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('sync_cities_now') }}</button></form>
        @if ($cityReview['runs']->count() > 1)
            <details>
                <summary>{{ translate('its_earlier_readings') }}</summary>
                <x-k.story>
                    @foreach ($cityReview['runs'] as $past)
                        <x-k.moment :name="translate('city_sync_' . $past->verdict)" :when="$past->finished_at?->diffForHumans()" :state="$past->verdict === 'failed' ? 'bad' : null" icon="refresh"><p class="k-diary__line"><span>{{ translate('city_sync_cities_read') }}: {{ $past->distinct_ids }}</span><span>{{ translate('address_provider_requests') }}: {{ $past->pages }}</span><span>{{ $past->reason }}</span></p></x-k.moment>
                    @endforeach
                </x-k.story>
            </details>
        @endif
    </header>

    <h2 class="k-title">{{ translate('cities_waiting_for_a_decision') }}</h2>
    @forelse ($cityReview['cities'] as $block)
        @php($city = $block['city'])
        <article class="k-roads__city">
            <div>
                <h3>{{ $city->name_ar }} / <bdi dir="ltr">{{ $city->name_en }}</bdi></h3>
                <p>{{ $city->region?->name_ar }} / <bdi dir="ltr">{{ $city->region?->name_en }}</bdi> <span class="k-num">#{{ $city->id }}</span></p>
                <p>
                    @if ($block['orders'] > 0)<x-k.badge tone="warning">{{ translate('city_orders_waiting') }}: {{ $block['orders'] }}</x-k.badge>@endif
                    @if ($block['conflict'])<x-k.badge tone="danger">{{ translate('city_has_several_candidates') }}</x-k.badge>@endif
                    @if ($block['code'])<x-k.badge>{{ translate('city_hold_code_' . $block['code']) }}</x-k.badge>@endif
                </p>
                @if ($block['shipments'] !== [])
                    <p>
                        @foreach ($block['shipments'] as $shipment)
                            <a class="k-num" href="{{ route('admin.fulfillment-providers.fulfillments.show', $shipment['id']) }}">{{ $shipment['reference'] }}</a>
                        @endforeach
                    </p>
                @endif
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.cities.discover') }}">@csrf
                    <input type="hidden" name="address_city_id" value="{{ $city->id }}">
                    <button class="k-btn k-btn--quiet" type="submit"><x-k.icon name="search" :size="16" />{{ translate('city_find_candidates_at_torod') }}</button>
                </form>
            </div>

            @if ($block['candidates'] === [])
                <p class="k-roads__none">{{ translate('city_no_candidates_known') }}</p>
            @else
                <ul>
                    @foreach ($block['candidates'] as $entry)
                        @php($candidate = $entry['candidate'])
                        @php($torodCity = $candidate->city)
                        <li @class(['is-tied' => $entry['status'] === 'approved', 'is-over' => $entry['status'] === 'rejected'])>
                            <i class="k-match__thread" aria-hidden="true"></i>
                            <div>
                                <h4>{{ $torodCity->name_ar }} / <bdi dir="ltr">{{ $torodCity->name_en }}</bdi></h4>
                                <p><span>{{ translate('torod_city_id') }}: <b class="k-num">{{ $torodCity->external_id }}</b></span><span>{{ translate('city_torod_region') }}: <span class="k-num">{{ $torodCity->region_external_id }}</span> {{ $torodCity->region_name_ar }} / <bdi dir="ltr">{{ $torodCity->region_name_en }}</bdi></span><span>{{ translate('selected') }}: {{ $flagLabel($torodCity->is_selected) }}</span>@if ($torodCity->prefix)<span>{{ translate('prefix') }}: <bdi>{{ $torodCity->prefix }}</bdi></span>@endif</p>
                                <p><x-k.badge :tone="$regionTone[$candidate->region] ?? 'neutral'">{{ translate('city_region_' . $candidate->region) }}</x-k.badge>
                                    @if ($entry['status'])<x-k.badge :tone="$statusTone[$entry['status']] ?? 'neutral'">{{ translate('mapping_status_' . $entry['status']) }}</x-k.badge>@endif</p>
                            </div>
                            <div class="k-roads__say">
                                @if ($entry['status'] !== 'approved')
                                    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.cities.approve') }}">@csrf
                                        <input type="hidden" name="address_city_id" value="{{ $city->id }}">
                                        <input type="hidden" name="external_city_id" value="{{ $torodCity->external_id }}">
                                        @if ($block['approved'])<input type="hidden" name="replacing" value="{{ $block['approved']->id }}">@endif
                                        <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="link" :size="16" />{{ $block['approved'] ? translate('city_replace_with_this') : translate('approve_match') }}</button>
                                    </form>
                                    @if ($entry['status'] !== 'rejected')
                                        <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.cities.reject') }}">@csrf
                                            <input type="hidden" name="address_city_id" value="{{ $city->id }}">
                                            <input type="hidden" name="external_city_id" value="{{ $torodCity->external_id }}">
                                            <button class="k-round" type="submit" aria-label="{{ translate('reject') }}" title="{{ translate('reject') }}"><x-k.icon name="close" :size="17" /></button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="k-rounds__quiet"><b>{{ translate('city_nothing_waiting') }}</b><br>{{ translate('city_nothing_waiting_help') }}</p>
    @endforelse

    <h2 class="k-title">{{ translate('city_manual_match') }}</h2>
    <p>{{ translate('city_manual_match_help') }}</p>
    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.cities.approve') }}" id="manual-city-match" class="k-roads__hand" data-k-needs-both>@csrf
        <div><label for="manual-city-id">{{ translate('city_search_our_cities') }}</label>
            <x-k.pick :url="$page->url('admin.fulfillment-providers.torod.cities.internal-search')" :says="translate('write_the_name_of_the_city')" only><input type="hidden" name="address_city_id" id="manual-city-id"></x-k.pick></div>
        <i class="k-match__thread" aria-hidden="true"></i>
        <div><label for="manual-provider-city-id">{{ translate('search_torod_cities') }}</label>
            <x-k.pick :url="$page->url('admin.fulfillment-providers.torod.cities.search')" :says="translate('write_the_name_of_the_city')" only><input type="hidden" name="external_city_id" id="manual-provider-city-id"></x-k.pick></div>
        <button class="k-btn k-btn--primary" type="submit" id="manual-city-submit" disabled><x-k.icon name="link" :size="17" />{{ translate('approve_match') }}</button>
    </form>

    <h2 class="k-title">{{ translate('city_approved_matches') }}</h2>
    @if ($cityReview['approved'] === [])
        <p>{{ translate('no_mappings_yet') }}</p>
    @else
        <ul class="k-roads__tied">
            @foreach ($cityReview['approved'] as $row)
                @php($mapping = $row['mapping'])
                @php($decision = collect($mapping->evidence['decisions'] ?? [])->last())
                <li>
                    <div><h3>{{ $row['city']?->name_ar }} / <bdi dir="ltr">{{ $row['city']?->name_en }}</bdi></h3><p><span>{{ $row['city']?->region?->name_ar }}</span><span class="k-num">#{{ $mapping->address_city_id }}</span></p></div>
                    <i class="k-match__thread" aria-hidden="true"></i>
                    <div><h3>@if ($row['provider_city']){{ $row['provider_city']->name_ar }} / <bdi dir="ltr">{{ $row['provider_city']->name_en }}</bdi>@else{{ translate('torod_city_id') }}@endif <span class="k-num">{{ $mapping->external_city_id }}</span></h3><p>{{ translate('city_torod_region') }}: <span class="k-num">{{ $mapping->external_region_id }}</span> @if ($row['provider_city']){{ $row['provider_city']->region_name_ar }} / <bdi dir="ltr">{{ $row['provider_city']->region_name_en }}</bdi>@endif</p></div>
                    <p>{{ in_array($mapping->method, ['manual', 'auto_unique', 'exact_name', 'discovery'], true) ? translate('city_method_' . $mapping->method) : $mapping->method }}<br>{{ $mapping->approved_at?->diffForHumans() }}@if (! empty($decision['by']['name']))<br>{{ $decision['by']['name'] }}@endif</p>
                    <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.cities.retire', [$mapping->id]) }}">@csrf
                        <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ asked(translate('are_you_sure')) }}">{{ translate('retire') }}</button></form>
                </li>
            @endforeach
        </ul>
    @endif
</section>
