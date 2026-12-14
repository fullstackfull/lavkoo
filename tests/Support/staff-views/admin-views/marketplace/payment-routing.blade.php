{{-- Test-only stand-in: the routing rules the screen lists, and the markets its form offers for a new one. --}}
@foreach ($rules as $rule)[rule:{{ $rule->id }} storefront:{{ ($rule->storefront ?? '') === '' ? 'every-market' : $rule->storefront }}]@endforeach
@foreach ($storefronts as $market)[market-option:{{ $market }}]@endforeach
