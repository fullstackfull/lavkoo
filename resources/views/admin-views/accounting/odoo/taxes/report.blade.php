@extends('layouts.admin.app')

@section('title', translate('tax_report'))

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@php $period = ['entity' => $entity->id, 'from' => $from, 'until' => $until]; @endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_report')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.accounting.odoo.taxes.report.file', $period) }}"><x-k.icon name="download" :size="16" />{{ translate('tax_report_file') }}</a></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo.taxes._menu')
        <p class="k-books__note">{{ translate('tax_report_help') }}</p>

        <form method="GET" action="{{ route('admin.accounting.odoo.taxes.report') }}" class="k-row">
            <input type="hidden" name="entity" value="{{ $entity->id }}">
            <x-k.field :label="translate('from')" for="from"><input class="form-control" type="date" id="from" name="from" value="{{ $from }}"></x-k.field>
            <x-k.field :label="translate('to')" for="until"><input class="form-control" type="date" id="until" name="until" value="{{ $until }}"></x-k.field>
            <button class="k-btn k-btn--primary" type="submit">{{ translate('tax_show') }}</button>
        </form>

        @if ($report['open'] !== [])
            <x-k.card :title="translate('tax_not_in_the_sums')">
                <x-k.facts lines>
                    @foreach ($report['open'] as $open)
                        <div><dt>{{ translate('tax_gap_' . \Illuminate\Support\Str::before($open['missing'], ':')) }}</dt><dd>{{ $open['currency'] }} {{ translate('tax_documents') }}: <span class="k-num">{{ $open['documents'] }}</span></dd></div>
                    @endforeach
                </x-k.facts>
            </x-k.card>
        @endif

        <x-k.card :title="translate('tax_sums')" :padded="false">
            @if ($report['rows'] === [])
                <x-k.empty :title="translate('tax_nothing_in_this_period')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr>
                            <th>{{ translate('tax_direction') }}</th><th>{{ translate('tax_kind') }}</th><th>{{ translate('tax_treatment') }}</th><th>{{ translate('tax_registrations') }}</th><th class="k-table__num">{{ translate('tax_rate') }}</th>
                            <th class="k-table__num">{{ translate('tax_net') }}</th><th class="k-table__num">{{ translate('tax_amount') }}</th><th class="k-table__num">{{ translate('tax_deductible') }}</th><th class="k-table__num">{{ translate('tax_not_deductible') }}</th><th class="k-table__num">{{ translate('tax_corrections') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                @php $money = fn (string $amount): string => amountWithoutCode(amount: $amount, currencyCode: $row['currency']); @endphp
                                <tr>
                                    <td data-label="{{ translate('tax_direction') }}">{{ translate('tax_direction_' . $row['direction']) }} <small dir="ltr">{{ $row['currency'] }}</small></td>
                                    <td data-label="{{ translate('tax_kind') }}">{{ translate('tax_kind_' . $row['tax_kind']) }}</td>
                                    <td data-label="{{ translate('tax_treatment') }}">{{ translate('tax_treatment_' . $row['treatment']) }}</td>
                                    <td data-label="{{ translate('tax_registrations') }}"><span dir="ltr">{{ $registrations->get($row['registration'])?->begins_on->format('Y-m-d') ?? '—' }}</span></td>
                                    <td data-label="{{ translate('tax_rate') }}" class="k-table__num" dir="ltr">{{ $row['rate'] === null ? '—' : OdooTaxFigures::plain($row['rate']) }}</td>
                                    <td data-label="{{ translate('tax_net') }}" class="k-table__num">{{ $money($row['net']) }}</td>
                                    <td data-label="{{ translate('tax_amount') }}" class="k-table__num">{{ $money($row['tax']) }}</td>
                                    <td data-label="{{ translate('tax_deductible') }}" class="k-table__num">{{ $money($row['deductible']) }}</td>
                                    <td data-label="{{ translate('tax_not_deductible') }}" class="k-table__num">{{ $money($row['not_deductible']) }}</td>
                                    <td data-label="{{ translate('tax_corrections') }}" class="k-table__num">{{ $money($row['corrected_tax']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.card>

        @if ($report['charged'] !== [])
            <x-k.card :title="translate('tax_charged_and_decided')">
                <p>{{ translate('tax_charged_and_decided_help') }}</p>
                @foreach ($report['charged'] as $row)
                    <x-k.facts :items="[
                        [translate('tax_charged'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['charged'], currencyCode: $row['currency'])],
                        [translate('tax_decided'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['decided'], currencyCode: $row['currency'])],
                        [translate('difference'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['difference'], currencyCode: $row['currency'])],
                        [translate('tax_lines_that_do_not_say'), $row['unknown']],
                    ]" />
                @endforeach
            </x-k.card>
        @endif
        <p class="k-books__note">{{ translate('tax_for_the_accountant') }}</p>
    </div>
@endsection
