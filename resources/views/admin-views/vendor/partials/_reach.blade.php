{{-- Ways to reach the person behind a shop. Expects `seller`. --}}
@if ($seller->phone)<a class="k-round k-round--small" href="tel:{{ $seller->phone }}" data-k-tip="{{ $seller->phone }}" aria-label="{{ translate('phone') }}: {{ $seller->phone }}"><x-k.icon name="phone" :size="16" /></a>@endif
<a class="k-round k-round--small" href="mailto:{{ $seller->email }}" data-k-tip="{{ $seller->email }}" aria-label="{{ translate('email') }}: {{ $seller->email }}"><x-k.icon name="mail" :size="16" /></a>
