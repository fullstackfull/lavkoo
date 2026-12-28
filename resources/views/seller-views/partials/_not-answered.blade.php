{{-- One part of a page did not answer: the rest of the page stands, and asking again is one press. --}}
<div class="k-unanswered" role="status">
    <x-k.icon name="cloud" :size="20" />
    <p>{{ $words ?? translate('this_part_did_not_answer') }}</p>
    <a class="k-btn k-btn--secondary k-btn--sm" href="{{ request()->fullUrl() }}">{{ translate('retry') }}</a>
</div>
