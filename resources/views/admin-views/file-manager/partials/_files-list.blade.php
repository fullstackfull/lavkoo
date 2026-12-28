{{-- One file on the contact sheet, with what can be done with it. --}}
@if(isset($fileItem))
    @php $itsAddress = storageLinkForGallery(path: str_replace('public/','', $fileItem['path']), type: $storage); @endphp
    <figure class="k-print">
        <div class="k-print__face">
            @include('admin-views.file-manager.partials._face-of-a-file', ['file' => $fileItem, 'itsAddress' => $itsAddress])
            <div class="k-print__ways">
                @if($fileItem['type'] == 'image')
                    <button type="button" class="k-round k-round--small view-image-in-modal" data-title="{{ $fileItem['name'] }}" data-src="{{ $itsAddress }}" data-link="{{ $itsAddress }}" data-path="{{ $fileItem['db_path'] }}" aria-label="{{ translate('View') }}: {{ $fileItem['name'] }}"><x-k.icon name="expand" :size="16" /></button>
                @endif
                @if($fileItem['extension'] == 'pdf')
                    <a class="k-round k-round--small" target="_blank" href="{{ $itsAddress }}" aria-label="{{ translate('View') }}: {{ $fileItem['name'] }}"><x-k.icon name="eye" :size="16" /></a>
                @endif
                <button type="button" class="k-round k-round--small copy-path" data-path="{{ $fileItem['db_path'] }}" aria-label="{{ translate('Copy_Path') }}: {{ $fileItem['name'] }}"><x-k.icon name="link" :size="16" /></button>
                <a class="k-round k-round--small file-manager-download" download href="{{ $itsAddress }}" aria-label="{{ translate('Download') }}: {{ $fileItem['name'] }}"><x-k.icon name="download" :size="16" /></a>
            </div>
        </div>
        <figcaption title="{{ $fileItem['name'] }}"><bdi>{{ $fileItem['name'] }}</bdi></figcaption>
    </figure>
@endif
