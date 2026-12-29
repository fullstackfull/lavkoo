{{-- Shown at the payment step when the cart will be fulfilled from more than one source. --}}
@php($mixedNotice = app(\App\Services\Fulfillment\MixedProviderNotice::class)->forProducts($cartProductIds ?? []))
@if ($mixedNotice)
    <x-lk.notice role="note" data-mixed-provider-notice>{{ $mixedNotice['message'] }}</x-lk.notice>
@endif
