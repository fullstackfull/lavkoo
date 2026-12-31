@extends('layouts.front-end.app')

@section('title', $title)

@section('content')
    @php($design = $look['card'])
    <x-lk.area name="people" />
    <div class="container lk-people">
        <x-lk.page-head :title="$title" :text="$text" :to="[$title => null]">
            <form method="GET" action="{{ url()->current() }}" role="search" class="lk-people__find">
                <label class="sr-only" for="lk-people-q">{{ translate('search_by_name') }}</label>
                <input id="lk-people-q" type="search" name="q" value="{{ $search }}" maxlength="60" placeholder="{{ translate('search_by_name') }}" dir="auto">
                <button type="submit" class="lk-btn is-small" aria-label="{{ translate('search') }}"><x-lk.icon name="search" /></button>
            </form>
        </x-lk.page-head>

        @if ($cards->isEmpty())
            <x-lk.empty :title="$search === '' ? translate('nobody_is_here_yet') : translate('nobody_of_this_name')">
                <a class="lk-btn is-main" href="{{ $search === '' ? route('home') : url()->current() }}">{{ $search === '' ? translate('continue_shopping') : translate('see_all') }}</a>
            </x-lk.empty>
        @else
            <div class="lk-people__all is-{{ $design }}">
                @foreach ($cards as $card)
                    @include('web-views.profiles._card')
                @endforeach
            </div>
            <x-lk.pager :pages="$cards" />
        @endif
    </div>
@endsection
