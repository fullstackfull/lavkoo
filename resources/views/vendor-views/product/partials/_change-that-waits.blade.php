{{-- What a seller asked to change on a product that is on sale, and where it stands. Expects `change` and `isOnTheForm`, whether the form below is filled with it. --}}
@php
    use App\Models\ProductChange;
    use App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt;

    $isWaiting = $change->state === ProductChange::WAITING;
    $parts = sideBySide(array_values(array_intersect_key(TheChangeAsItsSellerReadsIt::words(), $change->after)));
@endphp
<div @class(['k-asked-for', 'is-refused' => !$isWaiting]) role="status">
    <x-k.icon :name="$isWaiting ? 'clock' : 'undo'" :size="18" />
    <div>
        <b>{{ $isWaiting ? translate('your_change_waits_for_the_platform') : translate('your_change_was_refused') }}: {{ $parts }}</b>
        @if (!$isWaiting && $change->reason)<q dir="auto">{{ $change->reason }}</q>@endif
        <p>{{ match (true) { $isWaiting && $isOnTheForm => translate('the_form_shows_it_as_you_sent_it_customers_see_the_product_as_it_was'), $isOnTheForm => translate('put_it_right_and_save_it_then_it_is_looked_at_again'), default => translate('customers_see_the_product_as_it_was') } }}</p>
    </div>
    @if ($isWaiting)
        <form method="post" action="{{ route('vendor.products.take-back-the-change', ['id' => $change->product_id]) }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm">{{ translate('take_the_change_back') }}</button></form>
    @elseif (!$isOnTheForm)
        <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('vendor.products.update', ['id' => $change->product_id, 'again' => 1]) }}">{{ translate('put_it_right') }}</a>
    @endif
</div>
