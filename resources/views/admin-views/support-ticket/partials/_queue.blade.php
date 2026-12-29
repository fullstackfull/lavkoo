{{-- Who asked for help: the list a ticket is taken from. Expects `tickets`, `counts` and the open `ticket`. --}}
@php
    use Illuminate\Support\Str;

    $states = ['all', 'open', 'close'];
    $state = in_array(requestString('status'), $states, true) ? requestString('status') : 'all';
    $urgency = array_key_exists(requestString('priority'), $counts['urgencies']) ? requestString('priority') : 'all';
    $asked = array_filter(['searchValue' => requestString('searchValue'), 'status' => $state === 'all' ? null : $state, 'priority' => $urgency === 'all' ? null : $urgency]);
    $here = static fn (array $change = []): string => url()->current() . (($query = http_build_query(array_filter($change + $asked))) ? "?$query" : '');
    $stateNames = ['all' => translate('all'), 'open' => translate('tickets_that_are_open'), 'close' => translate('tickets_that_are_closed')];
@endphp
<div class="k-parley__who">
    <header class="k-parley__find">
        <h1>{{ translate('support_tickets') }}</h1>
        <form action="{{ url()->current() }}" method="GET" role="search">
            @foreach (array_diff_key($asked, ['searchValue' => 1]) as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
            <x-k.icon name="search" :size="18" />
            <input type="search" name="searchValue" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_in_the_tickets') }}" aria-label="{{ translate('search_in_the_tickets') }}">
            @if (requestString('searchValue') !== '')<a href="{{ $here(['searchValue' => null]) }}" aria-label="{{ translate('clear') }}"><x-k.icon name="close" :size="15" /></a>@endif
        </form>
        <nav class="k-segments k-parley__states" data-k-segments aria-label="{{ translate('status') }}">
            @foreach ($stateNames as $key => $name)
                <a href="{{ $here(['status' => $key === 'all' ? null : $key]) }}" @if ($key === $state) aria-current="true" class="is-active" @endif>{{ $name }} <span class="k-num">{{ number_format($counts['states'][$key]) }}</span></a>
            @endforeach
        </nav>
        <nav class="k-parley__levels" aria-label="{{ translate('priority') }}">
            @foreach (['urgent' => [4, translate('urgent')], 'high' => [3, translate('high')], 'medium' => [2, translate('medium')], 'low' => [1, translate('low')]] as $key => [$level, $name])
                <a href="{{ $here(['priority' => $key === $urgency ? null : $key]) }}" data-k-level="{{ $level }}" @if ($key === $urgency) aria-current="true" title="{{ translate('tickets_of_every_urgency') }}" @endif>
                    <i aria-hidden="true"></i>{{ $name }}@if ($key === $urgency)<x-k.icon name="close" :size="14" />@endif<span class="k-num">{{ number_format($counts['urgencies'][$key]) }}</span>
                </a>
            @endforeach
        </nav>
    </header>
    @if ($tickets->isEmpty())
        @if ($asked)
            <x-k.empty scene="search_none" :title="translate('no_ticket_like_that')" :text="translate('no_ticket_like_that_try')">
                <x-slot:action><a class="k-btn k-btn--secondary" href="{{ url()->current() }}">{{ translate('show_every_ticket') }}</a></x-slot:action>
            </x-k.empty>
        @else
            <x-k.empty scene="chat" :title="translate('nobody_has_asked_yet')" :text="translate('nobody_has_asked_yet_says')" />
        @endif
    @else
        <ol class="k-parley__list" data-k-list>
            @foreach ($tickets as $one)
                @php
                    $isHere = $ticket && $one['id'] === $ticket['id'];
                    $who = $one->customer;
                    $name = $who ? trim("{$who['f_name']} {$who['l_name']}") : translate('their_account_is_gone');
                    $last = $one->conversations->sortBy('id')->last();
                    $isOurs = (bool) $last?->admin_id;
                    $words = $last ? ($isOurs ? $last->admin_message : $last->customer_message) : $one['description'];
                    $when = $last?->created_at ?? $one['created_at'];
                @endphp
                <li class="k-parley__one {{ $isHere ? 'is-here' : '' }} {{ $isOurs ? '' : 'is-new' }}" data-k-ticket="{{ $one['id'] }}" data-k-state="{{ $one['status'] }}">
                    <a href="{{ route('admin.support-ticket.singleTicket', [$one['id']] + $asked + array_filter(['page' => request('page')])) }}" @if ($isHere) aria-current="true" @endif>
                        <x-k.avatar class="k-face" :name="$name" :src="data_get($who?->image_full_url, 'status') == 200 ? getStorageImages(path: $who->image_full_url, type: 'backend-profile') : null" />
                        <span class="k-parley__name"><bdi>{{ $name }}</bdi>@if ($when)<time datetime="{{ $when->toIso8601String() }}" title="{{ dateForItsReaders($when, 'j F Y, g:i A') }}">{{ dateForItsReaders($when, $when->isToday() ? 'g:i A' : ($when->isCurrentYear() ? 'j M' : 'j M Y')) }}</time>@endif</span>
                        <b dir="auto">{{ $one['subject'] }}</b>
                        <span class="k-parley__first"><i data-k-ours @unless ($isOurs) hidden @endunless><x-k.icon name="check" :size="14" :label="translate('our_answer')" /></i><span dir="auto">{{ filled($words) ? Str::limit($words, 90) : translate('sent_a_picture') }}</span></span>
                        <span class="k-parley__marks">@include('admin-views.support-ticket.partials._urgency', ['priority' => $one['priority']])<span>{{ ucfirst(translateIfKnown(mb_strtolower($one['type']))) }}</span></span>
                    </a>
                    @include('admin-views.support-ticket.partials._state-switch', ['ticket' => $one, 'at' => 'form', 'class' => 'k-parley__tick'])
                </li>
            @endforeach
        </ol>
        @if ($tickets->hasPages())
            <nav class="k-parley__turn" aria-label="{{ translate('pages') }}">
                <a class="k-round" @if ($tickets->previousPageUrl()) href="{{ $tickets->previousPageUrl() }}" @else aria-disabled="true" @endif aria-label="{{ translate('previous') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
                <span class="k-num" dir="ltr">{{ $tickets->currentPage() }} / {{ $tickets->lastPage() }}</span>
                <a class="k-round" @if ($tickets->nextPageUrl()) href="{{ $tickets->nextPageUrl() }}" @else aria-disabled="true" @endif aria-label="{{ translate('next') }}"><x-k.icon name="chevron-end" :size="18" directional /></a>
            </nav>
        @endif
    @endif
</div>
