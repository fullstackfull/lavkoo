<div class="modal fade" id="social-share-modal" tabindex="-1" role="dialog" aria-labelledby="social-share-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="lk-window__head">
                <div><h2 class="lk-window__title" id="social-share-title">{{ translate('Share_this_link_via') }}</h2></div>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
            <div class="lk-window__body">
                @include('layouts.front-end.partials.modal._share-ways')
            </div>
        </div>
    </div>
</div>
