@extends('layouts.seller.app')

@section('title', translate('nav_automation_history'))

@php
    use App\Services\SellerCenter\Automation\HistoryList;
    use App\Services\SellerCenter\Moment;
    use App\Services\SellerCenter\Shell;

    $icons = ['applied' => 'check', 'no_match' => 'minus', 'capped' => 'lock', 'failed' => 'alert'];
    $days = $runs->getCollection()->groupBy(fn ($run) => $run->started_at?->toDateString() ?? '');
    $rowUrl = fn ($run) => route('seller.automation.history', array_merge(request()->query(), ['run' => $run->id]));
@endphp

@section('content')
    <div class="k-diary">
        <x-k.page-header :title="translate('nav_automation_history')" :back="Shell::route('seller.automation.index')" :backLabel="translate('nav_automation_rules')" />

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                @foreach (HistoryList::VIEWS as $key => $view)
                    <a class="k-quick" href="{{ $key === 'all' ? route('seller.automation.history') : route('seller.automation.history', ['view' => $key]) }}" @if ($currentView === $key) aria-current="true" @endif>{{ translate($view['label']) }}</a>
                @endforeach
            </x-slot:quick>
            @if (request()->filled('rule_id'))
                <x-slot:filters><x-k.chip :key="translate('rule')" :without="request()->fullUrlWithQuery(['rule_id' => null, 'page' => null, 'run' => null])">{{ $ruleNames[(int) request('rule_id')] ?? translate('a_deleted_rule') }}</x-k.chip></x-slot:filters>
            @endif

            @if ($state === 'normal')
                @foreach ($days as $day => $ofTheDay)
                    <section class="k-diary__day">
                        @if ($day !== '')<h2>{{ dateForItsReaders($day, 'l j F Y') }}</h2>@endif
                        <ul>
                            @foreach ($ofTheDay as $run)
                                <li class="k-diary__one is-{{ $run->outcome }}" data-k-goes="{{ $rowUrl($run) }}">
                                    <span class="k-diary__mark"><x-k.icon :name="$icons[$run->outcome] ?? 'history'" :size="17" /></span>
                                    <div>
                                        <h3><a href="{{ $rowUrl($run) }}" dir="auto">{{ $ruleNames[$run->rule_id] ?? translate('a_deleted_rule') }}</a></h3>
                                        <p>{{ $list->outcomeSentence($run) }}</p>
                                    </div>
                                    <time datetime="{{ $run->started_at?->toIso8601String() }}">{{ dateForItsReaders($run->started_at, 'g:i A') }}</time>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                <x-slot:pager><x-sc.pager :paginator="$runs" /></x-slot:pager>
            @elseif ($state === 'no_results')
                <x-k.empty scene="search_none" :title="translate('no_runs_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.automation.history') }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="sand_turn" :title="translate('nothing_has_run_yet')" :text="translate('once_a_rule_is_active_every_run_it_makes_appears_here_with_what_it_touched')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.automation.index') }}">{{ translate('nav_automation_rules') }}</a></x-slot:action>
                </x-k.empty>
            @endif
        </x-k.data-view>
    </div>

    @if ($openRun)
        @php $run = $openRun['run']; @endphp
        <x-k.drawer id="sc-run" :title="$ruleNames[$run->rule_id] ?? translate('a_deleted_rule')">
            <div class="k-ran">
                <p class="k-ran__when">{{ Moment::stamp($run->started_at, withYear: true) }}@if ($took = $list->duration($run)){{ translate('list_comma') }}{{ translate('it_took') }} {{ $took }}@endif</p>
                <p class="k-ran__said">{{ $list->outcomeSentence($run) }}</p>
                @if ((int) $run->failed_count > 0)<p class="k-ran__failed">{{ translate('products_it_failed_on') }}: <b class="k-num">{{ number_format((int) $run->failed_count) }}</b></p>@endif

                @if ($openRun['records'] === [])
                    <x-k.empty scene="search_none" :title="translate('this_run_touched_nothing')" />
                @else
                    <ul class="k-turned is-narrow">
                        @foreach ($openRun['records'] as $record)
                            @php $product = $openRun['products'][$record->subject_id] ?? null; @endphp
                            <li @class(['is-left' => $record->status !== 'applied' || $record->reverted_at])>
                                <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy">
                                <b dir="auto">{{ $record->subject_label ?: '#' . $record->subject_id }}</b>
                                @if ($record->status === 'applied')
                                    <span class="k-turned__was">@include('seller-views.automation._change', ['values' => $record->before, 'product' => $product])</span>
                                    <x-k.icon name="arrow-end" :size="16" :directional="true" />
                                    <span class="k-turned__is">@include('seller-views.automation._change', ['values' => $record->after, 'product' => $product])</span>
                                @else
                                    <span class="k-turned__why">{{ translate($record->reason ?: 'automation_reason_skipped') }}</span>
                                @endif
                                @if ($record->reverted_at)
                                    <span class="k-turned__end">{{ translate('undone') }}</span>
                                @elseif ($record->isRevertible() && ($revertUrl = Shell::route('seller.automation.revert', $record->id)))
                                    <form class="k-turned__end" method="POST" action="{{ $revertUrl }}">
                                        @csrf
                                        <button type="submit" class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="undo" :size="14" /> {{ translate('undo') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </x-k.drawer>
    @endif
@endsection
