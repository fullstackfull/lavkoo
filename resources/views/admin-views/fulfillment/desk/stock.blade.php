@php
    use App\Enums\Fulfillment\OwnerOfTheCount;
    use App\Models\CarrierGoodsSent;
    $known = static fn (?int $units): string => $units === null ? translate('not_known') : number_format($units);
@endphp
@extends('layouts.admin.app')

@section('title', sideBySide([$here->carrier->label(), translate('its_stock')]))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        @include('admin-views.fulfillment.desk._head', ['open' => 'stock'])
        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif

        @if ($place === null)
            <x-k.empty scene="rings" :title="translate('no_place_of_this_account_holds_goods')" :text="translate('it_only_sends_your_parcels_and_your_own_stock_stays_as_it_is')">
                <x-slot:action><x-k.button :href="$here->url('places')">{{ translate('its_places') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            @if ($places->count() > 1)
                <nav class="k-segments" data-k-segments aria-label="{{ translate('place') }}">
                    @foreach ($places as $other)<a href="{{ $here->url('stock', ['place' => $other->id]) }}" @if ($other->is($place)) aria-current="page" @endif><bdi>{{ $other->name }}</bdi></a>@endforeach
                </nav>
            @endif

            @if ($unknown->isNotEmpty())
                <x-k.pane :title="translate('counts_told_that_got_no_answer')" :note="translate('they_are_not_told_again_by_themselves')">
                    @foreach ($unknown as $write)
                        <div class="k-row">
                            <bdi class="k-num" dir="ltr">{{ $write->sku }}</bdi> <b class="k-num">{{ number_format($write->units) }}</b> <span class="k-note">{{ dateForItsReaders($write->sent_at, 'j M Y H:i') }}</span>
                            @foreach ([1 => 'it_was_changed_there', 0 => 'it_was_not_changed_there'] as $wasDone => $word)
                                <form method="POST" action="{{ $here->url('stock.settle', ['place' => $place->id, 'write' => $write->id]) }}">@csrf<input type="hidden" name="was_done" value="{{ $wasDone }}"><button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate($word) }}</button></form>
                            @endforeach
                        </div>
                    @endforeach
                </x-k.pane>
            @endif

            <x-k.pane :title="$place->name" :note="translate($place->pattern->labelKey())">
                <x-slot:beside>
                    @if ($desk->reads_stock)
                        <form method="POST" action="{{ $here->url('stock.read', ['place' => $place->id]) }}">@csrf<button class="k-btn k-btn--primary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('read_its_stock') }}</button></form>
                        <form method="POST" action="{{ $here->url('stock.compare') }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('compare_with_the_whole_account') }}</button></form>
                    @endif
                </x-slot:beside>
                @if ($place->pattern->needsAContract())<x-k.facts :items="[[translate('goods_belong_to'), $desk->decided('goods_belong_to')]]" />@endif
                @if ($goods->isEmpty())
                    <x-k.empty scene="rings_link" :title="translate('no_product_is_matched_yet')"><x-slot:action><x-k.button :href="$here->url('goods')">{{ translate('its_products') }}</x-k.button></x-slot:action></x-k.empty>
                @else
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead>
                                <tr>
                                    <th>{{ translate('product') }}</th>
                                    <th class="k-table__num">{{ translate('really_free') }}</th>
                                    <th class="k-table__num">{{ translate('on_hand') }}</th>
                                    <th class="k-table__num">{{ translate('promised_to_orders') }}</th>
                                    <th class="k-table__num">{{ translate('came_back_and_not_looked_at') }}</th>
                                    <th class="k-table__num">{{ translate('not_fit_to_sell') }}</th>
                                    <th class="k-table__num">{{ translate('on_its_way_there') }}</th>
                                    <th class="k-table__num">{{ translate('forecast_of_the_carrier') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($goods as $good)
                                    @php
                                        ['is' => $is, 'owner' => $owner] = $standing[$good->id];
                                        $told = $readings[$good->sku] ?? collect();
                                        $there = $told->firstWhere('place_code', $place->place_code);
                                        $nowhere = $told->firstWhere('place_code', '');
                                    @endphp
                                    <tr>
                                        <td class="k-cell--grows">
                                            <bdi>{{ $names[$good->product_id] ?? '—' }}</bdi> @if ($good->variant_key !== '')<bdi class="k-note">{{ $good->variant_key }}</bdi>@endif
                                            <p class="k-note"><bdi class="k-num" dir="ltr">{{ $good->sku }}</bdi></p>
                                            <p class="k-note">{{ sideBySide([translate($owner->labelKey()), $is->readAt ? dateForItsReaders($is->readAt, 'j M H:i') : null]) }}
                                                @if ($is->readAt && $is->isOld) <x-k.badge tone="warning">{{ translate('an_old_figure') }}</x-k.badge>@endif
                                            </p>
                                            @if ($owner === OwnerOfTheCount::Shop && $there && $there->on_hand !== $is->onHand)<p class="k-note">{{ translate('the_carrier_says') }}: <b class="k-num">{{ $known($there->on_hand) }}</b></p>@endif
                                            @if ($nowhere && $nowhere->on_hand)<p class="k-note">{{ translate('the_carrier_names_no_place_for') }}: <b class="k-num" dir="ltr">{{ number_format($nowhere->on_hand) }}</b></p>@endif
                                        </td>
                                        <td class="k-table__num"><b class="k-num">{{ $known($is->free) }}</b></td>
                                        <td class="k-table__num"><span class="k-num">{{ $known($is->onHand) }}</span></td>
                                        <td class="k-table__num"><span class="k-num">{{ number_format($is->reserved) }}</span></td>
                                        <td class="k-table__num"><span class="k-num">{{ number_format($is->waitingForALook) }}</span></td>
                                        <td class="k-table__num"><span class="k-num">{{ number_format($is->unfit) }}</span></td>
                                        <td class="k-table__num"><span class="k-num">{{ number_format($is->comingIn) }}</span></td>
                                        <td class="k-table__num"><span class="k-num" dir="ltr">{{ $known($is->forecasted ?? $there?->forecasted) }}</span></td>
                                        <td class="k-table__num">
                                            @if ($desk->writes_stock && $owner === OwnerOfTheCount::Shop)
                                                <form method="POST" action="{{ $here->url('stock.tell', ['place' => $place->id]) }}" class="k-row">@csrf
                                                    <input type="hidden" name="thing" value="{{ $good->product_id . '|' . $good->variant_key }}">
                                                    <input class="form-control" type="number" name="units" min="0" dir="ltr" aria-label="{{ translate('the_count_of_this_place') }}" placeholder="{{ translate('the_count_of_this_place') }}" required>
                                                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('tell_the_carrier') }}</button>
                                                </form>
                                            @endif
                                            @if ($is->unfit > 0)
                                                <form method="POST" action="{{ $here->url('stock.unfit-left', ['place' => $place->id]) }}">@csrf<input type="hidden" name="thing" value="{{ $good->product_id . '|' . $good->variant_key }}"><button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('the_unfit_units_were_taken_out') }}</button></form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $goods->links() }}
                @endif
                @if ($compared !== null)
                    <h3 class="k-title">{{ translate('the_whole_account_beside_its_places') }}</h3>
                    @if ($compared === [])
                        <p class="k-note">{{ translate('they_say_the_same') }}</p>
                    @else
                        <x-k.facts lines :items="array_map(static fn (array $row): array => [$row['sku'], sideBySide([translate('in_places') . ' ' . number_format($row['in_places']), translate('whole_account') . ' ' . $known($row['everywhere'])])], $compared)" />
                    @endif
                @endif
            </x-k.pane>

            @if ($desk->reads_stock || $desk->writes_stock)
                <x-k.pane :title="translate('send_a_parcel_from_here')" :note="translate('its_units_are_promised_once_and_only_when_all_are_free')">
                    <form method="POST" action="{{ $here->url('stock.promise', ['place' => $place->id]) }}" class="k-row">@csrf
                        <input class="form-control" name="parcel" maxlength="40" dir="ltr" placeholder="{{ translate('number_of_the_parcel') }}" aria-label="{{ translate('number_of_the_parcel') }}" required>
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('promise_its_units') }}</button>
                    </form>
                </x-k.pane>
            @endif

            @if ($desk->sends_goods_in)
                <x-k.pane :title="translate('goods_on_their_way')" :note="translate('asking_for_it_does_not_say_that_anything_arrived')">
                    @foreach ($sendings as $sending)
                        <form method="POST" action="{{ $here->url('stock.arrived', ['place' => $place->id, 'sending' => $sending->id]) }}" class="k-sheet">@csrf
                            <p><bdi class="k-num" dir="ltr">{{ $sending->reference }}</bdi> <x-k.badge>{{ translate($sending->direction === CarrierGoodsSent::IN ? 'going_in' : 'going_out') }}</x-k.badge> <x-k.badge tone="info">{{ translate($sending->state->labelKey()) }}</x-k.badge> @if ($sending->expected_on)<span class="k-note">{{ dateForItsReaders($sending->expected_on, 'j M Y') }}</span>@endif @if ($sending->answer)<bdi class="k-note">{{ $sending->answer }}</bdi>@endif</p>
                            @foreach ($sending->lines as $line)
                                <div class="k-fields">
                                    <x-k.field :label="sideBySide([$line->sku, number_format($line->units)])" for="k-arrived-{{ $line->id }}" :hint="translate('units_that_arrived')" required><input class="form-control" type="number" min="0" dir="ltr" id="k-arrived-{{ $line->id }}" name="counted[{{ $line->id }}][arrived]" required></x-k.field>
                                    <x-k.field :label="translate('of_them_unfit')" for="k-unfit-{{ $line->id }}" required><input class="form-control" type="number" min="0" value="0" dir="ltr" id="k-unfit-{{ $line->id }}" name="counted[{{ $line->id }}][unfit]" required></x-k.field>
                                    <x-k.field :label="translate('batch_number')" for="k-batch-{{ $line->id }}"><input class="form-control" dir="ltr" maxlength="100" id="k-batch-{{ $line->id }}" name="counted[{{ $line->id }}][batch_number]" value="{{ $line->batch_number }}"></x-k.field>
                                    <x-k.field :label="translate('expiry_date')" for="k-expiry-{{ $line->id }}"><input class="form-control" type="date" id="k-expiry-{{ $line->id }}" name="counted[{{ $line->id }}][expiry_date]" value="{{ $line->expiry_date?->format('Y-m-d') }}"></x-k.field>
                                </div>
                            @endforeach
                            <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('this_is_what_was_counted') }}</button>
                        </form>
                    @endforeach
                    <form method="POST" action="{{ $here->url('stock.send', ['place' => $place->id]) }}" class="k-sheet">@csrf
                        <input type="hidden" name="form" value="{{ $form }}">
                        <div class="k-fields">
                            <x-k.field :label="translate('direction')" for="k-send-direction"><select class="form-select" id="k-send-direction" name="direction"><option value="in">{{ translate('going_in') }}</option><option value="out">{{ translate('going_out') }}</option></select></x-k.field>
                            <x-k.field :label="translate('waybill_number')" for="k-send-waybill"><input class="form-control" id="k-send-waybill" name="waybill" maxlength="100" dir="ltr"></x-k.field>
                            <x-k.field :label="translate('expected_day')" for="k-send-day"><input class="form-control" type="date" id="k-send-day" name="day"></x-k.field>
                            @foreach (range(0, 2) as $line)
                                <x-k.field :label="translate('sku_in_our_shop')" for="k-send-thing-{{ $line }}"><input class="form-control" id="k-send-thing-{{ $line }}" name="lines[{{ $line }}][thing]" maxlength="190" dir="ltr" @required($line === 0)></x-k.field>
                                <x-k.field :label="translate('units')" for="k-send-units-{{ $line }}"><input class="form-control" type="number" min="1" id="k-send-units-{{ $line }}" name="lines[{{ $line }}][units]" dir="ltr" @required($line === 0)></x-k.field>
                            @endforeach
                        </div>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('ask_the_warehouse_to_expect_it') }}</button>
                    </form>
                    @if ($batches->isNotEmpty())
                        <h3 class="k-title">{{ translate('batches_counted_in_the_first_to_expire_on_top') }}</h3>
                        <p class="k-note">{{ translate('the_carrier_is_not_told_which_batch_to_send_first') }}</p>
                        <x-k.facts lines :items="$batches->map(static fn ($line): array => [sideBySide([$line->sku, $line->batch_number]), sideBySide([$line->expiry_date ? dateForItsReaders($line->expiry_date, 'j M Y') : null, number_format($line->units_arrived - $line->units_unfit)])])->all()" />
                    @endif
                </x-k.pane>
            @endif

            @if ($desk->packs)
                <x-k.pane :title="translate('orders_to_pack_there')">
                    <x-slot:beside><form method="POST" action="{{ $here->url('stock.waiting', ['place' => $place->id]) }}">@csrf<button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('ask_what_waits') }}</button></form></x-slot:beside>
                    @if ($toPack === [])<p class="k-note">{{ translate('nothing_waits_here') }}</p>@endif
                    @foreach ($toPack ?? [] as $order)
                        <form method="POST" action="{{ $here->url('stock.packed', ['place' => $place->id]) }}" class="k-row">@csrf
                            <input type="hidden" name="order" value="{{ $order['order'] }}">
                            <b><bdi class="k-num" dir="ltr">{{ $order['order'] }}</bdi></b>
                            <span class="k-note">@foreach ($order['lines'] as $line)<bdi>{{ $line['name'] ?? $line['sku'] }}</bdi> × <span class="k-num">{{ number_format($line['units']) }}</span> @endforeach</span>
                            <button class="k-btn k-btn--ghost k-btn--sm" type="submit" name="step" value="picked">{{ translate('it_is_picked') }}</button>
                            <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="step" value="packed">{{ translate('it_is_packed') }}</button>
                        </form>
                    @endforeach
                </x-k.pane>
            @endif
        @endif

        @if ($desk->offers_pickup)
            <x-k.pane :title="translate('branches_that_have_a_product')">
                <form method="POST" action="{{ $here->url('stock.branches') }}" class="k-row">@csrf
                    <input class="form-control" name="city" maxlength="120" placeholder="{{ translate('city') }}" aria-label="{{ translate('city') }}" required>
                    <input class="form-control" name="sku" maxlength="150" dir="ltr" placeholder="{{ translate('sku_at_the_carrier') }}" aria-label="{{ translate('sku_at_the_carrier') }}" required>
                    <input class="form-control" name="units" type="number" min="1" value="1" dir="ltr" aria-label="{{ translate('units') }}" required>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('ask') }}</button>
                </form>
                @if ($branches !== null)<p>{{ $branches === [] ? translate('no_branch_of_yours_has_it_there') : sideBySide($branches) }}</p>@endif
            </x-k.pane>
        @endif
    </div>
@endsection
