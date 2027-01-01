@php
    use App\Services\CourierCash\CourierStatements;
    use App\Services\CourierCash\StateOfALine;
    use App\Services\Fulfillment\Support\CurrencyCode;

    $here = static fn (array $with = []): string => route('admin.orders.courier-cash.courier', ['courier' => $courier] + $with);
    $lastNames = $sheets->first()?->names_of_columns ?? [];
    $currency = old('currency', $sheets->first()?->currency ?? array_key_first($owed) ?? CurrencyCode::provider());
@endphp
@extends('layouts.admin.app')

@section('title', $name)

@section('content')
    <x-k.area name="orders" script />
    <div class="content container-fluid k-courier-cash">
        <x-k.page-header :title="$name" :subtitle="translate('cash_that_couriers_owe')" :back="route('admin.orders.courier-cash.index')" :back-label="translate('cash_that_couriers_owe')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="upload" data-k-make>{{ translate('lay_a_sheet_beside_it') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @if ($isKeptAtTheDesk)
            <p class="k-note">{{ translate('the_statements_of_this_company_are_taken_on_the_page_of_its_account') }}</p>
        @endif

        <x-k.maker :open="$errors->any()">
            <form class="k-pane k-sheet k-courier-cash__new" method="POST" action="{{ route('admin.orders.courier-cash.take') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="courier" value="{{ $courier }}">
                <div class="k-fields">
                    <x-k.field class="is-whole" :label="translate('the_sheet_of_the_courier')" for="k-sheet-file" :error="$errors->first('sheet')" :hint="translate('a_line_for_each_order_with_its_number_or_tracking_and_the_cash_that_was_taken')" required>
                        <input class="form-control" type="file" data-picture="courier_statement" id="k-sheet-file" name="sheet" accept=".csv,.xlsx" required>
                        <x-media-guide for="courier_statement" />
                    </x-k.field>
                    <x-k.field :label="translate('number_or_name_of_the_sheet')" for="k-sheet-number" :error="$errors->first('number')" required>
                        <input class="form-control" type="text" id="k-sheet-number" name="number" maxlength="100" value="{{ old('number') }}" required>
                    </x-k.field>
                    <x-k.field :label="translate('currency')" for="k-sheet-currency" :error="$errors->first('currency')" required>
                        <input class="form-control" type="text" id="k-sheet-currency" name="currency" maxlength="3" value="{{ $currency }}" dir="ltr" required>
                    </x-k.field>
                    <x-k.field :label="translate('what_reached_the_bank')" for="k-sheet-paid" :error="$errors->first('paid_out')" :hint="translate('it_is_compared_with_the_cash_less_the_fees')">
                        <input class="form-control" type="number" step="0.001" id="k-sheet-paid" name="paid_out" value="{{ old('paid_out') }}" dir="ltr">
                    </x-k.field>
                    <x-k.field :label="translate('the_day_it_was_paid')" for="k-sheet-day" :error="$errors->first('paid_on')">
                        <input class="form-control" type="date" id="k-sheet-day" name="paid_on" value="{{ old('paid_on') }}">
                    </x-k.field>
                    <details class="is-whole" @if ($errors->has('sheet') || $lastNames !== []) open @endif>
                        <summary>{{ translate('what_this_courier_calls_its_columns') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                        <p class="k-note">{{ translate('leave_them_empty_when_the_names_are_the_usual_english_ones') }}</p>
                        <div class="k-fields">
                            @foreach (['reference' => translate('column_of_the_order_or_tracking_number'), 'collected' => translate('column_of_the_cash_taken'), 'fee' => translate('column_of_the_fees')] as $field => $label)
                                <x-k.field :label="$label" for="k-sheet-name-{{ $field }}" :error="$errors->first('names.' . $field)" :hint="CourierStatements::COLUMNS[$field][0]">
                                    <input class="form-control" type="text" id="k-sheet-name-{{ $field }}" name="names[{{ $field }}]" maxlength="100" value="{{ old('names.' . $field, $lastNames[$field] ?? '') }}">
                                </x-k.field>
                            @endforeach
                        </div>
                    </details>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('compare_them') }}</button>
            </form>
        </x-k.maker>

        <div class="k-courier-cash__stage">
            @forelse ($owed as $code => $sum)
                <div>
                    <p class="k-courier-cash__owed k-num" dir="ltr">{{ amountWithCode($sum['owed']->toFloat(), $code) }}</p>
                    <p class="k-muted">{{ translate('still_owed_to_the_shop') }}</p>
                </div>
            @empty
                <p class="k-courier-cash__clear"><x-k.icon name="check" :size="20" />{{ translate('it_owes_nothing') }}</p>
            @endforelse
        </div>

        <div class="k-courier-cash__sides">
            <section>
                <x-k.tabs :items="[
                    ['label' => translate('orders_on_no_sheet'), 'href' => $here(), 'active' => !$isShort],
                    ['label' => translate('orders_paid_in_part'), 'href' => $here(['show' => StateOfALine::Short->value]), 'active' => $isShort],
                ]" />
                @if ($orders->isEmpty())
                    <x-k.empty scene="rings" :title="translate('nothing_is_owed_here')" />
                @else
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead>
                                <tr>
                                    <th>{{ translate('order') }}</th>
                                    <th>{{ translate('tracking') }}</th>
                                    <th class="k-table__num">{{ translate('taken_at_the_door') }}</th>
                                    @if ($isShort)<th class="k-table__num">{{ translate('paid_so_far') }}</th>@endif
                                    <th class="k-table__num">{{ translate('still_owed') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($orders as $order)
                                    @php $of = $cash[$order->id]; @endphp
                                    @continue(!$of->left()->isPositive())
                                    <tr>
                                        <td class="k-cell--grows"><a href="{{ route('admin.orders.details', ['id' => $order->id]) }}"><b class="k-num">{{ $order->id }}</b></a> <time class="k-note" datetime="{{ $order->created_at?->toIso8601String() }}">{{ dateForItsReaders($order->created_at, 'j M Y') }}</time></td>
                                        <td><bdi class="k-num" dir="ltr">{{ $of->tracking ?? '—' }}</bdi></td>
                                        <td class="k-table__num"><span class="k-num" dir="ltr">{{ amountWithCode($of->taken->toFloat(), $of->currency) }}</span></td>
                                        @if ($isShort)<td class="k-table__num"><span class="k-num" dir="ltr">{{ amountWithCode($of->received->toFloat(), $of->currency) }}</span></td>@endif
                                        <td class="k-table__num"><b class="k-num" dir="ltr">{{ amountWithCode($of->left()->toFloat(), $of->currency) }}</b></td>
                                        <td class="k-table__num">
                                            <button class="k-round" type="button" data-bs-toggle="modal" data-bs-target="#k-cash-hand-{{ $order->id }}" aria-label="{{ translate('write_a_payment_down') }}" data-k-tip="{{ translate('write_a_payment_down') }}"><x-k.icon name="edit" :size="16" /></button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $orders->links() }}
                @endif
            </section>

            <aside>
                <h2 class="k-title">{{ translate('its_sheets') }}</h2>
                @forelse ($sheets as $sheet)
                    <a @class(['k-courier-cash__sheet', 'is-off' => $sheet->taken_back_at]) href="{{ route('admin.orders.courier-cash.sheet', $sheet->id) }}">
                        <b><bdi>{{ $sheet->number }}</bdi></b>
                        <span class="k-num" dir="ltr">{{ amountWithCode($sheet->lines_sum_collected, $sheet->currency) }}</span>
                        <small>{{ $sheet->taken_back_at ? translate('taken_back') : dateForItsReaders($sheet->paid_on ?? $sheet->created_at, 'j M Y') }}</small>
                        <small>{{ translate('orders') }}: <span class="k-num">{{ number_format($sheet->lines_count) }}</span></small>
                    </a>
                @empty
                    <p class="k-muted">{{ translate('no_sheet_was_taken_yet') }}</p>
                @endforelse
            </aside>
        </div>

        @foreach ($orders as $order)
            @continue(!$cash[$order->id]->left()->isPositive())
            <x-k.dialog id="k-cash-hand-{{ $order->id }}" size="narrow" :title="translate('write_a_payment_down')">
                <form method="POST" action="{{ route('admin.orders.courier-cash.by-hand') }}">
                    @csrf
                    <input type="hidden" name="courier" value="{{ $courier }}">
                    <input type="hidden" name="order" value="{{ $order->id }}">
                    <div class="modal-body k-fields">
                        <x-k.field class="is-whole" :label="translate('what_was_paid_for_order') . ' ' . $order->id" for="k-hand-{{ $order->id }}" required>
                            <input class="form-control" type="number" step="0.001" min="0.001" id="k-hand-{{ $order->id }}" name="amount" value="{{ amountForAFile($cash[$order->id]->left()->toFloat(), $cash[$order->id]->currency) }}" dir="ltr" required>
                        </x-k.field>
                        <x-k.field class="is-whole" :label="translate('note')" for="k-hand-note-{{ $order->id }}" :hint="translate('how_it_came_or_why_nobody_waits_for_it')" required>
                            <textarea class="form-control" id="k-hand-note-{{ $order->id }}" name="note" rows="2" maxlength="500" required></textarea>
                        </x-k.field>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                    </div>
                </form>
            </x-k.dialog>
        @endforeach
    </div>
@endsection
