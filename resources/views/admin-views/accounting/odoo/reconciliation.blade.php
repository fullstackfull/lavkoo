@extends('layouts.admin.app')

@section('title', translate('Odoo_Three_Way_Reconciliation'))

@php
    $differ = $rows->filter(fn ($row): bool => ! $row->agrees());
    $everyBookSpoke = $rows->every(fn ($row): bool => $row->source_amount !== null && $row->ledger_amount !== null && $row->odoo_amount !== null);
    // The last months, one press each: a period that has been built stands there at once.
    $months = collect(range(1, 4))->map(fn (int $back) => now()->startOfMonth()->subMonthsNoOverflow($back));
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Odoo_Three_Way_Reconciliation')" />
        @include('admin-views.accounting.odoo._books-menu')

        <section class="k-pane k-night k-stage k-agree-stage" aria-labelledby="k-agree-name">
            <x-k.scene :name="$rows->isEmpty() || $differ->isNotEmpty() || ! $everyBookSpoke ? 'rings_apart' : 'rings'" :height="112" />
            <div>
                <h2 id="k-agree-name">
                    @if ($rows->isEmpty()){{ translate('odoo_no_reconciliation_for_this_period') }}
                    @elseif ($differ->isEmpty()){{ $everyBookSpoke ? translate('the_three_books_agree') : translate('no_difference_but_a_book_is_silent') }}
                    @else{{ translate('lines_that_do_not_agree') }}: <b class="k-num">{{ $differ->count() }}</b>@endif
                </h2>
                <p>{{ dateForItsReaders($from, 'j M Y') }} – {{ dateForItsReaders($to, 'j M Y') }}, <bdi>{{ $currency }}</bdi></p>
                <p>{{ $rows->isEmpty() ? translate('odoo_no_reconciliation_for_this_period_help') : translate('odoo_reconciliation_subtitle') }}</p>
            </div>
            <nav class="k-agree-stage__months" aria-label="{{ translate('odoo_build_a_period') }}">
                @foreach ($months as $month)
                    <a href="{{ route('admin.accounting.odoo.reconciliation.index', ['from' => $month->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString(), 'currency' => $currency] + $books) }}" @if ($from->isSameDay($month) && $to->isSameDay($month->copy()->endOfMonth())) aria-current="page" @endif>{{ dateForItsReaders($month, 'F Y') }}</a>
                @endforeach
            </nav>
        </section>

        <section class="k-part" aria-labelledby="k-build-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-build-name">{{ translate('odoo_build_a_period') }}</h2><p class="k-part__lead">{{ translate('odoo_build_a_period_help') }}</p></header>
            <form method="POST" action="{{ route('admin.accounting.odoo.reconciliation.build', $books) }}" class="k-build">
                @csrf
                <details class="k-build__period">
                    <summary><small>{{ translate('period') }}</small><b>{{ dateForItsReaders($from, 'j M Y') }} – {{ dateForItsReaders($to, 'j M Y') }}</b><x-k.icon name="chevron-down" :size="18" /></summary>
                    <div class="k-fields">
                        <x-k.field :label="translate('from')" for="from" required><input class="form-control k-pick" type="date" id="from" name="from" required value="{{ $from->toDateString() }}"></x-k.field>
                        <x-k.field :label="translate('to')" for="to" required><input class="form-control k-pick" type="date" id="to" name="to" required value="{{ $to->toDateString() }}"></x-k.field>
                    </div>
                </details>
                <x-k.field :label="translate('Currency')" for="currency" required><input class="form-control" type="text" dir="ltr" id="currency" name="currency" maxlength="3" required value="{{ $currency }}"></x-k.field>
                <x-k.field :label="translate('odoo_narrow_to_channel')" for="channel"><input class="form-control" type="text" id="channel" name="channel" maxlength="24" placeholder="{{ translate('odoo_leave_empty_for_every_channel') }}"></x-k.field>
                <button class="k-btn k-btn--primary" type="submit" @disabled($connection === null)>{{ translate('odoo_build') }}</button>
            </form>
        </section>

        @if (! $rows->isEmpty())
            <table class="k-agree">
                <thead>
                    <tr>
                        <th scope="col">{{ translate('odoo_our_fact') }}</th>
                        <th scope="col">{{ translate('odoo_leg_source') }}</th>
                        <th scope="col">{{ translate('odoo_leg_ledger') }}</th>
                        <th scope="col">{{ translate('odoo_leg_odoo') }}</th>
                        <th scope="col">{{ translate('difference') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows->sortBy(fn ($row): int => $row->agrees() ? 1 : 0) as $row)
                        @php($money = fn ($amount): string => amountWithoutCode(amount: $amount, currencyCode: $row->currency))
                        <tr @class(['is-apart' => !$row->agrees()])>
                            <th scope="row">{{ translate('cost_component_' . $row->fact_kind) }}@isset($companyOfARow[$row->id])<small>{{ $companyOfARow[$row->id] }}</small>@endisset @if ($row->entries_not_posted > 0)<small>{{ translate('odoo_not_posted') }}: <span class="k-num">{{ $row->entries_not_posted }}</span></small>@endif</th>
                            {{-- A leg with no figure says so. Printing 0.00 would turn "nobody said" into "it was nothing". --}}
                            <td data-label="{{ translate('odoo_leg_source') }}">@if ($row->source_amount === null)<span>{{ translate('odoo_no_figure_published') }}</span>@else{{ $money($row->source_amount) }}@endif</td>
                            <td data-label="{{ translate('odoo_leg_ledger') }}">@if ($row->ledger_amount === null)<span>{{ translate('odoo_nothing_settled') }}</span>@else{{ $money($row->ledger_amount) }}@endif</td>
                            <td data-label="{{ translate('odoo_leg_odoo') }}">@if ($row->odoo_amount === null)<span>{{ translate('odoo_not_read') }}</span>@else{{ $money($row->odoo_amount) }}@endif</td>
                            <td data-label="{{ translate('difference') }}">
                                <small>{{ translate('odoo_difference_source') }}: <b @class(['is-off' => (float) $row->sourceDifference() !== 0.0])>{{ $row->sourceDifference() === null ? '—' : $money($row->sourceDifference()) }}</b></small>
                                <small>{{ translate('odoo_difference_odoo') }}: <b @class(['is-off' => (float) $row->odooDifference() !== 0.0])>{{ $row->odooDifference() === null ? '—' : $money($row->odooDifference()) }}</b></small>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="k-books__note">{{ translate('odoo_reconciliation_closes_nothing') }}</p>
    </div>
@endsection
