@extends('layouts.front-end.app')

@section('title', $title)

@section('content')
    @php($design = $look['card'])
    <x-lk.area name="people" :script="$isEndless" />
    <div class="container lk-people">
        <x-lk.page-head :title="$title" :text="$text" :to="[$title => null]">
            <form method="GET" action="{{ url()->current() }}" role="search" class="lk-people__find">
                <label class="sr-only" for="lk-people-q">{{ translate('search_by_name') }}</label>
                <input id="lk-people-q" type="search" name="q" value="{{ $search }}" maxlength="60" placeholder="{{ translate('search_by_name') }}" dir="auto">
                <button type="submit" class="lk-btn is-small" aria-label="{{ translate('search') }}"><x-lk.icon name="search" /></button>
            </form>
        </x-lk.page-head>

        @if ($mayAskForFollowed)
            <nav class="lk-people__whom lk-chips" aria-label="{{ translate('whom_to_show') }}">
                <a class="lk-chip" href="{{ url()->current() }}" @if (!$followed) aria-current="true" @endif>{{ translate('everybody') }}</a>
                <a class="lk-chip" href="{{ url()->current() }}?followed=1" @if ($followed) aria-current="true" @endif>{{ translate('whom_i_follow') }}</a>
            </nav>
        @endif

        @if ($cards->isEmpty())
            <x-lk.empty :title="$followed && $search === '' ? translate('you_follow_nobody_here_yet') : ($search === '' ? translate('nobody_is_here_yet') : translate('nobody_of_this_name'))">
                <a class="lk-btn is-main" href="{{ $search === '' && !$followed ? route('home') : url()->current() }}">{{ $search === '' && !$followed ? translate('continue_shopping') : translate('see_all') }}</a>
            </x-lk.empty>
        @else
            <div class="lk-people__all is-{{ $design }}" @if ($isEndless) data-lk-endless @endif>
                @foreach ($cards as $card)
                    @include('web-views.profiles._card')
                @endforeach
            </div>
            <x-lk.pager :pages="$cards" />
        @endif
        @if (app(\App\Services\Profiles\Members\PageApplications::class)->areTaken())<p class="lk-asks__door"><a class="lk-btn is-quiet" href="{{ route('profile.apply') }}">{{ translate('ask_for_a_page_of_your_own') }}</a></p>@endif
    </div>
@endsection
