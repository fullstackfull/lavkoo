{{-- The poster that grows beside the form: the picture, the title, and the clock with the days that were chosen. Pass $deal, null for a new one. --}}
@php $banner = $deal ? getStorageImages(path: $deal->banner_full_url, type: 'backend-basic') : ''; @endphp
<x-k.look :note="translate('the_clock_counts_down_to_the_last_minute_of_the_last_day')">
    <div class="k-poster k-poster--made" data-k-made style="--k-gone:0;--k-own:{{ $deal['background_color'] ?? '#0b3b2a' }}">
        <img class="k-poster__picture" data-k-mirror-picture="image" src="{{ $banner }}" alt="" @if (!$banner) hidden @endif>
        <div class="k-ring">
            <svg viewBox="0 0 200 200" aria-hidden="true"><circle class="k-ring__hours" cx="100" cy="100" r="92" pathLength="120" /><circle class="k-ring__way" cx="100" cy="100" r="80" /><circle class="k-ring__left" cx="100" cy="100" r="80" pathLength="100" /></svg>
            <p><span>{{ translate('days') }}</span><b class="k-num" data-k-days-long>–</b></p>
        </div>
        <div class="k-poster__said">
            <h2 dir="auto" data-k-mirror="title" data-k-empty="{{ translate('the_name_of_the_deal') }}"></h2>
            <p data-k-when="start_date end_date" hidden><span data-k-mirror="start_date" data-k-mirror-as="day"></span> – <span data-k-mirror="end_date" data-k-mirror-as="day"></span></p>
        </div>
    </div>
</x-k.look>
