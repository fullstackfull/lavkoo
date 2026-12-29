{{-- The door of the shop as a customer finds it, with the ways that are on. --}}
@use('App\Services\Storefront\HomeCountry')
<x-k.look :title="translate('what_a_customer_finds_at_the_door')">
    <div class="k-phone k-doorway" aria-hidden="true">
        <div class="k-phone__screen">
            <div class="k-doorway__page">
                <img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt="" width="54">
                <b class="k-doorway__name">{{ translate('sign_in') }}</b>
                <div data-k-when="manual_login">
                    <i class="k-doorway__field">{{ translate('email_or_phone') }}</i>
                    <i class="k-doorway__field">{{ translate('password') }}<s>••••••</s></i>
                    <i class="k-doorway__go">{{ translate('sign_in') }}</i>
                </div>
                <span class="k-doorway__or" data-k-when="manual_login otp_login">{{ translate('or') }}</span>
                <div data-k-when="otp_login">
                    <i class="k-doorway__field"><bdi dir="ltr">+{{ HomeCountry::diallingCode() }} {{ implode(' ', mb_str_split(HomeCountry::numberLike(hidden: '•'), 3)) }}</bdi></i>
                    <i class="k-doorway__go is-quiet">{{ translate('send_me_a_code') }}</i>
                </div>
                <div class="k-doorway__houses" data-k-when="social_login">
                    @foreach (['google' => 'google-logo.png', 'facebook' => 'facebook-logo.png', 'apple' => 'apple-logo.png'] as $house => $itsMark)
                        <i data-k-when="{{ $house }}_login"><img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/' . $itsMark) }}" width="20" height="20" alt=""></i>
                    @endforeach
                </div>
                <p class="k-doorway__shut" data-k-when="!manual_login !otp_login !social_login"><x-k.icon name="lock" :size="22" />{{ translate('no_door_is_open') }}</p>
            </div>
        </div>
    </div>
</x-k.look>
