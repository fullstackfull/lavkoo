{{-- How far one order of a list has come: the small road, with its stations said for whoever hears the page. --}}
@php($road = \App\Services\Storefront\OrderOnItsRoad::byItsState($order))
@if ($order['order_type'] === 'default_type' && $road !== null)
    <x-lk.garden shape="low" :stations="count($road->stations)" :reached="$road->reached" />
    <ol class="lk-unseen" aria-label="{{ translate('track_order') }}">
        @foreach ($road->stations as $position => $station)
            <li @if ($position + 1 === $road->reached) aria-current="step" @endif>{{ $station['name'] }}</li>
        @endforeach
    </ol>
@endif
