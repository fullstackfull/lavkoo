{{-- The road of one parcel, a stop for every place it comes to. Expects $parcel; $named writes the stops out. --}}
@php
    use App\Services\Fulfillment\RoadOfAParcel;

    $road = RoadOfAParcel::of(parcel: $parcel);
@endphp
<ol @class(['k-ledge', 'is-' . $road['tone'], 'is-named' => $named ?? false]) aria-label="{{ translate(RoadOfAParcel::STOPS[$road['at']]) }}">
    @foreach (RoadOfAParcel::STOPS as $place => $stop)
        <li @class(['is-past' => $place < $road['at'], 'is-here' => $place === $road['at']]) @if ($place === $road['at']) aria-current="step" @endif>@if ($named ?? false)<span>{{ translate($stop) }}</span>@endif</li>
    @endforeach
</ol>
