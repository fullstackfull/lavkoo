@php
    use App\Models\EntrustedGood;
    use App\Models\EntrustedPickup;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $market = MarketOfAnAccount::of($standing);
    $may = static fn (LogisticsRight $right): bool => app(LogisticsRights::class)->may(right: $right, country: $market);
    $mayChange = $may(LogisticsRight::Accounts);
    $mayBook = $may(LogisticsRight::Book);
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.kept.' . $step, [...$at, ...$more]);
    $when = static fn (mixed $moment): string => $moment ? dateForItsReaders(date: $moment, format: 'j M Y H:i') : translate('not_read_yet');
    $tones = [EntrustedPickup::ASKED => 'warning', EntrustedPickup::MADE => 'success', EntrustedPickup::REFUSED => 'danger', EntrustedPickup::CANCELLED => 'neutral'];
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'kept'])

        <section class="k-pane k-night k-stage k-kept">
            <header><h2>{{ translate('what_it_told_us') }}</h2><p>{{ translate('it_is_asked_only_when_you_press_a_button') }}</p></header>
            <ul>
                @foreach ($places as $one)
                    <li>
                        <h3>{{ translate('its_places') }}@if (count($places) > 1) <small>{{ translate('entrusted_service_' . $one['service']->value) }}</small>@endif</h3>
                        <b class="k-num">{{ number_format($one['listed']) }}</b>
                        <p>{{ $when($one['at']) }}@if ($one['missing'] > 0)<br>{{ translate('no_longer_in_its_list') }}: <span class="k-num">{{ number_format($one['missing']) }}</span>@endif</p>
                        @if ($placesComeInAFile && $mayChange)
                            <form method="POST" action="{{ $to('places') }}" enctype="multipart/form-data">@csrf
                                <input type="hidden" name="for" value="{{ $one['service']->value }}">
                                <x-k.field :label="translate('file_of_the_company')" for="k-list" :error="$errors->first('list')" :hint="translate('the_account_manager_of_the_company_sends_it')"><input class="form-control" type="file" id="k-list" name="list" data-picture="places_a_company_sends" accept=".csv" required><x-media-guide for="places_a_company_sends" /></x-k.field>
                                <x-k.button size="sm" type="submit">{{ translate('read_the_file') }}</x-k.button>
                            </form>
                        @elseif ($one['waits'])
                            <p class="k-kept__why">{{ $one['waits'] }}</p>
                        @elseif ($mayChange)
                            <form method="POST" action="{{ $to('places') }}">@csrf<input type="hidden" name="for" value="{{ $one['service']->value }}"><x-k.button size="sm" icon="refresh" type="submit">{{ translate('read_them_again') }}</x-k.button></form>
                        @endif
                    </li>
                @endforeach
                @if ($keepsGoods)
                    <li>
                        <h3>{{ translate('products_matched') }}</h3>
                        <b class="k-num">{{ number_format($counts[EntrustedGood::AGREED] ?? 0) }}</b>
                        <p>{{ translate('matches_wait_for_you') }}: <span class="k-num">{{ number_format($counts[EntrustedGood::PROPOSED] ?? 0) }}</span></p>
                        @if ($goodsWait)<p class="k-kept__why">{{ $goodsWait }}</p>
                        @elseif ($mayChange)<form method="POST" action="{{ $to('goods') }}">@csrf<x-k.button size="sm" icon="refresh" type="submit">{{ translate('read_its_list_and_match') }}</x-k.button></form>@endif
                    </li>
                    <li>
                        <h3>{{ translate('products_it_counted') }}</h3>
                        <b class="k-num">{{ number_format($skusCounted) }}</b>
                        <p>{{ $when($stockReadAt) }}</p>
                        @if ($stockWaits)<p class="k-kept__why">{{ $stockWaits }}</p>
                        @elseif ($mayChange)<form method="POST" action="{{ $to('stock') }}">@csrf<x-k.button size="sm" icon="refresh" type="submit">{{ translate('read_the_stock') }}</x-k.button></form>@endif
                    </li>
                @endif
            </ul>
        </section>

        @if ($keepsGoods)
            <x-k.pane :title="translate('our_products_beside_its_list')" :note="translate('only_an_equal_sku_is_matched_by_itself_a_like_name_never')">
                <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                    @foreach (['proposed' => 'matches_to_check', 'agreed' => 'products_matched', 'refused' => 'they_are_not_the_same'] as $state => $word)
                        <a href="{{ route('admin.fulfillment-providers.who-ships.kept', [...$at, 'show' => $state]) }}" @if ($show === $state) aria-current="page" @endif>{{ translate($word) }} <span class="k-num">{{ number_format($counts[$state] ?? 0) }}</span></a>
                    @endforeach
                </nav>
                @if ($goods->isEmpty())
                    <x-k.empty scene="rings_link" :title="translate('nothing_waits_here')" />
                @else
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead><tr><th>{{ translate('our_product') }}</th><th>{{ translate('sku_at_the_carrier') }}</th><th class="k-table__num">{{ translate('available') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($goods as $good)
                                    @php $stands = $stock[$good->company_sku] ?? collect(); @endphp
                                    <tr>
                                        <td class="k-cell--grows"><bdi>{{ $names[$good->product_id] ?? '—' }}</bdi> @if ($good->variant_key !== '')<bdi class="k-note">{{ $good->variant_key }}</bdi>@endif @if ($good->company_title)<p class="k-note">{{ translate('name_at_the_carrier') }}: <bdi>{{ $good->company_title }}</bdi></p>@endif</td>
                                        <td><bdi class="k-num" dir="ltr">{{ $good->company_sku }}</bdi></td>
                                        <td class="k-table__num">
                                            @forelse ($stands as $one)<div><span class="k-num">{{ $one->available === null ? '—' : number_format($one->available) }}</span> @if ($one->warehouse_code !== '')<bdi class="k-note" dir="ltr">{{ $one->warehouse_code }}</bdi>@endif</div>@empty—@endforelse
                                        </td>
                                        <td class="k-table__num">
                                            @if ($mayChange)
                                                <form method="POST" action="{{ $to('goods.decide', [$good->id]) }}" class="k-row">@csrf
                                                    @if ($show !== EntrustedGood::AGREED)<button class="k-btn k-btn--primary k-btn--sm" type="submit" name="same" value="1">{{ translate('they_are_the_same') }}</button>@endif
                                                    @if ($show !== EntrustedGood::REFUSED)<button class="k-btn k-btn--ghost k-btn--sm" type="submit" name="same" value="0">{{ translate('they_are_not_the_same') }}</button>@endif
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $goods->links() }}
                @endif
            </x-k.pane>

            @if ($mayChange)
                <div class="k-kept__two">
                    <x-k.pane :title="translate('match_a_product_by_hand')" :note="translate('where_the_codes_differ')">
                        <form method="POST" action="{{ $to('goods.pair') }}" class="k-sheet">@csrf
                            <div class="k-fields">
                                <x-k.field :label="translate('sku_in_our_shop')" for="k-thing" :error="$errors->first('thing')" required><input class="form-control" id="k-thing" name="thing" dir="ltr" maxlength="190" value="{{ old('thing') }}" required></x-k.field>
                                <x-k.field :label="translate('sku_at_the_carrier')" for="k-its-sku" :error="$errors->first('its_sku')" required><input class="form-control" id="k-its-sku" name="its_sku" dir="ltr" maxlength="190" value="{{ old('its_sku') }}" required></x-k.field>
                            </div>
                            <x-k.button variant="primary" type="submit">{{ translate('match') }}</x-k.button>
                        </form>
                    </x-k.pane>
                    <x-k.pane :title="translate('make_a_product_there')" :note="translate('it_gets_a_name_there_and_no_stock')">
                        @if ($makingWaits)
                            <p>{{ $makingWaits }}</p>
                        @else
                            <form method="POST" action="{{ $to('goods.make') }}" class="k-sheet">@csrf
                                <div class="k-fields"><x-k.field class="is-whole" :label="translate('sku_in_our_shop')" for="k-new-thing" :error="$errors->first('new_thing')" required><input class="form-control" id="k-new-thing" name="new_thing" dir="ltr" maxlength="190" value="{{ old('new_thing') }}" required></x-k.field></div>
                                <x-k.button variant="primary" type="submit">{{ translate('make_it_there') }}</x-k.button>
                            </form>
                        @endif
                    </x-k.pane>
                </div>
            @endif
        @endif

        @if ($courier)
            <x-k.pane :title="translate('the_courier_comes')" :note="translate('once_for_a_place_and_a_day')">
                @if ($courier['waits'])
                    <p>{{ $courier['waits'] }}</p>
                @elseif ($courier['waiting']->isEmpty())
                    <p class="k-note">{{ translate('entrusted_nothing_waits_there') }}</p>
                @elseif ($mayBook)
                    <form method="POST" action="{{ $to('courier') }}" class="k-sheet">@csrf
                        <div class="k-fields">
                            <x-k.field :label="translate('where_the_courier_comes')" for="k-leaves-from" :error="$errors->first('leaves_from')" required>
                                <select class="form-select" id="k-leaves-from" name="leaves_from" required>@foreach ($courier['waiting'] as $place => $many)<option value="{{ $place }}" @selected(old('leaves_from') === (string) $place)>{{ $courier['names'][$place] ?? $place }} ({{ translate('parcels_that_wait') }}: {{ number_format($many) }})</option>@endforeach</select>
                            </x-k.field>
                            <x-k.field :label="translate('the_day')" for="k-day" :error="$errors->first('day')" :hint="translate('bosta_does_not_come_on_friday')" required><input class="form-control" type="date" id="k-day" name="day" min="{{ now()->toDateString() }}" value="{{ old('day') }}" required></x-k.field>
                            <x-k.field :label="translate('who_hands_them_over')" for="k-contact" :error="$errors->first('contact')" required><input class="form-control" id="k-contact" name="contact" maxlength="100" value="{{ old('contact') }}" required></x-k.field>
                            <x-k.field :label="translate('phone')" for="k-phone" :error="$errors->first('phone')" required><input class="form-control" type="tel" id="k-phone" name="phone" dir="ltr" maxlength="30" value="{{ old('phone') }}" required></x-k.field>
                        </div>
                        <x-k.button variant="primary" type="submit">{{ translate('ask_the_courier_to_come') }}</x-k.button>
                    </form>
                @endif
                @if ($mayBook && !$courier['placesWait'])
                    <form method="POST" action="{{ $to('pickup-places') }}" class="k-kept__names">@csrf<x-k.button variant="ghost" size="sm" icon="refresh" type="submit">{{ translate('read_the_names_of_its_pickup_places') }}</x-k.button></form>
                @endif
                @if ($courier['visits']->isNotEmpty())
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead><tr><th>{{ translate('the_day') }}</th><th>{{ translate('where_the_courier_comes') }}</th><th class="k-table__num">{{ translate('parcels_in_the_visit') }}</th><th>{{ translate('status') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($courier['visits'] as $visit)
                                    <tr>
                                        <td>{{ dateForItsReaders(date: $visit->wanted_on, format: 'l j M') }}</td>
                                        <td class="k-cell--grows"><bdi>{{ $courier['names'][$visit->leaves_from] ?? $visit->leaves_from }}</bdi>@if ($visit->last_error)<p class="k-note"><bdi>{{ $visit->last_error }}</bdi></p>@endif</td>
                                        <td class="k-table__num"><span class="k-num">{{ number_format($visit->parcels) }}</span></td>
                                        <td><x-k.badge :tone="$tones[$visit->state]">{{ translate('pickup_state_' . $visit->state) }}</x-k.badge></td>
                                        <td class="k-table__num">
                                            <div class="k-row">
                                                @if ($mayBook && in_array($visit->state, [EntrustedPickup::ASKED, EntrustedPickup::MADE], true))<form method="POST" action="{{ $to('courier.look', [$visit->id]) }}">@csrf<x-k.button variant="ghost" size="sm" type="submit">{{ translate('ask_how_it_stands') }}</x-k.button></form>@endif
                                                @if ($visit->state === EntrustedPickup::MADE && !$courier['cancellingWaits'] && $may(LogisticsRight::Cancel))<form method="POST" action="{{ $to('courier.call-off', [$visit->id]) }}">@csrf<x-k.button variant="ghost" size="sm" type="submit">{{ translate('call_it_off') }}</x-k.button></form>@endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-k.pane>
        @endif
        @include('admin-views.fulfillment.who-ships._statements')
    </div>
@endsection
