{{-- What a list is narrowed to, each of it taken off by itself. --}}
@foreach ($filters->chips() as $chip)
    <x-k.chip :key="$chip['label']" :without="$chip['removeUrl']">{{ $chip['value'] }}</x-k.chip>
@endforeach
<a class="k-btn k-btn--ghost k-btn--sm" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all') }}</a>
