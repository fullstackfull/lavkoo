@php
    $isMain = $default['value'] == $currency->id;
    $cameWithTheShop = in_array($currency->id, [1, 2, 3, 4, 5, 6, 7]);
    $itsName = \App\Services\Markets\WorldCurrency::nameForItsReaders(code: (string) $currency->code, name: (string) $currency->name, locale: getLanguageCode(country_code: getDefaultLanguage()));
@endphp
{{-- One currency: a coin with its sign, in a hollow of the tray. The one prices are kept in is the large one. --}}
<li @class(['k-coin-place', 'is-main' => $isMain, 'is-off' => !$isMain && $currency->status == 0])>
    <span class="k-coin-place__coin" aria-hidden="true"><b dir="ltr" style="--k-letters: {{ max(2, mb_strlen((string) $currency->symbol)) }}">{{ $currency->symbol }}</b></span>
    <div class="k-coin-place__said">
        @if ($isMain)<p class="k-coin-place__lamp"><x-k.icon name="bulb" :size="15" />{{ translate('the_main_one') }}</p>@endif
        <h3 dir="auto">{{ $itsName }}</h3>
        <p><code>{{ $currency->code }}</code>@if ($itsName !== $currency->name)<bdi>{{ $currency->name }}</bdi>@endif</p>
        @if($currencyModel['value']=='multi_currency' && !$isMain)
            <p class="k-coin-place__rate" dir="ltr">1 {{ getCurrencyCode(type: 'default') }} = <b class="k-num">{{ $currency->exchange_rate }}</b> {{ $currency->code }}</p>
            @if ($currency->updated_at)<p>{{ translate('the_rate_is_from') }} {{ dateForItsReaders(date: $currency->updated_at, format: 'j F Y') }}</p>@endif
        @endif
    </div>
    <div class="k-coin-place__do">
        @if(!$isMain)
            @if(($currency->status == 0) || ($currency->status == 1 && ($digitalPaymentStatus ? $currency->must_required_for_gateway != 1 : 1)))
                @include("admin-views.system-setup.currency._status-button-partial")
            @else
                <button type="button" class="k-coin-place__kept" data-bs-toggle="modal" data-bs-target="#currency-modal{{ $currency['id'] }}" aria-label="{{ translate('this_currency_has_to_stay_on') }}: {{ $itsName }}">
                    <span class="switcher">
                        <input type="checkbox" class="switcher_input" disabled tabindex="-1" id="currency-status{{$currency['id']}}" name="status" value="1" {{$currency->status ? 'checked' : '' }}>
                        <span class="switcher_control"></span>
                    </span>
                    <x-k.icon name="lock" :size="15" />
                </button>
            @endif
        @endif
        <div class="dropdown">
            <button type="button" class="k-round k-round--small" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ translate('more') }}: {{ $itsName }}"><x-k.icon name="more" :size="18" /></button>
            <div class="dropdown-menu dropdown-menu-end">
                @if($default['value'] != $currency->id && $currencyModel['value'] !== 'multi_currency')
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#currencyMainModal{{ $currency->id }}">
                        <x-k.icon name="bulb" :size="16" /> {{ translate('keep_prices_in_it') }}
                    </button>
                @elseif($default['value'] != $currency->id)
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 mark-as-default-currency"
                            data-ajax="{{ route('admin.system-setup.currency.check-currency-update') }}" data-code="{{ $currency->code }}">
                        <x-k.icon name="bulb" :size="16" /> {{ translate('keep_prices_in_it') }}
                    </button>
                @endif
                @if($currency->code != 'USD')
                    <a class="dropdown-item d-flex align-items-center gap-2" role="button" href="#offcanvas-currency-{{ str_replace(' ', '-', $currency->code) }}" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-currency-{{ str_replace(' ', '-', $currency->code) }}">
                        <x-k.icon name="edit" :size="16" /> {{ translate('edit') }}
                    </a>
                @else
                    <p class="k-coin-place__word">{{ translate('the_code_of_the_us_dollar_stays_as_it_is') }}</p>
                @endif
                @if($default['value'] == $currency->id && !in_array($currency->id, [1, 2, 3, 4, 5, 6, 7]))
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 default-currency-delete-alert opacity-50">
                        <x-k.icon name="trash" :size="16" /> {{ translate('delete') }}
                    </button>
                @elseif(!in_array($currency->id, [1, 2, 3, 4, 5, 6, 7]))
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#currencyDeleteModal{{ $currency->id }}">
                        <x-k.icon name="trash" :size="16" /> {{ translate('delete') }}
                    </button>
                @else
                    <p class="k-coin-place__word">{{ translate('comes_with_the_shop_switch_it_off_instead') }}</p>
                @endif
            </div>
        </div>
    </div>
</li>
