{{-- What the shop has and how to ask it, the same for a merchant and for the shop of the house: only the check of its state differs, given as $chatDisabled. Who is not signed in is taken to the door first. --}}
<p class="lk-from__counts"><span>{{ translate('reviews') }}: <bdi>{{ $totalReviews }}</bdi></span> <span>{{ translate('products') }}: <bdi>{{ $productsForReview->total() }}</bdi></span></p>
@if (auth('customer')->id())
    <button type="button" class="lk-btn is-quiet" data-toggle="modal" data-target="#chatting_modal" {{ $chatDisabled ? 'disabled' : '' }}><x-lk.icon name="message" />{{ translate('ask_the_shop') }}</button>
@else
    <a class="lk-btn is-quiet" href="{{ route('customer.auth.login') }}"><x-lk.icon name="message" />{{ translate('ask_the_shop') }}</a>
@endif
