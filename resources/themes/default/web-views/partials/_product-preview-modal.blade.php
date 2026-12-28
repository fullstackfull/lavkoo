<div class="modal fade" id="product-preview-modal" tabindex="-1" role="dialog" aria-label="{{ translate('See_Preview') }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered {{ $previewFileInfo['mime_category'] == 'video' || ($previewFileInfo['mime_category'] == 'document' && $previewFileInfo['mime_type'] == 'application/pdf') ? 'modal-xl' : '' }}" role="document">
        <div class="modal-content">
            <div class="lk-window__head">
                <div><h2 class="lk-window__title" dir="auto">{{ $product->name }}</h2></div>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
            <div class="lk-window__body lk-glimpse">
                @if ($previewFileInfo['mime_category'] == 'video')
                    <video controls><source src="{{ $product->preview_file_full_url['path'] }}" type="video/mp4"></video>
                @elseif ($previewFileInfo['mime_category'] == 'audio')
                    <audio controls><source src="{{ $product->preview_file_full_url['path'] }}" type="{{ $previewFileInfo['mime_type'] }}"></audio>
                @elseif ($previewFileInfo['mime_category'] == 'image')
                    <img src="{{ $product->preview_file_full_url['path'] }}" alt="{{ translate('See_Preview') }}" loading="lazy">
                @elseif ($previewFileInfo['mime_category'] == 'document' && $previewFileInfo['mime_type'] == 'application/pdf')
                    <div class="pdf-preview"><iframe src="{{ $product->preview_file_full_url['path'] }}" title="{{ translate('See_Preview') }}" loading="lazy"></iframe></div>
                @else
                    <div class="lk-glimpse__file">
                        <x-lk.icon name="file" size="54" />
                        <b><bdi>{{ $product->preview_file }}</bdi></b>
                        <small><bdi dir="ltr">{{ $previewFileInfo['sizeReadable'] }}</bdi></small>
                        <a class="lk-btn is-main" href="{{ $product->preview_file_full_url['path'] }}" download><x-lk.icon name="download" />{{ translate('Download_Now') }}</a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
