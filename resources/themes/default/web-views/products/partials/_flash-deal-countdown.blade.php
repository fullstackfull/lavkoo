{{-- The offer that is open: its name, the day it ends, a clock, and a candle that stands as high as the time that is left. A deal runs to the end of its last day. Expects $deal. --}}
@php
    $__begins = $deal['start_date'] ? \Carbon\Carbon::parse($deal['start_date']) : now();
    $__ends = \Carbon\Carbon::parse($deal['end_date'])->endOfDay();
    $__left = (int) round(100 * min(1, max(0, now()->diffInSeconds($__ends, false) / max(1, $__begins->diffInSeconds($__ends)))));
    $__photo = $deal['banner'] ? getStorageImages(path: $deal['banner_full_url'], type: 'banner') : null;
@endphp
<x-lk.stage class="lk-evening" :title="$deal['title']" :text="strtr(translate('until_the_end_of_a_day'), [':day' => dateForItsReaders($__ends, 'j F Y')])">
    @include('theme-sections.partials.clock', ['end' => $__ends->getTimestamp()])
    <x-slot:scene>
        @if ($__photo)<img class="lk-evening__photo" src="{{ $__photo }}" width="1200" height="400" alt="" fetchpriority="high">@endif
        <span class="lk-candle" role="img" aria-label="{{ strtr(translate('how_much_of_the_time_is_left'), [':part' => $__left]) }}" style="--left: {{ $__left }}"><i></i></span>
    </x-slot:scene>
</x-lk.stage>
