@extends('layouts.seller.app')

@section('title', translate('what_to_order'))

@use('App\Services\Marketplace\Buying\BuyingDesk')
@use('App\Services\Marketplace\Buying\SheetOfWhatToOrder')
@php
    $isToOrder = $asked['view'] === BuyingDesk::TO_ORDER;
    $see = static fn (string $view): string => route('seller.inventory.to-order', array_filter(['view' => $view, 'search' => $asked['search']]));
@endphp

@section('content')
    <div class="k-cellar">
        <x-k.page-header :title="translate('what_to_order')" :subtitle="translate('what_runs_out_and_how_much_of_it_to_order')" :back="route('seller.inventory.index')" :backLabel="translate('nav_inventory')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('seller.inventory.to-order.export', request()->only(['view', 'search'])) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @if (!$isCounted)<p class="k-note">{{ translate('how_fast_the_goods_sell_is_counted_every_night') }}</p>@endif
        <x-k.data-view searchName="search" :searchValue="$asked['search']" :searchPlaceholder="translate('name_or_code')">
            <x-slot:quick>
                <a class="k-quick" href="{{ $see(BuyingDesk::TO_ORDER) }}" @if ($isToOrder) aria-current="true" @endif>{{ translate('to_order') }}: <b class="k-num">{{ number_format($toOrder) }}</b></a>
                <a class="k-quick" href="{{ $see(BuyingDesk::UNSURE) }}" @if (!$isToOrder) aria-current="true" @endif>{{ translate('without_a_number') }}: <b class="k-num">{{ number_format($unsure) }}</b></a>
            </x-slot:quick>

            @if ($lines->isEmpty())
                <x-k.empty :scene="$asked['search'] !== '' ? 'search_none' : 'bottle_full'" :title="translate($asked['search'] !== '' ? 'nothing_here_is_like_this' : ($isToOrder ? 'nothing_has_to_be_ordered_today' : 'every_product_here_has_a_number'))" :text="translate($isToOrder ? 'what_you_have_lasts_until_a_new_delivery' : 'goods_with_too_few_sales_or_a_near_expiry_date_would_stand_here')" />
            @else
                <table class="k-table k-table--folds k-table--card">
                    <thead>
                    <tr>
                        <th class="k-cell--flask"></th>
                        <th class="k-cell--grows">{{ translate('product') }}</th>
                        <th class="k-table__num">{{ translate('in_stock') }}</th>
                        <th class="k-table__num">{{ translate('kept_by_open_orders') }}</th>
                        <th class="k-table__num">{{ translate('sold_a_day_in_30_days') }}</th>
                        <th class="k-table__num">{{ translate('sold_a_day_in_90_days') }}</th>
                        <th>{{ translate('it_lasts') }}</th>
                        <th class="k-table__num">{{ translate('suggested_number') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($lines as $line)
                        @php
                            [$kind, $advice] = [$line['kind'], $line['advice']];
                            $one = $goods[$kind->productId] ?? null;
                            $full = max($kind->free() > 0 ? 6 : 0, min(100, (int) round(($advice->daysLeft ?? 0) / max(1, $rule->coverDays()) * 100)));
                        @endphp
                        <tr>
                            <td class="k-cell--flask"><span class="k-cellar__face"><img src="{{ $one['picture'] ?? '' }}" alt="" width="46" height="56" loading="lazy"><i class="k-flask is-low" style="--k-full:{{ $full }}" aria-hidden="true"></i></span></td>
                            <td class="k-cell--grows">
                                <a href="{{ url('vendor/products/view/' . $kind->productId) }}" dir="auto">{{ $one['name'] ?? '#' . $kind->productId }}</a>
                                <span class="k-table__under"><bdi>{{ $kind->variant !== '' ? $kind->variant : $kind->sku }}</bdi></span>
                                <details class="k-cellar__why"><summary>{{ translate($advice->number ? 'why_this_number' : 'why_no_number') }}</summary><ul>@foreach ($advice->inWords() as $sentence)<li>{{ $sentence }}</li>@endforeach</ul></details>
                            </td>
                            <td class="k-table__num k-cell--first"><span class="k-num">{{ number_format($kind->stock) }}</span></td>
                            <td class="k-table__num k-cell--quiet"><span class="k-num">{{ number_format($kind->keptByOrders) }}</span></td>
                            <td class="k-table__num k-cell--quiet"><span class="k-num">{{ SheetOfWhatToOrder::aDay(sold: $kind->sold30, days: $kind->days30) }}</span></td>
                            <td class="k-table__num k-cell--quiet"><span class="k-num">{{ SheetOfWhatToOrder::aDay(sold: $kind->sold90, days: $kind->days90) }}</span></td>
                            <td class="k-cell--runs"><span class="k-runs is-soon">@if ($advice->daysLeft !== null)<b>{{ $advice->daysLeft < 1 ? translate('gone_today') : countOf(of: 'day', count: $advice->daysLeft) }}</b>@endif</span></td>
                            <td class="k-table__num k-cell--do">@if ($advice->number)<b class="k-num k-cellar__order">{{ number_format($advice->number) }}</b>@else<span>{{ translate($advice->says === 'would_expire' ? 'it_would_expire' : 'too_little_to_go_on') }}</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <x-slot:pager><x-sc.pager :paginator="$lines" /></x-slot:pager>
            @endif
        </x-k.data-view>
        <p class="k-note">{{ translate('what_a_supplier_already_sends_you_is_not_known_here_so_take_it_off_yourself') }}</p>
    </div>
@endsection
