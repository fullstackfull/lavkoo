{{-- What the delivery restriction page says about the unified address. Expects $notice (DeliveryRestrictionNotice::forPage), never null. --}}
@use('App\Services\Address\DeliveryRestrictionNotice')
@php
    $warning = $notice['level'] === DeliveryRestrictionNotice::LEVEL_WARNING;
    $text = ! $warning
        ? 'address_zip_banner_info'
        : ($notice['mode_chosen'] === 'off' ? 'address_zip_banner_blocks_mode' : 'address_zip_banner_conflict');
@endphp
<x-k.word :tone="$warning ? 'warning' : 'info'" class="mb-4">
    <div role="alert">
        <p>{{ translate($text) }}</p>
        <p>{{ translate('address_zip_banner_count') }}: <strong>{{ number_format($notice['saudi_without_zip']) }}</strong>
            @if (Route::has('admin.address-system.index'))
                <a class="ms-3" href="{{ route('admin.address-system.index') }}">{{ translate('address_open_address_system') }}</a>
            @endif</p>
    </div>
</x-k.word>
