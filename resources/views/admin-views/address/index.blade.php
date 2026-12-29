@extends('layouts.admin.app')

@section('title', translate('address_system'))

@section('content')
    @php
        $mode = $report['mode'];
        $catalog = $report['catalog'];
        $addresses = $report['addresses'];
        $import = $report['last_import'];
        $deliveryZoneUrl = Route::has('admin.business-settings.delivery-zone.index') ? route('admin.business-settings.delivery-zone.index') : null;
        $syncTone = ['full' => 'success', 'partial' => 'warning', 'failed' => 'danger'];
        $isCounted = $addresses['legacy_matched'] !== null;
        // Forty envelopes for all the saved addresses: what has any keeps one, however few they are.
        $envelopesFor = static fn (int $rows): int => $rows === 0 ? 0 : max(1, (int) round($rows / max(1, $addresses['saudi']) * 40));
        $waiting = $envelopesFor($isCounted ? $addresses['legacy_unmatched'] : $addresses['legacy']);
        $sure = $envelopesFor((int) $addresses['legacy_matched']);
        $known = max(0, 40 - $waiting - $sure);
    @endphp
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('address_system')" :subtitle="translate('address_system_subtitle')" />
        @include('admin-views.address.partials._tabs', ['active' => 'overview'])

        @if ($report['zip_restriction'] && $mode['configured'] !== 'off')
            <x-k.word tone="warning"><p role="alert">{{ translate('address_zip_conflict_active') }}
                @if ($deliveryZoneUrl)<a href="{{ $deliveryZoneUrl }}">{{ translate('address_open_delivery_restriction') }}</a>@endif</p></x-k.word>
        @endif

        {{-- The sorting room: every saved address is an envelope, green where the shop knows its city, open where a person still has to say. --}}
        <section class="k-sorting" aria-label="{{ translate('address_saved_saudi_addresses') }}">
            <div class="k-sorting__all"><b class="k-stat__value k-num">{{ number_format($addresses['saudi']) }}</b><span>{{ translate('address_saudi_total') }}</span></div>
            <div class="k-sorting__wall" aria-hidden="true">
                @for ($envelope = 0; $envelope < 40; $envelope++)<i @class(['is-known' => $addresses['saudi'] > 0 && $envelope < $known, 'is-sure' => $envelope >= $known && $envelope < $known + $sure, 'is-waiting' => $envelope >= $known + $sure])></i>@endfor
            </div>
            <dl class="k-sorting__parts">
                <div class="is-known"><dt><i aria-hidden="true"></i>{{ translate('address_unified_count') }}</dt><dd class="k-stat__value k-num">{{ number_format($addresses['unified']) }}</dd></div>
                @if ($isCounted)
                    <div class="is-sure"><dt><i aria-hidden="true"></i>{{ translate('address_legacy_matched_count') }}</dt><dd class="k-stat__value k-num">{{ number_format($addresses['legacy_matched']) }}</dd></div>
                    <div class="is-waiting"><dt><i aria-hidden="true"></i>{{ translate('address_legacy_unmatched_count') }}</dt><dd class="k-stat__value k-num">{{ number_format($addresses['legacy_unmatched']) }}</dd></div>
                @endif
                <div><dt>{{ translate('address_needing_completion') }}</dt><dd class="k-stat__value k-num">{{ number_format($addresses['needing_completion']) }}</dd></div>
                <div><dt>{{ translate('address_without_zip') }}</dt><dd class="k-stat__value k-num">{{ number_format($addresses['without_zip']) }}</dd></div>
            </dl>
            @unless ($isCounted)<p class="k-toward__note"><x-k.icon name="info" :size="17" />{{ translate('address_legacy_not_counted') }}</p>@endunless
            <x-k.button variant="primary" :href="route('admin.address-system.legacy.index')">{{ translate('address_open_legacy_review') }}</x-k.button>
        </section>

        <div class="k-atlas">
            <x-k.part :title="translate('address_mode')">
                @if ($mode['configured'] !== $mode['in_force'])
                    <x-k.facts :items="[[translate('address_mode_in_force'), translate('address_mode_' . $mode['in_force'])], [translate('address_mode_chosen'), translate('address_mode_' . $mode['configured'])]]" />
                @endif
                @if ($mode['configured'] !== $mode['in_force'] && !$report['zip_restriction'])
                    <x-k.word tone="warning"><p>{{ translate('address_mode_held_off_no_cities') }}</p></x-k.word>
                @endif
                @if ($blocked !== [])
                    <x-k.word tone="warning">
                        <div role="alert">
                            @foreach ($blocked as $problem)<p>{{ translate($problem) }}</p>@endforeach
                            @if ($report['zip_restriction'] && $deliveryZoneUrl)
                                <p><a href="{{ $deliveryZoneUrl }}">{{ translate('address_open_delivery_restriction') }}</a></p>
                            @endif
                        </div>
                    </x-k.word>
                @endif

                <form method="POST" action="{{ route('admin.address-system.mode.update') }}">@csrf
                    <div class="k-writing">
                        @foreach ($modes as $option)
                            <label class="k-writing__way is-{{ $option }}">
                                <span class="k-writing__card" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                                <input class="form-check-input" type="radio" name="mode" value="{{ $option }}"
                                       @checked($mode['configured'] === $option) @disabled($option !== 'off' && $blocked !== [])>
                                <b>{{ translate('address_mode_' . $option) }}</b>
                                <small>{{ translate('address_mode_' . $option . '_help') }}</small>
                            </label>
                        @endforeach
                    </div>
                    <x-k.button type="submit" variant="primary">{{ translate('address_mode_save') }}</x-k.button>
                </form>
            </x-k.part>

            <x-k.part :title="translate('address_lists')">
                <x-slot:beside><x-k.button size="sm" icon="download" :href="route('admin.address-system.import.index')">{{ translate('import') }}</x-k.button></x-slot:beside>
                <div class="k-shelfmarks">
                    <a href="{{ route('admin.address-system.regions.index') }}"><x-k.icon name="arch" :size="26" /><b class="k-stat__value k-num">{{ number_format($catalog['regions_active']) }}</b><span>{{ translate('address_regions') }}</span><small>{{ translate('address_switched_off_count') }}: {{ number_format($catalog['regions'] - $catalog['regions_active']) }}</small></a>
                    <a href="{{ route('admin.address-system.cities.index') }}"><x-k.icon name="pin" :size="26" /><b class="k-stat__value k-num">{{ number_format($catalog['cities_active']) }}</b><span>{{ translate('address_cities') }}</span><small>{{ translate('address_switched_off_count') }}: {{ number_format($catalog['cities'] - $catalog['cities_active']) }}</small></a>
                    <span><x-k.icon name="quote" :size="26" /><b class="k-stat__value k-num">{{ number_format($catalog['aliases']) }}</b><span>{{ translate('address_aliases') }}</span></span>
                </div>
                @if ($import === null)
                    <p>{{ translate('address_data_none') }}</p>
                @else
                    <x-k.facts>
                        @if ($import['source'])<div><dt>{{ translate('source') }}</dt><dd>@include('admin-views.address.partials._source', ['source' => $import['source']])</dd></div>@endif
                        <div><dt>{{ translate('address_cities') }}</dt><dd class="k-num">{{ number_format($import['cities']) }}</dd></div>
                        @if ($import['snapshot_at'])<div><dt>{{ translate('address_data_snapshot') }}</dt><dd><time datetime="{{ $import['snapshot_at']->toDateString() }}">{{ dateForItsReaders(date: $import['snapshot_at'], format: 'j F Y') }}</time></dd></div>@endif
                        @if ($import['loaded_at'])<div><dt>{{ translate('address_data_loaded') }}</dt><dd><time datetime="{{ $import['loaded_at']->toDateString() }}">{{ dateForItsReaders(date: $import['loaded_at'], format: 'j F Y') }}</time></dd></div>@endif
                    </x-k.facts>
                @endif
            </x-k.part>

            <x-k.part :title="translate('address_provider_mappings')">
                @if (Route::has('admin.fulfillment-providers.torod.matching'))
                    <x-slot:beside><x-k.button size="sm" icon="link" :href="route('admin.fulfillment-providers.torod.matching')">{{ translate('address_open_provider_matching') }}</x-k.button></x-slot:beside>
                @endif
                @if (! $report['mappings_ready'])
                    <p>{{ translate('address_mappings_not_ready') }}</p>
                @elseif ($report['providers'] === [])
                    <p>{{ translate('address_no_provider_mappings') }}</p>
                @else
                    @foreach ($report['providers'] as $provider)
                        <article class="k-reach">
                            <h3 dir="auto">{{ $provider['label'] }}</h3>
                            @if ($provider['last_sync'])
                                <p><x-k.badge :tone="$syncTone[$provider['last_sync']['verdict']] ?? 'neutral'">{{ translate('address_sync_' . $provider['last_sync']['verdict']) }}</x-k.badge> <small>{{ translate('address_last_city_sync') }}: {{ $provider['last_sync']['at']?->diffForHumans() }}</small></p>
                            @endif
                            <div class="k-reach__bar" style="--k-reached: {{ round(max(0, $catalog['cities_active'] - $provider['cities_without_approved']) / max(1, $catalog['cities_active']) * 100, 1) }}%" aria-hidden="true"><i></i></div>
                            <dl>
                                @foreach (['approved' => 'address_mapping_approved', 'pending' => 'address_mapping_pending', 'rejected' => 'address_mapping_rejected', 'retired' => 'address_mapping_retired', 'cities_without_approved' => 'address_cities_without_mapping'] as $part => $words)
                                    <div><dt>{{ translate($words) }}</dt><dd class="k-num">{{ number_format($provider[$part]) }}</dd></div>
                                @endforeach
                            </dl>
                        </article>
                    @endforeach
                @endif
            </x-k.part>
        </div>
    </div>
@endsection
