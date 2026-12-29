{{-- The two halves of one thought: what is nearly empty, and who waits for it. Expects `open` (bottles, people), `askedAgain`, and `nearlyEmpty` where it is known. --}}
<x-k.way :label="translate('what_runs_out')">
    <x-k.way-to :href="route('vendor.products.stock-limit-list')" :open="$open === 'bottles'">{{ translate('running_out') }}@isset($nearlyEmpty): <span class="k-num">{{ number_format($nearlyEmpty) }}</span>@endisset</x-k.way-to>
    <x-k.way-to :href="route('vendor.products.request-restock-list')" :open="$open === 'people'">{{ translate('asked_for_again_by_customers') }}: <span class="k-num">{{ number_format($askedAgain) }}</span></x-k.way-to>
</x-k.way>
