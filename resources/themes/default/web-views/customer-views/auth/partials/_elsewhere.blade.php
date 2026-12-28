@foreach ($web_config['customer_social_login_options'] as $socialLoginServiceKey => $socialLoginService)
    @if ($socialLoginService && $socialLoginServiceKey != 'apple')
        <a class="lk-btn is-line is-wide" href="{{ route('customer.auth.service-login', $socialLoginServiceKey) }}">
            <img alt="" width="22" height="22" src="{{ theme_asset(path: 'public/assets/front-end/img/icons/' . $socialLoginServiceKey . '.png') }}">
            <span class="text">{{ translate($socialLoginServiceKey) }}</span>
        </a>
    @endif
@endforeach
