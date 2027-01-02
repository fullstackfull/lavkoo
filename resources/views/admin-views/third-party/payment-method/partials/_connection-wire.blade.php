{{-- The connection drawn as what it is: two cords between the shop and the provider. Our key goes out on the first, the news of a payment comes back on the
     second, and a plug that is not in its socket is what still has to be done. --}}
@php
    use App\Enums\MyFatoorah\GatewayStatus;

    $isTried = $config['last_test_result'] === 'ok';
    $isRefused = $config['last_test_result'] && !$isTried;
    $steps = [
        [$config['has_api_key'], translate('key_is_saved'), translate('save_the_api_key'), '#myfatoorah-keys'],
        [$config['has_webhook_secret'], translate('webhook_secret_is_saved'), translate('save_the_webhook_secret'), '#myfatoorah-keys'],
        [$isTried, translate('the_connection_was_tried'), $isRefused ? translate('the_last_connection_test_failed') : translate('try_the_connection'), '#myfatoorah-keys'],
        [$config['active'], translate('the_shop_offers_it'), translate('switch_it_on_in_the_shop'), route('admin.third-party.payment-method.index')],
    ];
@endphp
<section class="k-pane k-night k-wire {{ $availability['ready'] ? 'is-ready' : 'is-waiting' }}">
    <header class="k-wire__head">
        <h2 class="k-wire__title">{{ $availability['ready'] ? translate('live_on_your_checkout') : translate('not_taking_payments') }}</h2>
        <p class="k-wire__why">
            {{ translate($availability['reason_key']) }}{{ !$availability['ready'] && $availability['status'] === GatewayStatus::DisabledInAdmin ? (session('direction') === 'rtl' ? '،' : ',') : '' }}
            @if (!$availability['ready'] && $availability['status'] === GatewayStatus::DisabledInAdmin)
                {{ translate('turn_it_on_from_the') }} <a href="{{ route('admin.third-party.payment-method.index') }}">{{ translate('payment_gateways_page') }}</a>.
            @endif
        </p>
    </header>

    <div class="k-wire__line">
        <div class="k-wire__end"><span class="k-wire__sign"><x-k.icon name="store" :size="30" /></span><b dir="auto">{{ getWebConfig('company_name') }}</b></div>
        <div class="k-wire__cords">
            @foreach ([
                ['out', $config['has_api_key'], translate('our_way_to_them'), translate('the_api_key_opens_it')],
                ['back', $config['has_webhook_secret'], translate('their_way_back_to_us'), translate('the_webhook_secret_guards_it')],
            ] as [$way, $isJoined, $name, $opens])
                <a class="k-cord k-cord--{{ $way }} {{ $isJoined ? 'is-joined' : 'is-apart' }}" href="#myfatoorah-keys">
                    <span class="k-cord__name">{{ $name }}</span>
                    <span class="k-cord__line" aria-hidden="true">
                        <i class="k-cord__thread"></i>
                        <svg class="k-cord__plug" viewBox="8 0 76 40" width="76" height="40">
                            <g class="k-cord__socket"><rect x="8" y="7" width="34" height="26" rx="9" /><path d="M32 15h10M32 25h10" /></g>
                            <g class="k-cord__pin"><path d="M44 15h12M44 25h12" /><path class="k-cord__body" d="M56 7h15a13 13 0 0 1 0 26H56z" /></g>
                        </svg>
                        <i class="k-cord__thread"></i>
                    </span>
                    <span class="k-cord__says">{{ $isJoined ? $opens : translate('not_joined_yet') }}</span>
                </a>
            @endforeach
        </div>
        <div class="k-wire__end"><span class="k-wire__sign k-wire__sign--theirs"><img src="{{ dynamicAsset(path: 'public/assets/back-end/img/modal/payment-methods/fatoorah.png') }}" alt=""></span><b>{{ \App\Services\Payments\NameOfAGateway::shown(key: 'myfatoorah') }}</b></div>
    </div>

    <ol class="k-wire__steps">
        @foreach ($steps as [$isDone, $done, $toDo, $where])
            <li class="{{ $isDone ? 'is-done' : 'is-left' }}">
                <span class="k-wire__mark" aria-hidden="true">@if ($isDone)<x-k.icon name="check" :size="13" />@else{{ $loop->iteration }}@endif</span>
                @if ($isDone)<span>{{ $done }}</span>@else<a href="{{ $where }}">{{ $toDo }}</a>@endif
            </li>
        @endforeach
    </ol>
</section>
