{{-- The road of one parcel, drawn from the shop to the door, with the parcel standing where it came to. Expects $parcel. --}}
@php
    use App\Enums\Fulfillment\FulfillmentStatus;
    use App\Services\Fulfillment\RoadOfAParcel;

    ['at' => $at, 'tone' => $tone] = RoadOfAParcel::of(parcel: $parcel);
    $isGone = $tone === 'gone';
    $scenes = ['parcel_open', 'parcel', 'parcel_pack', 'van_drive', 'door', 'door_open'];
    $leftOn = $isGone ? $parcel->{$parcel->status === FulfillmentStatus::Returned ? 'returned_at' : 'cancelled_at'} : null;
@endphp
<div class="k-journey k-parcel__way">
    <div @class(['k-road', 'has-left' => $isGone]) data-k-road data-k-road-at="{{ $at }}" style="--k-stops:{{ count(RoadOfAParcel::STOPS) }}">
        <ol class="k-road__stops">
            @foreach (RoadOfAParcel::STOPS as $place => $stop)
                @php $day = $place <= $at && isset(RoadOfAParcel::DAYS[$place]) ? $parcel->{RoadOfAParcel::DAYS[$place]} : null; @endphp
                <li @class(['k-road__stop k-parcel__stop', 'is-here' => $place === $at, 'is-ahead' => $place > $at]) @if ($place === $at) aria-current="step" @endif>
                    @if ($place === $at)<x-k.scene :name="$isGone ? 'candle_out' : $scenes[$place]" :height="74" class="k-parcel__picture" />@endif
                    <i class="k-road__mark" aria-hidden="true"></i>
                    <span class="k-parcel__stop-said">
                        <b class="is-named">{{ translate($stop) }}</b>
                        @if ($day)<time datetime="{{ $day->toIso8601String() }}"><span>{{ dateForItsReaders($day, 'j F') }}</span> <span>{{ dateForItsReaders($day, 'g:i A') }}</span></time>@endif
                    </span>
                </li>
            @endforeach
        </ol>
        @if ($isGone)
            <ul class="k-road__exits">
                <li class="k-road__exit" data-after="{{ $at }}" style="--k-after:{{ $at }}">
                    <i class="k-road__mark" aria-hidden="true"></i>
                    <strong>{{ translate($parcel->status->labelKey()) }} @if ($leftOn)<time datetime="{{ $leftOn->toIso8601String() }}">{{ dateForItsReaders($leftOn, 'j M, g:i A') }}</time>@endif</strong>
                </li>
            </ul>
        @endif
    </div>
</div>
