@extends('layouts.admin.app')

@use('App\Services\Odoo\Taxes\TaxWords')

@section('title', translate('tax_sources'))

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@php $of = ['entity' => $entity->id]; @endphp

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_sources')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'">
            <x-slot:actions>@if ($mayBringIn) <form method="POST" action="{{ route('admin.accounting.odoo.taxes.sources.bring-in', $of) }}">@csrf <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('tax_bring_in_proposals') }}</button></form> @endif</x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo.taxes._menu')

        <section class="k-pane k-night k-stage k-tax" aria-labelledby="k-tax-name">
            <div>
                <h2 id="k-tax-name">{{ translate('tax_how_surely_was_it_read') }}</h2>
                <p>{{ translate('tax_sources_help') }}</p>
                @if ($readings->isNotEmpty())
                    <div class="k-tax-sure" aria-hidden="true">@foreach ($readings as $reading => $many)<i class="is-{{ $reading }}" style="--k-many:{{ $many }}"></i>@endforeach</div>
                    <ul class="k-tax-sure__said">@foreach ($readings as $reading => $many)<li class="is-{{ $reading }}"><i aria-hidden="true"></i>{{ TaxWords::say('tax_reading_' . $reading) }} <b class="k-num">{{ $many }}</b></li>@endforeach</ul>
                @endif
            </div>
        </section>

        <section class="k-tax-part" aria-labelledby="k-tax-offers">
            <header><h2 id="k-tax-offers">{{ translate('tax_proposals') }}</h2></header>
            @if ($proposals->isEmpty())
                <x-k.empty scene="rings_apart" :title="translate('tax_no_proposals')" :text="translate('tax_no_proposals_help')" />
            @else
                <ul class="k-tax-offers">
                    @foreach ($proposals as $proposal)
                        <li>
                            <span class="k-num">{{ OdooTaxFigures::rate($proposal->rate, $proposal->method->value, $proposal->rate_currency) }}</span>
                            <div>
                                <h3><bdi>{{ $proposal->title }}</bdi></h3>
                                <p>
                                    <span>{{ TaxWords::say('tax_direction_' . $proposal->direction->value) }}</span><span>{{ TaxWords::say('tax_treatment_' . $proposal->treatment->value) }}</span><span dir="ltr">{{ OdooTaxFigures::days($proposal) }}</span>
                                    @if ($proposal->source_url)<a href="{{ $proposal->source_url }}" target="_blank" rel="noopener noreferrer"><bdi>{{ $proposal->source_article ?: $proposal->source_title }}</bdi></a>@endif
                                </p>
                                @if ($proposal->source_words)<details class="k-tax-words"><summary>{{ translate('tax_words_of_the_search') }} <span dir="ltr">{{ $proposal->source_seen_on?->format('Y-m-d') }}</span></summary><p><bdi>{{ $proposal->source_words }}</bdi></p></details>@endif
                            </div>
                            @if ($taken->has($proposal->code))
                                <x-k.badge tone="info">{{ translate('tax_already_taken') }}</x-k.badge>
                            @else
                                <form method="POST" action="{{ route('admin.accounting.odoo.taxes.adopt', ['proposal' => $proposal->id] + $of) }}">@csrf <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('tax_take_over') }}</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($leads->isNotEmpty())
            <section class="k-tax-part" aria-labelledby="k-tax-found">
                <header><h2 id="k-tax-found">{{ translate('tax_what_was_found') }}</h2></header>
                @foreach ($leads as $topic => $found)
                    <details class="k-tax-found" @if ($loop->first) open @endif>
                        <summary><span>{{ TaxWords::say('tax_topic_' . $topic) }}</span><span class="k-num">{{ $found->count() }}</span></summary>
                        {{-- What was found is kept in the words it was found in. --}}
                        <ul>
                            @foreach ($found as $lead)
                                <li><bdi lang="en">{{ $lead['rule'] }}</bdi>@if ($lead['doubt'])<small lang="en"><bdi>{{ $lead['doubt'] }}</bdi></small>@endif
                                    <span><x-k.badge tone="warning">{{ TaxWords::say('tax_reading_' . $lead['reading']) }}</x-k.badge>@if ($lead['url'] && str_starts_with($lead['url'], 'https://'))<a href="{{ $lead['url'] }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ parse_url($lead['url'], PHP_URL_HOST) }}</a>@endif</span></li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </section>
        @endif
    </div>
@endsection
