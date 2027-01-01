{{-- Where the customer's choice of delivery comes to stand once the page is open. Nothing is seen of it while there is nothing to choose. --}}
<x-lk.area name="buying" script />
<section class="lk-brought" data-lk-brought="{{ route('customer.way-of-delivery.index') }}" data-choose="{{ route('customer.way-of-delivery.choose') }}" data-gone="{{ translate('this_way_of_delivery_is_not_offered_any_more') }}" aria-live="polite" hidden></section>
