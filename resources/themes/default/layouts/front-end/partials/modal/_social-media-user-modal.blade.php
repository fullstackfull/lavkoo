@if($user && $user?->login_medium != $socialLoginNewCustomer['login_medium'])
    @php
        $decodedIdentity = base64_decode($identity);
        $atPosition = strpos($decodedIdentity, '@');
        if ($atPosition !== false) {
            $localPart = substr($decodedIdentity, 0, $atPosition);
            $domainPart = substr($decodedIdentity, $atPosition);
            if (strlen($localPart) > 4) {
                $maskedIdentity = substr($localPart, 0, 4) . '****' . $domainPart;
            } else {
                $maskedIdentity = $localPart . $domainPart;
            }
        } else {
            $maskedIdentity = str_repeat('*', strlen($decodedIdentity));
        }
    @endphp
    <div class="modal fade lk-ask social-media-user-modal" id="social-media-user-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="social-media-user-title">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                <span class="lk-ask__face lk-arch"><img alt="" width="104" height="130" src="{{ getStorageImages(path: $user?->image_full_url ?? '', type: 'avatar') }}"></span>
                @if($user)
                    <p class="lk-ask__name">{{ $user?->f_name }} {{ $user?->l_name }}</p>
                @endif
                <h2 class="lk-ask__title" id="social-media-user-title">{{ translate('is_this_you') }}</h2>
                <p>{{ translate('it_looks_like_the_email') }} <bdi dir="ltr">{{ $maskedIdentity }}</bdi> {{ translate('you_entered_has_already_been_used_and_has_an_existing_account') }}</p>
                <div class="lk-ask__do">
                    <button type="button" class="lk-btn is-quiet" data-dismiss="modal">{{ translate('No') }}</button>
                    <button type="button" class="lk-btn is-main get-view-by-onclick" data-link="{{ route('customer.auth.social-login-confirmation', ['identity' => $identity, 'status' => 'approve']) }}">{{ translate('Yes') }}, {{ translate('It’s_Me') }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
