@php
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;
    use App\Services\Fulfillment\Centre\NameOfACountry;

    $mayChange = app(LogisticsRights::class)->may(right: LogisticsRight::Accounts, country: MarketOfAnAccount::of($standing));
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.goods' . $step, [...$at, ...$more]);
    $shop = $config->shopItSellsIn();
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'goods'])

        <section class="k-pane k-night k-stage k-kept">
            <header><h2>{{ translate('the_goods_it_supplies') }}</h2><p>@if ($shop === null){{ translate('it_sells_in_no_shop_yet_so_nothing_is_taken_in') }}@else{{ translate('they_come_into_the_shop_of') }} {{ NameOfACountry::of($shop) }}@endif</p></header>
            <ul>
                <li>
                    <h3>{{ translate('in_its_list') }}</h3>
                    <b class="k-num">{{ number_format($counts->sum()) }}</b>
                    @if (!$config->bool('product_sync_enabled'))<p class="k-kept__why">{{ translate('reading_its_list_is_switched_off') }}</p>
                    @elseif ($mayChange)<form method="POST" action="{{ $to('.read', ['products']) }}">@csrf<x-k.button size="sm" icon="refresh" type="submit">{{ translate('read_its_list') }}</x-k.button></form>@endif
                </li>
                <li>
                    <h3>{{ translate('taken_into_the_shop') }}</h3>
                    <b class="k-num">{{ number_format($counts['imported'] ?? 0) }}</b>
                    <p>{{ translate('wait_to_be_taken') }}: <span class="k-num">{{ number_format($counts['new'] ?? 0) }}</span></p>
                    @if (!$catalogMapVerified)<p class="k-kept__why">{{ translate('its_answer_was_not_checked_yet') }}</p>
                    @elseif (!$config->bool('import_enabled') || $shop === null)<p class="k-kept__why">{{ translate('taking_goods_in_is_switched_off') }}</p>
                    @elseif ($mayChange)<form method="POST" action="{{ $to('.take-all') }}">@csrf<x-k.button size="sm" icon="download" type="submit">{{ translate('import_all_pending') }}</x-k.button></form>@endif
                </li>
                <li>
                    <h3>{{ translate('need_you') }}</h3>
                    <b class="k-num">{{ number_format(($counts['needs_review'] ?? 0) + ($counts['error'] ?? 0)) }}</b>
                    @if (!$config->bool('inventory_sync_enabled'))<p class="k-kept__why">{{ translate('following_its_stock_is_switched_off') }}</p>
                    @elseif ($mayChange)<form method="POST" action="{{ $to('.read', ['inventory']) }}">@csrf<x-k.button size="sm" icon="refresh" type="submit">{{ translate('read_the_stock') }}</x-k.button></form>@endif
                </li>
            </ul>
            <a class="k-link" href="{{ $to('.ways') }}">{{ translate('how_they_come_into_the_shop') }}</a>
        </section>

        @include('admin-views.fulfillment.partials._supplied-products', [
            'listAt' => static fn (array $with): string => $to('', $with),
            'takeAt' => static fn (int $item): string => $to('.take', [$item]),
            'mayTake' => $mayChange,
        ])
    </div>
@endsection
