{{-- How a settlement stands, as the two rings of the name: apart while it is only reckoned, touching while it is looked at, one in the other once it is approved, filled when it is paid. --}}
<span class="k-ringed is-{{ str_replace('_', '-', $status) }}">
    <svg viewBox="0 0 34 20" aria-hidden="true"><circle class="k-ringed__one" cx="10" cy="10" r="7.2" /><circle class="k-ringed__two" cx="24" cy="10" r="7.2" /><path class="k-ringed__over" d="M15.9 14.13A7.2 7.2 0 0 1 10 17.2" /></svg>
    <span>{{ translate($status) }}</span>
</span>
