@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')

@section('title', translate('returns_awaiting_a_decision'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('returns_awaiting_a_decision')" :subtitle="translate('returns_awaiting_a_decision_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')" />

        @include('admin-views.operational-costs.partials._module-state')

        <div class="k-counter">
            <div class="k-counter__returns">
                @forelse ($lines as $line)
                    @php
                        $product = $products->get($line->product_id);
                        $cost = $costs[$line->id] ?? null;
                    @endphp
                    <article class="k-back">
                        <header>
                            <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="72" height="86" loading="lazy">
                            <div>
                                @if ($line->order)
                                    <p><a href="{{ route('admin.sales-channels.orders.show', $line->order) }}"><bdi>{{ $line->order->external_order_id }}</bdi></a>
                                        <span dir="auto">{{ $line->order->account?->name }}</span>
                                        @if ($line->order->purchased_at)<time datetime="{{ $line->order->purchased_at->toDateString() }}">{{ dateForItsReaders($line->order->purchased_at, 'j M Y') }}</time>@endif</p>
                                @endif
                                @if ($line->product_id)<h2 dir="auto">{{ $product?->name ?? $productNames[$line->product_id] ?? '#' . $line->product_id }}</h2>@endif
                                @if ($cost)
                                    <p class="k-back__cost"><span>{{ translate('left_the_stock_at') }}: <b class="k-num">{{ CostFormat::amount($cost['total'], $cost['currency']) }}</b></span>
                                        @if ($cost['each'] && $cost['units'] > 1)<span>{{ translate('cost_of_one_unit') }}: <b class="k-num">{{ CostFormat::amount($cost['each'], $cost['currency']) }}</b></span>@endif</p>
                                @else
                                    <p class="k-back__cost">{{ translate('no_cost_was_recognised_for_these_units') }}</p>
                                @endif
                            </div>
                            @if ($line->order)
                                <a class="k-btn k-btn--quiet" href="{{ route('admin.operational-costs.profit.order', ['type' => 'channel_order', 'id' => $line->order->id]) }}">{{ translate('profit_of_a_sale') }}</a>
                            @endif
                        </header>
                        @include('admin-views.operational-costs.partials._return-decision', ['line' => $line, 'standing' => $standing[$line->id], 'locations' => $locations, 'canDecide' => true, 'cost' => $cost])
                    </article>
                @empty
                    <x-k.empty scene="parcel_open" :title="translate('no_returns_awaiting_a_decision')" :text="translate('no_returns_awaiting_a_decision_help')">
                        <x-slot:action>
                            <a class="k-btn" href="{{ route('admin.operational-costs.profit.index') }}">{{ translate('profitability') }}</a>
                        </x-slot:action>
                    </x-k.empty>
                @endforelse
                {{ $lines->links() }}
            </div>

            <aside class="k-counter__ways" aria-labelledby="two-ways">
                @if ($lines->isNotEmpty())<p class="k-counter__count"><strong class="k-num">{{ $lines->total() }}</strong><span>{{ translate('returns_waiting') }}</span></p>@endif
                <h2 id="two-ways">{{ translate('two_ways_for_what_came_back') }}</h2>
                <dl>
                    <div class="is-kept"><x-k.icon name="warehouse" :size="22" /><dt>{{ translate('back_on_the_shelf') }}</dt><dd>{{ translate('back_on_the_shelf_help') }}</dd></div>
                    <div class="is-gone"><x-k.icon name="trash" :size="22" /><dt>{{ translate('written_off_as_damaged') }}</dt><dd>{{ translate('written_off_as_damaged_help') }}</dd></div>
                </dl>
                <p>{{ translate('a_refund_alone_changes_only_the_revenue') }}</p>
            </aside>
        </div>
    </div>
@endsection
