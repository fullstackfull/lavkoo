{{-- Test-only stand-in: the coupons the screen lists, each with the storefront it belongs to. --}}
@foreach ($coupons as $coupon)[coupon:{{ $coupon->id }} market:{{ $coupon->storefront_country ?? 'none' }}]@endforeach
