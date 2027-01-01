@php use App\Models\CarrierGood; @endphp
@extends('layouts.admin.app')

@section('title', $here->carrier->label() . ' · ' . translate('its_products'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        @include('admin-views.fulfillment.desk._head', ['open' => 'goods'])

        <x-k.pane :title="translate('our_products_beside_its_list')" :note="$desk->goods_listed_at ? dateForItsReaders($desk->goods_listed_at, 'j M Y H:i') : translate('its_list_was_not_read_yet')">
            <x-slot:beside>
                @if ($desk->matches_goods)
                    <form method="POST" action="{{ $here->url('goods.read') }}">@csrf<button class="k-btn k-btn--primary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('read_its_list_and_match') }}</button></form>
                @endif
            </x-slot:beside>
            <p class="k-note">{{ translate('only_an_equal_sku_is_matched_by_itself_a_like_name_never') }}</p>
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach (['free', CarrierGood::SUGGESTED, CarrierGood::MATCHED, CarrierGood::ASKED] as $state)
                    <a href="{{ $here->url('goods', ['show' => $state]) }}" @if ($show === $state) aria-current="page" @endif>{{ translate('carrier_good_' . $state) }} <span class="k-num">{{ number_format($counts[$state] ?? 0) }}</span></a>
                @endforeach
            </nav>

            @if ($rows->isEmpty())
                <x-k.empty scene="rings_link" :title="translate('nothing_waits_here')" :text="$desk->matches_goods ? null : translate('matching_is_switched_off_for_this_account')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('sku_at_the_carrier') }}</th><th>{{ translate('barcode') }}</th><th>{{ translate($show === 'free' ? 'name_at_the_carrier' : 'our_product') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td><bdi class="k-num" dir="ltr">{{ $row->sku }}</bdi></td>
                                    <td><bdi class="k-num" dir="ltr">{{ $row->barcode ?? '—' }}</bdi></td>
                                    <td class="k-cell--grows">
                                        @if ($show === 'free')
                                            <bdi>{{ $row->name ?? '—' }}</bdi>
                                        @else
                                            <bdi>{{ $names[$row->product_id] ?? '—' }}</bdi> @if ($row->variant_key !== '')<bdi class="k-note">{{ $row->variant_key }}</bdi>@endif
                                            @if ($row->answer)<p class="k-note"><bdi>{{ $row->answer }}</bdi></p>@endif
                                        @endif
                                    </td>
                                    <td class="k-table__num">
                                        @if (!$desk->matches_goods)
                                        @elseif ($show === 'free')
                                            <form method="POST" action="{{ $here->url('goods.approve') }}" class="k-row">@csrf
                                                <input type="hidden" name="sku" value="{{ $row->sku }}">
                                                <input class="form-control" name="thing" dir="ltr" maxlength="190" placeholder="{{ translate('sku_in_our_shop') }}" aria-label="{{ translate('sku_in_our_shop') }}" required>
                                                <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('match') }}</button>
                                            </form>
                                        @else
                                            <div class="k-row">
                                                @if ($show === CarrierGood::SUGGESTED)
                                                    <form method="POST" action="{{ $here->url('goods.approve') }}">@csrf<input type="hidden" name="sku" value="{{ $row->sku }}"><input type="hidden" name="thing" value="{{ $row->product_id . '|' . $row->variant_key }}"><button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('they_are_the_same') }}</button></form>
                                                @endif
                                                @if ($show !== CarrierGood::ASKED)
                                                    <form method="POST" action="{{ $here->url('goods.refuse', ['good' => $row->id]) }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('they_are_not_the_same') }}</button></form>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $rows->links() }}
            @endif
            @error('thing')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
        </x-k.pane>

        @if ($desk->makes_goods)
            <x-k.pane :title="translate('make_a_product_there')" :note="translate('only_what_its_list_does_not_have')">
                <form method="POST" action="{{ $here->url('goods.make') }}" class="k-sheet">@csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('sku_in_our_shop')" for="k-make-thing" required><input class="form-control" id="k-make-thing" name="thing" dir="ltr" maxlength="190" required></x-k.field>
                        <x-k.field :label="translate('price_the_carrier_is_told')" for="k-make-price" :error="$errors->first('price')" required><input class="form-control" id="k-make-price" name="price" type="number" step="0.001" min="0" dir="ltr" required></x-k.field>
                        <x-k.field :label="translate('tax_the_carrier_is_told')" for="k-make-tax" :error="$errors->first('tax')" required><input class="form-control" id="k-make-tax" name="tax" type="number" step="0.001" min="0" dir="ltr" required></x-k.field>
                    </div>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('make_it_there') }}</button>
                </form>
            </x-k.pane>
            <x-k.pane :title="translate('boxes_parcels_leave_in')">
                @if ($boxes->isNotEmpty())
                    <x-k.facts lines :items="$boxes->map(static fn ($box): array => [$box->name . ' · ' . translate($box->state->labelKey()), number_format($box->length_cm, 1) . ' × ' . number_format($box->width_cm, 1) . ' × ' . number_format($box->height_cm, 1)])->all()" />
                @endif
                <form method="POST" action="{{ $here->url('goods.box') }}" class="k-sheet">@csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('name')" for="k-box-name" required><input class="form-control" id="k-box-name" name="name" maxlength="100" required></x-k.field>
                        @foreach (['length' => 'length_cm', 'width' => 'width_cm', 'height' => 'height_cm'] as $side => $word)
                            <x-k.field :label="translate($word)" for="k-box-{{ $side }}" :error="$errors->first($side)" required><input class="form-control" id="k-box-{{ $side }}" name="{{ $side }}" type="number" step="0.01" min="0.01" dir="ltr" required></x-k.field>
                        @endforeach
                    </div>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('make_this_box_there') }}</button>
                </form>
            </x-k.pane>
        @endif

        @if ($desk->matches_goods)
            <x-k.pane :title="translate('cartons_and_packs')" :note="translate('kept_here_and_not_told_to_the_carrier')">
                @if ($units->isNotEmpty())
                    <x-k.facts lines :items="$units->map(static fn ($unit): array => [$unit->name . ($unit->barcode ? ' · ' . $unit->barcode : ''), translate('pieces_in_it') . ': ' . number_format($unit->units)])->all()" />
                @endif
                <form method="POST" action="{{ $here->url('goods.unit') }}" class="k-sheet">@csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('sku_in_our_shop')" for="k-unit-thing" required><input class="form-control" id="k-unit-thing" name="thing" dir="ltr" maxlength="190" required></x-k.field>
                        <x-k.field :label="translate('name')" for="k-unit-name" required><input class="form-control" id="k-unit-name" name="name" maxlength="100" required></x-k.field>
                        <x-k.field :label="translate('pieces_in_it')" for="k-unit-units" :error="$errors->first('units')" required><input class="form-control" id="k-unit-units" name="units" type="number" min="2" dir="ltr" required></x-k.field>
                        <x-k.field :label="translate('barcode')" for="k-unit-barcode" :error="$errors->first('barcode')"><input class="form-control" id="k-unit-barcode" name="barcode" maxlength="100" dir="ltr"></x-k.field>
                        @foreach (['weight_kg', 'length_cm', 'width_cm', 'height_cm'] as $side)
                            <x-k.field :label="translate($side)" for="k-unit-{{ $side }}" :error="$errors->first($side)"><input class="form-control" id="k-unit-{{ $side }}" name="{{ $side }}" type="number" step="0.001" min="0.001" dir="ltr"></x-k.field>
                        @endforeach
                    </div>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                </form>
            </x-k.pane>
        @endif
    </div>
@endsection
