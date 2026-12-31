@extends('layouts.admin.app')

@section('title', translate('All_VAT/TAX_List'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('All_VAT/TAX_List')" :subtitle="translate(\App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled() ? 'every_rate_that_can_stand_on_a_receipt_and_the_markets_whose_orders_carry_it' : 'every_rate_that_can_stand_on_a_receipt')">
            <x-slot:actions>
                @if ($existTaxVatData)
                    <div class="dropdown">
                        <x-k.button icon="download" data-bs-toggle="dropdown" aria-expanded="false">{{ translate('Export') }}</x-k.button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('admin.vat-tax.export', ['type' => 'excel', request()->getQueryString()]) }}">{{ translate('Excel') }}</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.vat-tax.export', ['type' => 'csv', request()->getQueryString()]) }}">{{ translate('CSV') }}</a></li>
                        </ul>
                    </div>
                    <x-k.button variant="primary" icon="plus" data-bs-toggle="offcanvas" data-bs-target="#createVatTaxOffcanvas">{{ translate('Create_Vat/Tax') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @if ($existTaxVatData)
            <form action="{{ url()->current() }}" method="GET" class="k-search k-slips__find" role="search">
                <x-k.icon name="search" :size="16" />
                <input type="search" name="search" class="k-input" placeholder="{{ translate('search_by_tax_name') }}" aria-label="{{ translate('search_by_tax_name') }}" value="{{ request('search') }}">
                <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
            </form>

            <ul class="k-slips">
                @foreach ($vatTaxes as $key => $taxVat)
                    <li @class(['k-slips__one', 'is-off' => $taxVat->is_active != 1])>
                        <header>
                            <h2 dir="auto">{{ $taxVat->name }}</h2>
                            <b class="k-num">{{ percentInFigures(figure: $taxVat->tax_rate) }}</b>
                        </header>
                        @include('taxmodule::6valley.tax.partials._slip', ['rate' => $taxVat->tax_rate, 'says' => $taxVat->name])
                        <p class="k-slips__where">
                            @if (App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled())
                                @forelse ($marketsOfATax[$taxVat->id] ?? [] as $market)
                                    <span><x-k.flag :market="$market" /> {{ App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</span>
                                @empty
                                    <span class="is-none">{{ translate('on_no_order_as_a_whole') }}</span>
                                @endforelse
                            @elseif (!empty($marketsOfATax[$taxVat->id]))
                                <span>{{ translate('tax_is_counted_on_every_order') }}</span>
                            @else
                                <span class="is-none">{{ translate('not_counted_on_whole_orders') }}</span>
                            @endif
                        </p>
                        <footer>
                            <form action="{{ route('admin.vat-tax.status', $taxVat->id) }}"
                                  method="post"
                                  id="vat-tax-{{ $taxVat->id }}-status-form">
                                @csrf
                                <input type="hidden" name="id" value="{{ $taxVat->id }}">
                                <label class="switcher" for="vat-tax-{{ $taxVat->id }}-status">
                                    <input
                                        class="switcher_input custom-modal-plugin"
                                        type="checkbox" value="1" name="is_active"
                                        id="vat-tax-{{ $taxVat->id }}-status" aria-label="{{ translate('Status') }}: {{ $taxVat->name }} {{ percentInFigures(figure: $taxVat->tax_rate) }}"
                                        {{ $taxVat->is_active == 1 ? 'checked' : '' }}
                                        data-modal-type="input-change-form"
                                        data-modal-form="#vat-tax-{{ $taxVat->id }}-status-form"
                                        data-on-title="{{ asked(translate('Turn_ON_The_Status')) }}"
                                        data-off-title="{{ asked(translate('Turn_OFF_The_Status')) }}"
                                        data-on-message="<p>{{ translate('are_you_sure,_do_you_want_to_turn_on_the_vat_status_from_your_system.').' '.translate('it_will_effect_on_tax_calculation_&_report.') }}</p>"
                                        data-off-message="<p>{{ translate('are_you_sure,_do_you_want_to_turn_off_the_vat_status_from_your_system.').' '.translate('it_will_effect_on_tax_calculation_&_report.') }}</p>">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <small>{{ translate('ID') }}: <span class="k-num">{{ $taxVat['id'] }}</span></small>
                            <a class="edit k-round k-round--small" aria-label="{{ translate('Edit') }}" data-k-tip="{{ translate('Edit') }}"
                               data-bs-toggle="offcanvas" href="#editVatTaxOffcanvas-{{ $taxVat->id }}"><x-k.icon name="edit" :size="17" /></a>
                        </footer>
                    </li>
                @endforeach
            </ul>

            @if(count($vatTaxes) === 0)
                <x-k.empty scene="search_none" :title="translate('no_tax_has_this_name_or_rate')">
                    <x-slot:action><x-k.button :href="route('admin.vat-tax.index')">{{ translate('show_all_taxes') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @endif
            <div class="k-pager">{!! $vatTaxes->links() !!}</div>
        @else
            <x-k.empty scene="receipt" :title="translate('currently_you_do_not_have_any_tax')" :text="translate('please_create_new_tax_to_collect_tax.')">
                <x-slot:action><x-k.button variant="primary" data-bs-toggle="offcanvas" data-bs-target="#createVatTaxOffcanvas">{{ translate('Create_Vat/Tax') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif
    </div>

    @include("taxmodule::6valley.tax.partials.vat-tax-create")

    @foreach ($vatTaxes as $key => $vatTax)
        @include("taxmodule::6valley.tax.partials.vat-tax-update", ['vatTax' => $vatTax])
    @endforeach

    @include("taxmodule::6valley.offcanvas._vat-tax-create")
@endsection
