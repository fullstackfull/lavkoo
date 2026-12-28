{{-- What each way earned is read from the single orders, which are kept for a shorter time than the days; a window that reaches further back says so. --}}
@php
    use App\Services\Analytics\Support\AnalyticsPolicy;

    $kept = app(AnalyticsPolicy::class)->retentionDays(kind: 'event_days');
@endphp
@if (($always ?? false) || $window->days > $kept)
    <p class="k-note">{{ translate('amounts_are_known_from_the_single_orders_which_are_kept_this_many_days') }}: <span class="k-num">{{ $kept }}</span></p>
@endif
