@if($web_config['popup_banner'])
    @inject('__market', 'App\Services\Storefront\StorefrontPathPrefix')
    <div class="modal fade lk-popup" id="popup-modal" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ $web_config['company_name'] }}">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                <div class="lk-popup__picture get-view-by-onclick" data-link="{{ $__market->linkOnThisPage(link: $web_config['popup_banner']['url']) }}">
                    <img alt="" {{ sizedPicture(getStorageImages(path: $web_config['popup_banner']['photo_full_url'], type: 'banner'), sizes: '(max-width: 767.98px) 100vw, 1200px') }}>
                </div>
            </div>
        </div>
    </div>
@endif
