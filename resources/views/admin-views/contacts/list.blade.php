@extends('layouts.admin.app')

@section('title', translate('letters_of_the_contact_page'))

@php
    use App\Services\Support\Letters;

    $asked = array_filter(['searchValue' => requestString('searchValue'), 'reply' => $answered]);
    $here = static fn (array $change = []): string => url()->current() . (($query = http_build_query(array_filter($change + $asked))) ? "?$query" : '');
@endphp

@section('content')
    <x-k.area name="talk" />
    <div class="content container-fluid">
        <div class="k-letters">
            <header class="k-letters__head">
                <div>
                    <h1>{{ translate('letters_of_the_contact_page') }}</h1>
                    @if ($counts['all'])
                        <p>@if ($counts['unseen']){{ translate('letters_not_read_yet') }}: <b class="k-num">{{ number_format($counts['unseen']) }}</b>@else{{ translate('every_letter_is_read') }}@endif</p>
                    @endif
                </div>
                @if ($counts['all'])
                    <form action="{{ url()->current() }}" method="GET" role="search">
                        @if ($answered)<input type="hidden" name="reply" value="{{ $answered }}">@endif
                        <x-k.icon name="search" :size="18" />
                        <input type="search" name="searchValue" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_in_the_letters') }}" aria-label="{{ translate('search_in_the_letters') }}">
                        @if (requestString('searchValue') !== '')<a href="{{ $here(['searchValue' => null]) }}" aria-label="{{ translate('clear') }}"><x-k.icon name="close" :size="15" /></a>@endif
                    </form>
                    <nav class="k-segments" data-k-segments aria-label="{{ translate('reply_status') }}">
                        @foreach (['all' => translate('all'), Letters::NOT_ANSWERED => translate('letters_not_answered'), Letters::ANSWERED => translate('letters_answered')] as $key => $name)
                            @php $isChosen = $key === ($answered ?? 'all'); @endphp
                            <a href="{{ $here(['reply' => $key === 'all' ? null : $key]) }}" @if ($isChosen) aria-current="true" class="is-active" @endif>{{ $name }} <span class="k-num">{{ number_format($counts[$key]) }}</span></a>
                        @endforeach
                    </nav>
                @endif
            </header>
            @include('admin-views.contacts._table')
        </div>
    </div>
@endsection
