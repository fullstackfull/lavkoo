{{-- A whole and who pays which part of it. Pass $parts, as LetterToAShop::costsOf() counts them. --}}
<div class="k-who-pays">
    <div class="k-who-pays__whole" aria-hidden="true">@foreach ($parts as $part)<i class="is-{{ $part['who'] }}" style="--k-part: {{ $part['weight'] }}"></i>@endforeach</div>
    <ul>
        @foreach ($parts as $part)
            <li class="is-{{ $part['who'] }}"><span>{{ translate($part['who']) }}</span><b class="k-num" data-k-part="{{ $part['who'] }}">{{ $part['written'] }}</b></li>
        @endforeach
    </ul>
</div>
