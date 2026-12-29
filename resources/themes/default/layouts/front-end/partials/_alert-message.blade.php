<audio id="myAudio" preload="none">
    <source src="{{ dynamicAsset(path: 'public/assets/front-end/sound/notification.mp3') }}" type="audio/mpeg">
</audio>

<div class="alert--container active">
    @if(config('app.mode') == 'demo')
        <div class="alert alert--message-2 alert-dismissible fade show" id="demo-reset-warning">
            <img width="28" class="align-self-start" src="{{ theme_asset(path: 'public/assets/front-end/img/info-2.png') }}" alt="">
            <div class="w--0">
                <h6>{{ translate('warning').'!'}}</h6>
                <span>
                    {{translate('though_it_is_a_demo_site').'.'.translate('_our_system_automatically_reset_after_one_hour_&_that_why_you_logged_out').'.'}}
                </span>
            </div>
            <button type="button" class="close __close position-relative p-0" data-dismiss="alert" aria-label="{{ translate('Close') }}">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    <div class="alert lk-back-again fade show product-restock-stock-alert" role="status">
        <span class="lk-arch"><img class="image" src="" alt="" width="56" height="70"></span>
        <div class="lk-back-again__said">
            <b class="title"></b>
            <span class="message"></span>
            <a href="javascript:" class="lk-btn is-text get-view-by-onclick product-link" data-link="">{{translate('click_to_view')}}</a>
        </div>
        <button type="button" class="lk-window__shut product-restock-stock-close" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" size="18" /></button>
    </div>
</div>
