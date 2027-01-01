@extends('layouts.admin.app')

@use('App\Enums\Odoo\KeptBy')
@use('App\Enums\Odoo\StockSharing')
@use('App\Enums\Odoo\WhenOdooIsSilent')

@section('title', $location->name)

@php
    $isOpen = $place->isOpen();
    $owners = [
        'balance_owner' => 'who_counts_the_units',
        'hold_owner' => 'who_keeps_units_for_a_paying_customer',
        'shipping_owner' => 'who_sends_the_goods',
        'receiving_owner' => 'who_receives_goods_that_come_back',
    ];
    $ownerWords = [KeptBy::Undecided->value => 'not_decided', KeptBy::Shop->value => 'the_store', KeptBy::Odoo->value => 'odoo'];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$location->name" :subtitle="$isOpen ? translate('odoo_counts_this_shelf') : translate('the_store_counts_this_shelf')" :back="route('admin.odoo.stock-and-orders.shelves')" :back-label="translate('shelves')" />

        @if ($scopes->isEmpty())
            <x-k.empty scene="rings_apart" :title="translate('no_connection_with_odoo_yet')" :text="translate('no_connection_with_odoo_yet_help')" />
        @elseif ($isOpen)
            <section class="k-pane k-night k-stage k-wire" aria-labelledby="shelf-owners">
                <h2 class="k-title" id="shelf-owners">{{ translate('one_owner_for_each_step') }}</h2>
                <x-k.facts :items="collect($owners)->map(fn (string $word, string $field): array => [translate($word), translate($ownerWords[$place->{$field}->value])])->values()->all()" />
                <x-k.facts :items="[
                    [translate('connection_with_odoo'), $scopes[$place->scope_id] ?? null],
                    [translate('opened_on'), dateForItsReaders($place->opened_at, 'j M Y, H:i')],
                    [translate('a_figure_is_used_for'), countOf(of: 'minute', count: $place->longest_age_minutes)],
                ]" />
                <div><button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#close-the-shelf">{{ translate('give_the_count_back') }}</button></div>
            </section>

            <x-k.data-view :title="translate('what_lies_on_the_shelf')" :count="$contents->total()" :searchable="false">
                @if ($contents->isEmpty())
                    <x-k.empty scene="parcel" :title="translate('nothing_heard_of_this_shelf_yet')" :text="translate('nothing_heard_of_this_shelf_yet_help')" />
                @else
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('product') }}</th><th class="k-table__num">{{ translate('free_to_sell') }}</th><th class="k-table__num">{{ translate('reserved') }}</th><th class="k-table__num">{{ translate('damaged_or_not_checked') }}</th><th>{{ translate('batches') }}</th><th>{{ translate('heard_at') }}</th></tr></thead>
                        <tbody>
                        @foreach ($contents as $row)
                            <tr>
                                <td class="k-cell--key"><bdi>{{ $row['name'] }}</bdi>@if ($row['variant'] !== '')<span class="k-table__under"><bdi>{{ $row['variant'] }}</bdi></span>@endif</td>
                                <td class="k-table__num k-num">{{ $row['available'] ?? '—' }}</td>
                                <td class="k-table__num k-num">{{ $row['reserved'] ?? '—' }}</td>
                                <td class="k-table__num k-num">{{ $row['unfit'] ?? '—' }}</td>
                                <td>
                                    @forelse ($row['lots'] as $lot)
                                        <div><bdi>{{ $lot['lot'] }}</bdi>: <span class="k-num">{{ $lot['units'] }}</span> @unless ($lot['is_fit'])<x-k.badge tone="warning">{{ translate('not_sold') }}</x-k.badge>@endunless @if ($lot['expires_on'])<span class="k-table__under">{{ translate('expires') }} {{ dateForItsReaders($lot['expires_on'], 'j M Y') }}</span>@endif</div>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                                <td>@if ($row['heard_at']){{ dateForItsReaders($row['heard_at'], 'j M, H:i') }}@else{{ translate('not_heard_yet') }}@endif @if ($row['is_old'])<x-k.badge tone="danger">{{ translate('too_old_and_not_sold') }}</x-k.badge>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                @if ($contents->hasPages())<x-slot:pager>{{ $contents->links() }}</x-slot:pager> @endif
            </x-k.data-view>

            <x-k.dialog id="close-the-shelf" :title="translate('give_the_count_back')" :of="$location->name" :lead="translate('give_the_count_back_help')">
                <form method="POST" action="{{ route('admin.odoo.stock-and-orders.shelf.close', $location->id) }}" class="k-row">
                    @csrf
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('the_store_counts_again') }}</button>
                </form>
            </x-k.dialog>
        @else
            @include('admin-views.odoo.stock-and-orders._scope', ['page' => route('admin.odoo.stock-and-orders.shelf', $location->id)])
            <form method="POST" action="{{ route('admin.odoo.stock-and-orders.shelf.save', $location->id) }}" class="k-sheet" id="shelf-form">
                @csrf
                <input type="hidden" name="scope_id" value="{{ $chosen }}">
                <x-k.part :title="translate('one_owner_for_each_step')" :lead="translate('one_owner_for_each_step_help')">
                    @foreach ($owners as $field => $word)
                        <x-k.line :label="translate($word)" :for="$field" required>
                            <select class="k-select" id="{{ $field }}" name="{{ $field }}">@foreach ($ownerWords as $owner => $name)<option value="{{ $owner }}" @selected(old($field, $place->{$field}?->value ?? KeptBy::Undecided->value) === $owner)>{{ translate($name) }}</option>@endforeach</select>
                            @error($field)<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                        </x-k.line>
                    @endforeach
                </x-k.part>

                <x-k.part :title="translate('the_shelf_in_odoo')" :lead="translate('the_shelf_in_odoo_help')">
                    <x-k.line :label="translate('place_of_the_goods_in_odoo')" for="remote_location_id" required>@include('admin-views.odoo.stock-and-orders._named', ['name' => 'remote_location_id', 'options' => $names['locations'], 'value' => $place->remote_location_id, 'isNeeded' => true])</x-k.line>
                    <x-k.line :label="translate('place_of_damaged_goods_in_odoo')" for="remote_unfit_location_id" :hint="translate('place_of_damaged_goods_in_odoo_help')">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'remote_unfit_location_id', 'options' => $names['locations'], 'value' => $place->remote_unfit_location_id])</x-k.line>
                    <x-k.line :label="translate('kind_of_delivery_in_odoo')" for="remote_delivery_type_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'remote_delivery_type_id', 'options' => $names['deliveries'], 'value' => $place->remote_delivery_type_id])</x-k.line>
                    <x-k.line :label="translate('kind_of_receipt_in_odoo')" for="remote_receipt_type_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'remote_receipt_type_id', 'options' => $names['receipts'], 'value' => $place->remote_receipt_type_id])</x-k.line>
                    <x-k.line :label="translate('place_of_customers_in_odoo')" for="remote_customer_location_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'remote_customer_location_id', 'options' => $names['customer_locations'], 'value' => $place->remote_customer_location_id])</x-k.line>
                </x-k.part>

                <x-k.part :title="translate('who_else_sells_these_units')" :lead="translate('who_else_sells_these_units_help')">
                    <x-k.line :label="translate('these_units_are_sold')" for="sharing">
                        <select class="k-select" id="sharing" name="sharing">
                            <option value="{{ StockSharing::OwnLocation->value }}">{{ translate('by_this_shop_alone') }}</option>
                            <option value="{{ StockSharing::CentralHold->value }}" @selected(old('sharing', $place->sharing?->value) === StockSharing::CentralHold->value)>{{ translate('by_other_shops_too') }}</option>
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('when_odoo_does_not_answer')" for="when_silent" :hint="translate('when_odoo_does_not_answer_help')">
                        <select class="k-select" id="when_silent" name="when_silent">
                            <option value="{{ WhenOdooIsSilent::Refuse->value }}">{{ translate('the_customer_waits') }}</option>
                            <option value="{{ WhenOdooIsSilent::SellDownToMargin->value }}" @selected(old('when_silent', $place->when_silent?->value) === WhenOdooIsSilent::SellDownToMargin->value)>{{ translate('sell_and_leave_some_units') }}</option>
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('units_to_leave')" for="silent_margin"><input class="k-input" type="number" min="0" id="silent_margin" name="silent_margin" value="{{ old('silent_margin', $place->silent_margin ?? 0) }}"></x-k.line>
                    <x-k.line :label="translate('longest_age_of_a_figure')" for="longest_age_minutes" :hint="translate('longest_age_of_a_figure_help')">
                        <div class="k-unit"><input class="k-input" type="number" min="1" id="longest_age_minutes" name="longest_age_minutes" value="{{ old('longest_age_minutes', $place->longest_age_minutes) }}"><x-k.counted class="k-unit__of" of="minute" field="longest_age_minutes" :count="(int) $place->longest_age_minutes" /></div>
                    </x-k.line>
                    <x-k.line :label="translate('days_left_before_expiry')" for="shelf_life_days" :hint="translate('days_left_before_expiry_help')">
                        <div class="k-unit"><input class="k-input" type="number" min="0" id="shelf_life_days" name="shelf_life_days" value="{{ old('shelf_life_days', $place->shelf_life_days ?? 0) }}"><x-k.counted class="k-unit__of" of="day" field="shelf_life_days" :count="(int) $place->shelf_life_days" /></div>
                    </x-k.line>
                </x-k.part>
                <x-k.save form="shelf-form"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></x-k.save>
            </form>

            @if ($place->exists)
                <x-k.pane :title="translate('let_odoo_count_this_shelf')">
                    <p>{{ translate('let_odoo_count_this_shelf_help') }}</p>
                    <button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#open-the-shelf">{{ translate('let_odoo_count_this_shelf') }}</button>
                </x-k.pane>
                <x-k.dialog id="open-the-shelf" scene="rings" :title="translate('let_odoo_count_this_shelf')" :of="$location->name" :lead="translate('let_odoo_count_this_shelf_ask')">
                    <form method="POST" action="{{ route('admin.odoo.stock-and-orders.shelf.open', $location->id) }}" class="k-row">
                        @csrf
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('odoo_counts_from_now') }}</button>
                    </form>
                </x-k.dialog>
            @endif
        @endif
    </div>
@endsection
