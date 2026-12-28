@extends('layouts.admin.app')

@section('title', translate('open_seller_issues'))

@php
    use App\Services\SellerCenter\Copy;

    $urgencies = ['critical' => 'cannot_wait', 'high' => 'soon', 'medium' => 'when_there_is_time', 'low' => 'good_to_know'];
    $signs = ['orders' => 'orders', 'inventory' => 'layers', 'catalog' => 'catalog', 'pricing' => 'tag', 'returns' => 'undo', 'shipping' => 'truck', 'finance' => 'cash', 'integrations' => 'plug'];

    /** Keeps the other filters when one of them is changed. */
    $withFilter = fn (array $overrides) => route(
        'admin.marketplace.seller-operations.issues',
        array_filter(array_merge(request()->only(['seller_id', 'severity', 'category']), $overrides), fn ($v) => $v !== null && $v !== ''),
    );
    $filed = array_sum($categories);
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('open_seller_issues')" :subtitle="translate('an_issue_closes_when_the_condition_stops_being_true')" />
        @include('admin-views.marketplace.seller-operations._nav')

        <div class="k-mailroom">
            {{-- Only the trays that have something in them. --}}
            @if (! empty($categories))
                <nav class="k-mailroom__trays" aria-label="{{ translate('what_it_is_about') }}">
                    <a href="{{ $withFilter(['category' => null]) }}" @if (! request('category')) aria-current="true" @endif><x-k.icon name="mail" :size="19" /><span>{{ translate('all') }}</span><b class="k-num">{{ number_format($filed) }}</b></a>
                    @foreach ($categories as $category => $total)
                        <a href="{{ $withFilter(['category' => $category]) }}" @if (request('category') === $category) aria-current="true" @endif><x-k.icon :name="$signs[$category] ?? 'folder'" :size="19" /><span>{{ translate($category) }}</span><b class="k-num">{{ number_format($total) }}</b></a>
                    @endforeach
                </nav>
            @endif

            <div class="k-mailroom__letters">
                <div class="k-mailroom__which">
                    <nav class="k-segments" data-k-segments aria-label="{{ translate('how_urgent') }}">
                        <a href="{{ $withFilter(['severity' => null]) }}" @if (! request('severity')) aria-current="page" @endif>{{ translate('all') }}</a>
                        @foreach ($urgencies as $severity => $word)<a href="{{ $withFilter(['severity' => $severity]) }}" @if (request('severity') === $severity) aria-current="page" @endif>{{ translate($word) }}</a>@endforeach
                    </nav>
                    @include('admin-views.marketplace.seller-operations._seller-filter')
                </div>

                @if ($issues === null)
                    <x-k.empty scene="rings_link" :title="translate('not_installed')" />
                @elseif ($issues->isEmpty())
                    <x-k.empty scene="door_open" :title="translate(count(request()->only(['seller_id', 'severity', 'category'])) ? 'nothing_of_this_kind_is_open' : 'no_open_issues_on_any_shop')" :text="translate('detection_runs_hourly_and_writes_only_what_it_finds')" />
                @else
                    @foreach (collect($issues->items())->groupBy('severity') as $severity => $letters)
                        <section class="is-{{ $severity }}">
                            <h2>{{ translate($urgencies[$severity] ?? $severity) }}</h2>
                            <ul>
                                @foreach ($letters as $issue)
                                    @php($hours = $issue->openForHours())
                                    <li>
                                        <span class="k-mailroom__sign" aria-hidden="true"><x-k.icon :name="$signs[$issue->category] ?? 'folder'" :size="19" /></span>
                                        <div class="k-mailroom__said">
                                            <h3>{{ translate($issue->title) }}@if ($issue->affected_count > 1)<span>{{ translate('affected') }}: <span class="k-num">{{ number_format($issue->affected_count) }}</span></span>@endif</h3>
                                            @if ($issue->body)<p>{{ $issue->body }}</p>@endif
                                            <a href="{{ $withFilter(['seller_id' => $issue->seller_id]) }}"><bdi>{{ $shops[$issue->seller_id]['name'] ?? '#' . $issue->seller_id }}</bdi></a>
                                        </div>
                                        <div class="k-mailroom__when">
                                            @if ($issue->due_at === null)
                                                <b>{{ translate('open_for') }}: {{ $hours === null ? '—' : Copy::duration((int) round($hours * 60)) }}</b>
                                            @elseif ($issue->isOverdue())
                                                <b class="is-late">{{ translate('its_time_ran_out') }}</b><small>{{ translate('open_for') }}: {{ Copy::duration((int) round($hours * 60)) }}</small>
                                            @else
                                                <b>{{ translate('due') }}: {{ dateForItsReaders($issue->due_at, 'j M, h:i A') }}</b><small>{{ translate('open_for') }}: {{ Copy::duration((int) round($hours * 60)) }}</small>
                                            @endif
                                            {{-- Out of a hundred, and measured against this shop's own business. --}}
                                            <small class="k-mailroom__weight"><i style="--k-is: {{ min(100, (int) $issue->impact_score) }}%" aria-hidden="true"></i><span class="k-num">{{ $issue->impact_score }} / 100</span></small>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                    {{ $issues->links() }}
                @endif
            </div>
        </div>
    </div>
@endsection
