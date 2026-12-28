{{-- What each way earned is read from the single orders, which are kept for a shorter time than the days; a window that reaches further back says so. --}}
@php
    use App\Services\Analytics\Support\AnalyticsPolicy;

    $kept = app(AnalyticsPolicy::class)->retentionDays(kind: 'event_days');
@endphp
@if (($always ?? false) || $window->days > $kept)
    <p class="k-note">{{ translate('what_each_way_brought_is_known_for_the_last_days') }}: {{ $kept }}</p>
@endif
