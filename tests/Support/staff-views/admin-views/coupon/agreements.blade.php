{{-- What the page of the shops' answers was given, so that a test reads the rows and not the layout. --}}
@foreach ($offers as $offer)[coupon:{{ $offer['coupon']?->id }} {{ $offer['terms']->reference }}]
@endforeach
@foreach ($standing as $sellerId => $agreement)[beforehand:{{ $sellerId }}]
@endforeach
[history:{{ $history === null ? 'withheld' : $history->total() }}]
