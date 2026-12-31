@extends('layouts.admin.app')

@use('App\Services\Odoo\Taxes\TaxWords')

@section('title', translate('tax_report_of_a_company'))

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@php $period = ['entity' => $entity->id, 'from' => $from, 'until' => $until]; @endphp

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_report_of_a_company')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.accounting.odoo.taxes.report.file', $period) }}"><x-k.icon name="download" :size="16" />{{ translate('tax_report_file') }}</a></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo.taxes._menu')

        <form method="GET" action="{{ route('admin.accounting.odoo.taxes.report') }}" class="k-tax-period">
            <input type="hidden" name="entity" value="{{ $entity->id }}">
            <x-k.field :label="translate('from')" for="from"><input class="form-control" type="date" id="from" name="from" value="{{ $from }}"></x-k.field>
            <x-k.field :label="translate('to')" for="until"><input class="form-control" type="date" id="until" name="until" value="{{ $until }}"></x-k.field>
            <button class="k-btn k-btn--primary" type="submit">{{ translate('tax_show') }}</button>
        </form>

        <section class="k-pane k-night k-stage k-tax" aria-labelledby="k-tax-name">
            <div>
                <h2 id="k-tax-name">{{ translate('tax_taken_and_paid') }}</h2>
                <p>{{ translate('tax_report_help') }}</p>
            </div>
            <div class="k-tax-scales">
                @forelse ($scales as $scale)
                    <section>
                        <h3 dir="ltr">{{ $scale['currency'] }}</h3>
                        <dl>
                            <div><dt>{{ translate('tax_taken_on_sales') }}</dt><dd><b class="k-num">{{ amountWithoutCode(amount: $scale['taken'], currencyCode: $scale['currency']) }}</b><i style="--k-part:{{ $scale['taken_part'] }}" aria-hidden="true"></i></dd></div>
                            <div><dt>{{ translate('tax_paid_and_to_take_back') }}</dt><dd class="is-paid"><b class="k-num">{{ amountWithoutCode(amount: $scale['paid'], currencyCode: $scale['currency']) }}</b><i style="--k-part:{{ $scale['paid_part'] }}" aria-hidden="true"></i></dd></div>
                        </dl>
                    </section>
                @empty
                    <p>{{ translate('tax_nothing_in_this_period') }}</p>
                @endforelse
            </div>
        </section>

        @if ($report['open'] !== [])
            <section class="k-tax-part" aria-labelledby="k-tax-open">
                <header><h2 id="k-tax-open">{{ translate('tax_not_in_the_sums') }}</h2></header>
                    <x-k.facts lines>
                        @foreach ($report['open'] as $open)
                            <div><dt>{{ TaxWords::say('tax_gap_' . \Illuminate\Support\Str::before($open['missing'], ':')) }}</dt><dd>{{ $open['currency'] }} {{ translate('tax_documents') }}: <span class="k-num">{{ $open['documents'] }}</span></dd></div>
                        @endforeach
                    </x-k.facts>
                </section>
        @endif

        @if ($report['rows'] !== [])
            <section class="k-tax-part" aria-labelledby="k-tax-sums">
                <header><h2 id="k-tax-sums">{{ translate('tax_sums') }}</h2></header>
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
                                        <td data-k-name="{{ translate('tax_direction') }}">{{ TaxWords::say('tax_direction_' . $row['direction']) }} <small dir="ltr">{{ $row['currency'] }}</small></td>
                                        <td data-k-name="{{ translate('tax_kind') }}">{{ TaxWords::say('tax_kind_' . $row['tax_kind']) }}</td>
                                        <td data-k-name="{{ translate('tax_treatment') }}">{{ TaxWords::say('tax_treatment_' . $row['treatment']) }}</td>
                                        <td data-k-name="{{ translate('tax_registrations') }}"><span dir="ltr">{{ $registrations->get($row['registration'])?->begins_on->format('Y-m-d') ?? '—' }}</span></td>
                                        <td data-k-name="{{ translate('tax_rate') }}" class="k-table__num" dir="ltr">{{ $row['rate'] === null ? '—' : OdooTaxFigures::plain($row['rate']) }}</td>
                                        <td data-k-name="{{ translate('tax_net') }}" class="k-table__num">{{ $money($row['net']) }}</td>
                                        <td data-k-name="{{ translate('tax_amount') }}" class="k-table__num">{{ $money($row['tax']) }}</td>
                                        <td data-k-name="{{ translate('tax_deductible') }}" class="k-table__num">{{ $money($row['deductible']) }}</td>
                                        <td data-k-name="{{ translate('tax_not_deductible') }}" class="k-table__num">{{ $money($row['not_deductible']) }}</td>
                                        <td data-k-name="{{ translate('tax_corrections') }}" class="k-table__num">{{ $money($row['corrected_tax']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
            </section>
        @endif

        @if ($report['charged'] !== [])
            <section class="k-tax-part" aria-labelledby="k-tax-charged">
                <header><h2 id="k-tax-charged">{{ translate('tax_charged_and_decided') }}</h2></header>
                    <p class="k-tax__note">{{ translate('tax_charged_and_decided_help') }}</p>
                    @foreach ($report['charged'] as $row)
                        <x-k.facts :items="[
                            [translate('tax_charged'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['charged'], currencyCode: $row['currency'])],
                            [translate('tax_decided'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['decided'], currencyCode: $row['currency'])],
                            [translate('difference'), $row['currency'] . ' ' . amountWithoutCode(amount: $row['difference'], currencyCode: $row['currency'])],
                            [translate('tax_lines_that_do_not_say'), $row['unknown']],
                        ]" />
                    @endforeach
                </section>
        @endif
        <p class="k-tax__note">{{ translate('tax_for_the_accountant') }}</p>
    </div>
@endsection
