@props(['to' => []])
{{-- The way back: [words => address], the page itself last and without one. --}}
<nav aria-label="{{ translate('you_are_here') }}" {{ $attributes }}>
    <ol class="lk-trail">
        @foreach (['' => route('home')] + $to as $words => $address)
            <li>@if ($address)<a href="{{ $address }}">{{ $words === '' ? translate('home') : $words }}</a>@else<span aria-current="page" dir="auto">{{ $words }}</span>@endif</li>
        @endforeach
    </ol>
    {!! app(\App\Services\Seo\WhatAPageTellsAMachine::class)->ofTheWayBack(way: [translate('home') => route('home')] + $to) !!}
</nav>
