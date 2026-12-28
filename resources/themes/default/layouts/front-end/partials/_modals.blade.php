@if($web_config['popup_banner'])
    <div class="modal fade lk-popup" id="popup-modal" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ $web_config['company_name'] }}">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
                <div class="lk-popup__picture get-view-by-onclick" data-link="{{ $web_config['popup_banner']['url'] }}">
                    <img alt="" src="{{ getStorageImages(path: $web_config['popup_banner']['photo_full_url'], type: 'banner') }}">
                </div>
            </div>
        </div>
    </div>
@endif
