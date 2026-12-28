@extends('layouts.admin.app')

@section('title', translate('Stock_by_Location'))

@section('content')
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Stock_by_Location')" :subtitle="translate('stock_by_location_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'inventory'])

        @if ($selected === null)
            <x-k.empty scene="shelf" :title="translate('no_stock_location_yet')" :text="translate('no_stock_location_yet_help')" />
        @else
            <nav class="k-rack" aria-label="{{ translate('stock_location') }}">
                @foreach ($locations as $location)
                    <a href="{{ route('admin.sales-channels.inventory.index', ['location' => $location->id]) }}" @if ($location->id === $selected->id) aria-current="page" @endif><bdi>{{ $location->name }}</bdi></a>
                @endforeach
            </nav>

            <section class="k-house" aria-labelledby="this-location">
                <div>
                    <h2 id="this-location"><bdi>{{ $selected->name }}</bdi></h2>
                    <x-k.facts lines>
                        <div><dt>{{ translate('type') }}</dt><dd>{{ $labels->locationType($selected->type) }}</dd></div>
                        <div><dt>{{ translate('source_of_the_figures') }}</dt><dd>{{ $labels->locationSource($selected->source_of_truth) }}</dd></div>
                        @if ($selected->sales_channel_account_id)
                            <div><dt>{{ translate('channel_account') }}</dt><dd><bdi>{{ $accounts->get($selected->sales_channel_account_id) ?? '#' . $selected->sales_channel_account_id }}</bdi></dd></div>
                        @endif
                        <div><dt>{{ translate('sold_from_the_store') }}</dt><dd>{{ $selected->storefront_sellable ? translate('yes') : translate('no') }}</dd></div>
                        <div><dt>{{ translate('offered_to_channels') }}</dt><dd>{{ $selected->publishable_channels ? implode(', ', array_map($labels->outlet(...), $selected->publishable_channels)) : translate('none_of_them') }}</dd></div>
                        @unless ($sku)<div><dt>{{ translate('skus') }}</dt><dd class="k-num">{{ number_format($skus) }}</dd></div>@endunless
                    </x-k.facts>
                </div>
                <form method="POST" action="{{ route('admin.sales-channels.inventory.locations.channels', $selected->id) }}">@csrf
                    <h3>{{ translate('which_channels_this_location_feeds') }}</h3>
                    <p>{{ translate('a_channel_takes_stock_from_this_location_only_when_it_is_ticked_here') }}</p>
                    <input type="hidden" name="channels[]" value="">
                    <div class="k-house__taps">
                        @foreach ($admissibleChannels as $channel)
                            <label for="feeds-{{ $channel }}"><input type="checkbox" id="feeds-{{ $channel }}" name="channels[]" value="{{ $channel }}" @checked(in_array($channel, (array) ($selected->publishable_channels ?? []), true))><i aria-hidden="true"></i><span>{{ $labels->outlet($channel) }}</span></label>
                        @endforeach
                    </div>
                    <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                </form>
            </section>

            <form method="GET" action="{{ route('admin.sales-channels.inventory.index') }}" class="k-sift">
                <input type="hidden" name="location" value="{{ $selected->id }}">
                <div class="k-sift__first">
                    <label class="k-sift__find"><x-k.icon name="search" :size="19" /><input type="search" id="stock-sku" name="sku" value="{{ $sku }}" aria-label="{{ translate('SKU') }}" placeholder="{{ translate('SKU') }}"></label>
                    <x-k.button type="submit" variant="primary">{{ translate('filter') }}</x-k.button>
                    @if ($sku)<a class="k-sift__none" href="{{ route('admin.sales-channels.inventory.index', ['location' => $selected->id]) }}">{{ translate('reset') }}</a>@endif
                </div>
            </form>

            @if ($rows->isEmpty())
                @if ($sku)
                    <x-k.empty scene="search_none" :title="translate('no_stock_figure_matches')" :text="translate('no_stock_figure_matches_help')">
                        <x-slot:action><x-k.button :href="route('admin.sales-channels.inventory.index', ['location' => $selected->id])">{{ translate('reset') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @else
                    <x-k.empty scene="shelf" :title="translate('no_stock_figures_yet')" :text="translate('no_stock_figures_yet_help')" />
                @endif
            @else
                {{-- A bar is full at twice the usual stock of the page: one shelf with thousands does not make every other look empty. --}}
                @php $fullShelf = max(1, 2 * (int) $rows->median(fn (array $row): int => (int) $row['availability']->available)); @endphp
                <div class="k-shelves">
                    @foreach ($rows as $row)
                        @include('admin-views.sales-channels.partials._shelf')
                    @endforeach
                </div>
                @if ($rows->hasPages())<div class="mt-4">{{ $rows->links() }}</div>@endif
            @endif
            <p class="k-underword">{{ translate('stock_by_location_note') }}</p>
            <p class="k-underword">{{ translate('stock_net_note') }}</p>
        @endif
    </div>
@endsection
