<div class="modal fade k-dialog k-dialog--narrow" tabindex="-1" role="dialog" id="sitemap-upload-modal" aria-modal="true" aria-labelledby="sitemap-upload-name" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" action="{{ config('app.mode') == 'demo' ? 'javascript:' :  route('admin.seo-settings.sitemap-manual-upload') }}" method="POST" id="xml_file_upload_form" enctype="multipart/form-data" novalidate="novalidate">
            @csrf
            <button type="button" class="k-dialog__close xml_file_upload_close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <header class="k-dialog__head"><h2 id="sitemap-upload-name">{{ translate('publish_a_map_of_your_own') }}</h2><p>{{ translate('if_you_submit_this_file_the_previous_file_will_be_automatically_replaced_by_this_file_in_the_server.') }}</p></header>
            <div class="modal-body" id="xml_file_upload_container">
                <div id="xml-file-upload-placeholder">
                    <label class="k-map__file">
                        <input type="file" data-picture="sitemap_file" name="xml_file" id="xml_file_input" class="visually-hidden" data-required-msg="{{ translate('please_select_a_file') }}" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" accept=".xml">
                        <span class="k-paper-file" data-k-kind="xml" aria-hidden="true">XML</span>
                        <b>{{ translate('upload_your_sitemap_file_here') }}</b>
                    </label>
                    <x-media-guide for="sitemap_file" />
                </div>
                <div id="xml_file_upload_progress" class="d-none k-map__comes">
                    <p><span class="progress-text" data-progress="{{ translate('Uploading') }}" data-complete="{{ translate('Uploaded') }}">0% {{ translate('Uploading') }}...</span>
                        <button type="button" class="k-round k-round--small xml_file_upload_cancel_icon" aria-label="{{ translate('leave_this_file_out') }}"><x-k.icon name="close" :size="14" /></button></p>
                    <div class="progress"><div class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100"></div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="reset" id="xml_file_upload_cancel" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" id="xml_file_upload_submit" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}" disabled>{{ translate('publish_the_map') }}</button>
            </div>
        </form>
    </div>
</div>
