@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Currency') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseCurrencySetup_01" open>
            <summary>{{ translate('new_currency_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_provides_the_functionality_to_manage_the_list_of_available_currencies_and_to_add_new_currencies.') }}</p>
            <p>{{ translate('adding_a_new_currency_requires_the_specification_of_its_name,_currency_symbol,_currency_code,_and_its_exchange_rate_relative_to_the_default_currency.') }}</p>
        </details>
        <details id="collapseCurrencySetup_02">
            <summary>{{ translate('currency_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_currency_list_provides_functionalities_to_view_information_of_the_currencies,_make_a_currency_the_default,_and_update_the_requisite_information_for_each_currency.') }}</p>
        </details>
        <details id="collapseCurrencySetup_03">
            <summary>{{ translate('switch_a_currency_as_the_default') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_make_a_different_currency_your_default,_you_need_to_update_the_exchange_rate_for_every_other_currency_in_your_list.') }}
            {{ translate('this_is_because_exchange_rates_are_specific_to_each_currency_pairing.') }}</p>
        </details>
    </div>
</div>
