@extends('layouts.seller.app')

@section('title', translate('nav_issue_center'))

@php
    use App\Services\SellerCenter\IssueAction;
    use App\Services\SellerCenter\Moment;

    $sorts = ['impact' => translate('impact'), 'due' => translate('due'), 'detected' => translate('detected'), 'affected' => translate('affected')];
    $isNarrowed = $filters->isFiltered();
    /* All of one matter that is still open: its name stands above, so every line shows its thing and not the name again. */
    $isOneMatter = is_string(request('kind')) && $currentView !== 'resolved';
    $icons = ['orders' => 'orders', 'shipping' => 'truck', 'inventory' => 'layers', 'catalog' => 'catalog', 'pricing' => 'tag', 'returns' => 'undo', 'finance' => 'bank', 'integrations' => 'plug'];
@endphp

@section('content')
    <div class="k-post">
        <x-k.page-header :title="translate('nav_issue_center')" />

        <x-k.data-view searchName="q" :searchValue="request('q', '')" :searchPlaceholder="translate('search_issues')">
            <x-slot:quick>
                @foreach ($views as $view)
                    <a class="k-quick" href="{{ $view['href'] }}" @if ($view['key'] === $currentView) aria-current="true" @endif>{{ $view['label'] }}@if ($view['count']) <span class="k-num">{{ number_format($view['count']) }}</span>@endif</a>
                @endforeach
            </x-slot:quick>
            <x-slot:actions>@include('seller-views.partials._asks-open')</x-slot:actions>
            @if ($isNarrowed && $filters->chips())
                <x-slot:filters>@include('seller-views.partials._narrowed')</x-slot:filters>
            @endif

            @if ($piles !== [])
                @include('seller-views.issues._piles')
            @elseif ($state === 'normal')
                @if ($isOneMatter)<ol class="k-pile__same">@foreach ($issues as $issue)@include('seller-views.issues._one', ['as' => 'slip'])@endforeach</ol>@else
                <ul class="k-post__list">
                    @foreach ($issues as $issue)
                        @php
                            $action = IssueAction::resolve($issue->action_key, $issue->action_params);
                            $showUrl = route('seller.issues.show', $issue->id);
                            $title = translate($issue->title);
                        @endphp
                        <li class="k-post__one is-{{ $issue->severity }}" data-k-goes="{{ $showUrl }}">
                            <span class="k-post__seal" title="{{ translate($issue->severity) }}"><x-k.icon :name="$icons[$issue->category] ?? 'alert'" :size="19" /></span>
                            <div class="k-post__said">
                                <h2><a href="{{ $showUrl }}">{{ $title }}</a></h2>
                                @if ($issue->body && $issue->body !== $title && $issue->body !== $issue->title)<p dir="auto">{{ $issue->body }}</p>@endif
                                <p class="k-post__about">
                                    <span>{{ translate($issue->severity) }}</span>
                                    @if ($issue->isLive())
                                        @if ($issue->status !== 'open' && $issue->status !== 'detected')<span>{{ translate($issue->status) }}</span>@endif
                                        @if ($issue->due_at)@include('seller-views.partials._due', ['at' => $issue->due_at])@endif
                                    @elseif ($issue->resolved_at)
                                        <span>{{ translate($issue->resolution_type === 'auto' ? 'resolved_automatically' : 'resolved') }} {{ Moment::stamp($issue->resolved_at) }}</span>
                                    @endif
                                    @if ($issue->affected_count > 1)<span>{{ translate('touches') }}: <b class="k-num">{{ number_format($issue->affected_count) }}</b></span>@endif
                                </p>
                            </div>
                            <time datetime="{{ $issue->first_detected_at?->toIso8601String() }}">{{ Moment::stamp($issue->first_detected_at) }}</time>
                            @if ($action['href'] && $issue->isLive())<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $action['href'] }}">{{ $action['label'] }}</a>@endif
                        </li>
                    @endforeach
                </ul>
                @endif
                <x-slot:pager><x-sc.pager :paginator="$issues" /></x-slot:pager>
            @elseif ($isNarrowed)
                <x-k.empty scene="search_none" :title="translate('no_issues_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty :scene="$currentView === 'resolved' ? 'shelf' : 'rings_link'" :title="$emptyCopy['title']" :text="$emptyCopy['text']">
                    @if ($currentView !== 'all')<x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.issues.index') }}">{{ translate('all_issues') }}</a></x-slot:action>
                @endif
                </x-k.empty>
            @endif
        </x-k.data-view>
    </div>
    @include('seller-views.partials._asks', ['title' => translate('which_issues_do_you_want'), 'action' => route('seller.issues.index')])
@endsection
