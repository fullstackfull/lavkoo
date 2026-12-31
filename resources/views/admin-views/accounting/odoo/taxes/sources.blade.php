@extends('layouts.admin.app')

@section('title', translate('tax_sources'))

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@php $of = ['entity' => $entity->id]; @endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_sources')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'">
            <x-slot:actions><form method="POST" action="{{ route('admin.accounting.odoo.taxes.sources.bring-in', $of) }}">@csrf <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('tax_bring_in_proposals') }}</button></form></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo.taxes._menu')
        <p class="k-books__note">{{ translate('tax_sources_help') }}</p>

        <x-k.card :title="translate('tax_proposals')" :padded="false">
            @if ($proposals->isEmpty())
                <x-k.empty :title="translate('tax_no_proposals')" :text="translate('tax_no_proposals_help')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('tax_rule') }}</th><th>{{ translate('tax_treatment') }}</th><th class="k-table__num">{{ translate('tax_rate') }}</th><th>{{ translate('tax_days') }}</th><th>{{ translate('tax_source') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($proposals as $proposal)
                                <tr>
                                    <td data-label="{{ translate('tax_rule') }}"><bdi>{{ $proposal->title }}</bdi> <small>{{ translate('tax_direction_' . $proposal->direction->value) }}</small></td>
                                    <td data-label="{{ translate('tax_treatment') }}">{{ translate('tax_treatment_' . $proposal->treatment->value) }}</td>
                                    <td data-label="{{ translate('tax_rate') }}" class="k-table__num" dir="ltr">{{ OdooTaxFigures::rate($proposal->rate, $proposal->method->value, $proposal->rate_currency) }}</td>
                                    <td data-label="{{ translate('tax_days') }}"><span dir="ltr">{{ $proposal->begins_on?->format('Y-m-d') ?? '?' }} – {{ $proposal->ends_on?->format('Y-m-d') }}</span></td>
                                    <td data-label="{{ translate('tax_source') }}">@if ($proposal->source_url)<a href="{{ $proposal->source_url }}" target="_blank" rel="noopener noreferrer"><bdi>{{ $proposal->source_article ?: $proposal->source_title }}</bdi></a>@endif</td>
                                    <td>
                                        @if ($taken->has($proposal->code))
                                            <x-k.badge tone="info">{{ translate('tax_already_taken') }}</x-k.badge>
                                        @else
                                            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.adopt', ['proposal' => $proposal->id] + $of) }}">@csrf <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('tax_take_over') }}</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.card>

        @foreach ($leads as $topic => $found)
            <x-k.card :title="translate('tax_topic_' . $topic)">
                {{-- What was found is kept in the words it was found in. --}}
                <x-k.facts lines>
                    @foreach ($found as $lead)
                        <div><dt><bdi lang="en">{{ $lead['rule'] }}</bdi>@if ($lead['doubt'])<br><small lang="en"><bdi>{{ $lead['doubt'] }}</bdi></small>@endif</dt>
                            <dd><x-k.badge tone="warning">{{ translate('tax_reading_' . $lead['reading']) }}</x-k.badge> @if ($lead['url'] && str_starts_with($lead['url'], 'https://'))<a href="{{ $lead['url'] }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ parse_url($lead['url'], PHP_URL_HOST) }}</a>@endif</dd></div>
                    @endforeach
                </x-k.facts>
            </x-k.card>
        @endforeach
    </div>
@endsection
