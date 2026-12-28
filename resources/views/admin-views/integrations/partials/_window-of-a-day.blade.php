{{-- The 24 hours WhatsApp leaves open after the customer wrote, an hour to a stroke. Pass $hours (how long ago the customer wrote, or null). --}}
@php $isOpen = $hours !== null && $hours <= 24; @endphp
<div class="k-hours {{ $isOpen ? 'is-open' : '' }}">
    <span class="k-hours__strokes" aria-hidden="true">@for ($hour = 0; $hour < 24; $hour++)<i @class(['is-left' => $isOpen && $hour >= $hours])></i>@endfor</span>
    <span class="k-hours__ends"><span>{{ translate('the_customer_writes') }}</span><span>{{ translate('twenty_four_hours_later') }}</span></span>
    @if ($isOpen)
        <p><b>{{ translate('you_may_still_answer_for') }} {{ countOf(of: 'hour', count: max(1, (int) floor(24 - $hours))) }}</b></p>
    @endif
</div>
