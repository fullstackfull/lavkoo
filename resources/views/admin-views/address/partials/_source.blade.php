{{-- Where a line of the catalogue came from, in words; the name its file gives it stays behind them. A source nobody named is shown as it is written. Expects $source. --}}
@use('App\Services\Address\AddressCatalogEditor')
@use('App\Services\Address\SplLookupsConverter')
@php
    $named = match ($source) {
        AddressCatalogEditor::ADMIN_SOURCE => translate('address_source_admin'),
        'nad_snapshot_2022', SplLookupsConverter::SOURCE => translate('address_source_national_address'),
        SplLookupsConverter::ALIASES_SOURCE => translate('address_source_collected_names'),
        'manual' => translate('entered_by_hand'),
        default => null,
    };
@endphp
@if ($named === null)<bdi dir="ltr">{{ $source }}</bdi>@else<span data-k-tip="{{ $source }}">{{ $named }}</span>@endif
