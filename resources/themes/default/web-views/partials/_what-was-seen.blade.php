{{-- The market, the currency and the sum in front of the customer: a payment is not started for another. Nothing where the market runs on its old settings. --}}
@if ($waysHere ?? null)<input type="hidden" name="{{ \App\Services\Payments\Doors\StartAtTheDoor::SEEN }}" value="{{ $waysHere->seen() }}">@endif
