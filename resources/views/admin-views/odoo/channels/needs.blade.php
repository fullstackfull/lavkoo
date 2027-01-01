@php use App\Services\Odoo\Channels\InWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('what_the_file_needs'))

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('what_the_file_needs')" :subtitle="sideBySide([$source->name, $template->inWords()])" :back="route('admin.accounting.odoo.settlements.source', $source->id)" :back-label="$source->name">
            <x-slot:actions>
                <x-k.button icon="print" onclick="window.print()">{{ translate('print') }}</x-k.button>
                <x-k.button variant="primary" icon="download" :href="route('admin.accounting.odoo.settlements.example', $source->id)">{{ translate('file_as_an_example') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <p class="k-settle__line">{{ translate('hand_this_page_and_the_example_to_the_support_of_the_channel') }}</p>

        <div class="k-settle__sides">
            <section>
                <h2 class="k-title">{{ translate('without_these_columns_the_file_is_refused') }}</h2>
                <ol class="k-settle__needs">
                    @foreach ($needed as $group)
                        <li>
                            @foreach ($group as $column)
                                @unless ($loop->first)<em>{{ translate('or') }}</em> @endunless
                                <div><b>{{ InWords::column($column['field']) }}</b><span dir="ltr">@foreach ($column['names'] as $name)<code>{{ $name }}</code>@endforeach</span></div>
                            @endforeach
                        </li>
                    @endforeach
                </ol>
                <h2 class="k-title">{{ translate('these_columns_help_when_the_file_has_them') }}</h2>
                <ul class="k-settle__needs is-light">
                    @foreach ($helpful as $column)
                        <li><div><b>{{ InWords::column($column['field']) }}</b><span dir="ltr">@foreach ($column['names'] as $name)<code>{{ $name }}</code>@endforeach</span></div></li>
                    @endforeach
                </ul>
            </section>
            <aside>
                <h2 class="k-title">{{ translate('how_it_is_written') }}</h2>
                <ul class="k-settle__rules">
                    <li>{{ translate('csv_or_excel_with_the_names_of_the_columns_above_the_lines') }}</li>
                    <li>{{ translate('one_line_for_each_movement_not_a_sum_for_the_week') }}</li>
                    <li>{{ translate('every_line_in_one_currency') }}: <bdi class="k-num">{{ $source->currency }}</bdi></li>
                    <li>{{ translate('the_number_of_the_statement_in_the_file_or_written_beside_it') }}</li>
                    <li>{{ translate('days_as_year_month_day') }}: <bdi class="k-num" dir="ltr">2027-01-04</bdi></li>
                    @unless ($template->feesTurnWithTheRow) <li>{{ translate('what_is_taken_from_the_shop_stands_below_nought') }}: <bdi class="k-num" dir="ltr">-15.00</bdi></li> @endunless
                </ul>
            </aside>
        </div>
    </div>
@endsection
