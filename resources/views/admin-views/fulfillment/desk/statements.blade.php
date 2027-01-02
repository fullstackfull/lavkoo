@php
    use App\Models\CarrierStatement;
    $tones = [CarrierStatement::PREVIEW => 'warning', CarrierStatement::TAKEN => 'success', CarrierStatement::TAKEN_BACK => 'neutral'];
@endphp
@extends('layouts.admin.app')

@section('title', sideBySide([$here->carrier->label(), translate('its_statements')]))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        @include('admin-views.fulfillment.desk._head', ['open' => 'statements'])

        <x-k.pane :title="translate('files_it_settles_by')" :note="translate('a_file_is_shown_first_and_counts_only_when_you_say_so')">
            <x-slot:beside><x-k.button variant="primary" size="sm" icon="plus" data-k-make>{{ translate('bring_a_statement') }}</x-k.button></x-slot:beside>
            <x-k.maker :open="$errors->any() || $statements->isEmpty()">
                <form method="POST" action="{{ $here->url('statements.bring') }}" enctype="multipart/form-data" class="k-sheet">
                    @csrf
                    <div class="k-fields">
                        <x-k.field class="is-whole" :label="translate('file_of_the_company')" for="k-sheet" :error="$errors->first('sheet')" :hint="translate('csv_or_excel_with_one_row_for_each_parcel')" required>
                            <input class="form-control" type="file" data-picture="courier_statement" id="k-sheet" name="sheet" accept=".csv,.xlsx" required>
                            <x-media-guide for="courier_statement" />
                        </x-k.field>
                        <x-k.field :label="translate('how_it_writes_a_day')" for="k-day-first" :error="$errors->first('day_first')">
                            <select class="form-select" id="k-day-first" name="day_first">
                                <option value="">{{ translate('the_file_says_it_itself') }}</option>
                                <option value="1">{{ translate('the_day_comes_first') }}</option>
                                <option value="0">{{ translate('the_month_comes_first') }}</option>
                            </select>
                        </x-k.field>
                        <label class="form-check is-whole"><input class="form-check-input" type="checkbox" name="fees_are_kept" value="1"> {{ translate('it_pays_the_cash_over_without_its_fees') }}</label>
                        <details class="is-whole">
                            <summary>{{ translate('columns_that_are_read') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                            <p class="k-note"><bdi dir="ltr">{{ implode(', ', $columns) }}</bdi></p>
                            <p class="k-note">{{ translate('an_order_or_a_waybill_and_one_amount_are_needed') }}</p>
                        </details>
                    </div>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('look_at_it') }}</button>
                </form>
            </x-k.maker>

            @if ($statements->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_statement_was_brought_yet')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('statement') }}</th><th>{{ translate('its_days') }}</th><th class="k-table__num">{{ translate('lines') }}</th><th>{{ translate('status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($statements as $statement)
                                <tr>
                                    <td class="k-cell--grows"><a href="{{ $here->url('statements.show', ['statement' => $statement->id]) }}"><b class="k-num" dir="ltr">#{{ $statement->id }}</b> <bdi>{{ $statement->file_name }}</bdi></a></td>
                                    <td>@if ($statement->first_day){{ dateForItsReaders($statement->first_day, 'j M') }} – {{ dateForItsReaders($statement->last_day, 'j M Y') }}@else—@endif</td>
                                    <td class="k-table__num"><span class="k-num">{{ number_format($statement->lines_count) }}</span></td>
                                    <td><x-k.badge :tone="$tones[$statement->state]">{{ translate('statement_' . $statement->state) }}</x-k.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $statements->links() }}
            @endif
        </x-k.pane>
    </div>
@endsection
