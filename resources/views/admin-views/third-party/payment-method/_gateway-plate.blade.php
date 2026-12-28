{{-- One gateway on its plate: linked rings while it takes payments, rings apart until its keys are there. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $state = match (true) {
        in_array($gateway->key_name, $brokenGateways, true) => 'broken',
        in_array($gateway->key_name, $rehearsingGateways, true) => 'rehearsing',
        !$gatewayReadyToUse => 'waiting',
        $gateway['is_active'] != 1 => 'off',
        $collectsIn === [] => 'nowhere',
        default => 'working',
    };
    $says = [
        'broken' => translate('this_gateway_is_on_and_a_key_is_missing'),
        'rehearsing' => translate('this_gateway_rehearses_and_no_money_moves'),
        'waiting' => translate('this_gateway_waits_for_its_keys'),
        'off' => translate('this_gateway_is_ready_and_switched_off'),
        'nowhere' => translate('no_open_market_uses_a_currency_it_takes'),
        'working' => translate('this_gateway_takes_payments'),
    ][$state];
@endphp
<x-k.plate class="payment-gateway-cards k-gate is-{{ $state }}" :name="$gatewayName" :logo="$gatewayImgPath" :lit="in_array($state, ['working', 'rehearsing'], true)">
    <x-slot:face><x-k.icon name="card" :size="40" /></x-slot:face>
    <x-slot:sign>
        <x-k.scene class="k-gate__rings" :name="in_array($state, ['waiting', 'broken'], true) ? 'rings_apart' : 'rings'" :height="38" />
        @if ($gateway->mode === 'test')<span class="k-gate__trial">{{ translate('on_trial') }}</span>@endif
    </x-slot:sign>
    <x-slot:beside>
        @if(($gateway->is_active == 0 && $gateway->is_enabled_to_use) || ($gateway->is_active == 1))
            @if(!$gatewayReadyToUse)
                <label class="switcher" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-{{ $gateway->key_name }}">
                    <input class="switcher_input" type="checkbox" value="1" name="status" aria-label="{{ $gatewayName }}" disabled>
                    <span class="switcher_control"></span>
                </label>
            @else
                <form action="{{ route('admin.third-party.payment-method.payment-status') }}" method="post" id="payment-{{ $gateway->key_name}}-status-form">
                    @csrf
                    <input name="key_name" value="{{ $gateway->key_name }}" hidden>
                    <x-k.step-up :id="'payment-switch-' . $gateway->key_name" action="integration_switch" dialog />
                    <label class="switcher" for="payment-{{ $gateway->key_name}}-status">
                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                               id="payment-{{ $gateway->key_name }}-status" aria-label="{{ $gatewayName }}"
                               {{ $gateway['is_active'] == 1 ? 'checked' : '' }}
                               data-modal-type="input-change-form"
                               data-modal-form="#payment-{{ $gateway->key_name}}-status-form"
                               data-on-image="{{ $gatewayImgPath }}"
                               data-off-image="{{ $gatewayImgPath }}"
                               data-on-title="{{ translate('want_to_Turn_ON_') }}{{ $gatewayName }}{{ translate('_as_the_Digital_Payment_method').$questionMark}}"
                               data-off-title="{{ translate('want_to_Turn_OFF_') }}{{ $gatewayName }}{{ translate('_as_the_Digital_Payment_method').$questionMark}}"
                               data-on-message="<p>{{ translate('if_enabled_customers_can_use_this_payment_method') }}</p>"
                               data-off-message="<p>{{ translate('if_disabled_this_payment_method_will_be_hidden_from_the_checkout_page') }}</p>">
                        <span class="switcher_control"></span>
                    </label>
                </form>
            @endif
        @else
            <label class="switcher" data-bs-toggle="modal" data-bs-target="#gateway-modal-{{ $gateway['key_name'] }}">
                <input class="switcher_input" type="checkbox" name="status" value="1" id="{{ $gateway->key_name}}" aria-label="{{ $gatewayName }}" {{ $gateway['is_active'] == 1?'checked':''}} data-modal-id="toggle-modal" data-toggle-id="{{ $gateway->key_name}}" disabled>
                <span class="switcher_control"></span>
            </label>
        @endif
    </x-slot:beside>
    <p class="k-gate__state">{{ $says }}</p>
    <div class="k-gate__foot">
        {{-- MyFatoorah keeps its credentials on its own page: the shared form writes the same values into both the live and the test
             blob and stores them in the clear, which cannot hold a sandbox key and a production key side by side. --}}
        @if($gateway->key_name === 'fatoorah')
            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.third-party.payment-method.myfatoorah.index') }}"><x-k.icon name="key" :size="15" />{{ translate('keys_and_look') }}</a>
        @else
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="offcanvas" data-bs-target="#offcanvas-{{ $gateway->key_name }}"><x-k.icon name="key" :size="15" />{{ translate('keys_and_look') }}</button>
        @endif
        @if ($collectsIn !== [])
            <span class="k-gate__markets" role="img" aria-label="{{ translate('it_collects_in') }} {{ implode(', ', array_map(StorefrontChoice::nameOf(...), $collectsIn)) }}" data-k-tip="{{ translate('it_collects_in') }} {{ implode(', ', array_map(StorefrontChoice::nameOf(...), $collectsIn)) }}">
                @foreach (array_slice($collectsIn, 0, 4) as $market)<img src="{{ dynamicAsset(path: 'public/assets/front-end/img/flags/' . strtolower(substr($market, 0, 2)) . '.png') }}" alt="" width="22" height="22" loading="lazy">@endforeach
                @if (count($collectsIn) > 4)<b class="k-num">+{{ count($collectsIn) - 4 }}</b>@endif
            </span>
        @endif
    </div>
</x-k.plate>
