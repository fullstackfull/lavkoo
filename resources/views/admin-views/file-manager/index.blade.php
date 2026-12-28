@extends('layouts.admin.app')

@section('title', translate('file_manager'))

@section('content')
    @php $isAtTheTop = !request('targetFolder') || base64_decode(request('targetFolder')) == '/' || base64_decode(request('targetFolder')) == 'public'; @endphp
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('file_manager')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--secondary modalTrigger" data-bs-toggle="offcanvas" data-bs-target="#offcanvasZipUpload"><x-k.icon name="archive" :size="18" />{{ translate('add_a_zip_file') }}</button>
                <button type="button" class="k-btn k-btn--primary modalTrigger" data-bs-toggle="offcanvas" data-bs-target="#offcanvasImageUpload"><x-k.icon name="upload" :size="18" />{{ translate('add_pictures') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @if($storageConnectionType == 's3')
            <x-k.way :label="translate('where_the_files_lie')">
                <x-k.way-to :href="route('admin.system-setup.file-manager.index', ['storage' => 'public'])" :open="$storage == 'public'">{{ translate('on_this_server') }}</x-k.way-to>
                <x-k.way-to :href="route('admin.system-setup.file-manager.index', ['storage' => 's3'])" :open="$storage == 's3'">{{ translate('s3_storage') }}</x-k.way-to>
            </x-k.way>
        @endif

        <section class="k-pane k-sheet k-files">
            <header class="k-files__head">
                <nav class="k-files__trail" aria-label="{{ translate('where_you_are') }}">
                    @foreach ($breadcrumb as $item)
                        <a href="{{ route('admin.system-setup.file-manager.index', ['storage' => request('storage', 'public'), 'targetFolder' => $item['path']]) }}" @if ($loop->last) aria-current="page" @endif>
                            @if ($loop->first)<x-k.icon name="home" :size="17" />{{ translate('all_folders') }}@else{{ $item['name'] }}@endif
                        </a>
                        @if (count($breadcrumb) > 1 && !$loop->last)<x-k.icon name="chevron-end" :size="14" :directional="true" />@endif
                    @endforeach
                    <small>{{ translate('things_in_here') }}: <bdi id="itemCount">{{ $allItemList->total() }}</bdi></small>
                </nav>
                <form action="{{ url()->current() }}" method="get" class="k-search">
                    <x-k.icon name="search" :size="17" />
                    <input type="search" name="search" class="k-input" value="{{ requestString('search') }}" placeholder="{{ translate('Search_with_item_name') }}" aria-label="{{ translate('Search_with_item_name') }}">
                    <input name="targetFolder" value="{{ requestString('targetFolder') }}" hidden data-value="{{ base64_decode(request('targetFolder', '')) }}">
                    <input name="storage" value="{{ requestString('storage', 'public') }}" hidden>
                    <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
                </form>
            </header>

            @if (count($allItemList) <= 0)
                <x-k.empty scene="{{ requestString('search') !== '' ? 'search_none' : 'shelf' }}" :title="requestString('search') !== '' ? translate('nothing_here_has_this_name') : translate('this_folder_is_empty')">
                    @if (requestString('search') !== '')
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.system-setup.file-manager.index', ['storage' => request('storage', 'public'), 'targetFolder' => requestString('targetFolder')]) }}">{{ translate('show_everything_again') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @else
                @php [$folders, $files] = collect($allItemList->items())->partition(fn ($one): bool => strtolower($one['type']) === 'folder'); @endphp
                @if ($folders->isNotEmpty())
                    <div class="k-files__folders">
                        @foreach ($folders as $singleItem)
                            @include("admin-views.file-manager.partials._folders-list", ['folderItem' => $singleItem, 'storageType' => request('storage', 'public')])
                        @endforeach
                    </div>
                @endif
                @if ($files->isNotEmpty())
                    <div class="k-files__sheet">
                        @foreach ($files as $singleItem)
                            @include("admin-views.file-manager.partials._files-list", ['fileItem' => $singleItem, 'storageType' => request('storage', 'public')])
                        @endforeach
                    </div>
                @endif
                <div class="k-files__pages">{!! $allItemList->links() !!}</div>
            @endif
        </section>

        @if (count($recentFiles) > 0 && $isAtTheTop)
            <section class="k-pane k-sheet k-latest">
                <h2>{{ translate('the_last_ten_that_came_in') }}</h2>
                <ol>
                    @foreach ($recentFiles as $recentFile)
                        @php $itsAddress = storageLinkForGallery(path: str_replace('public/','', $recentFile['path']), type: $storage); @endphp
                        <li>
                            <span class="k-latest__face">@include('admin-views.file-manager.partials._face-of-a-file', ['file' => $recentFile, 'itsAddress' => $itsAddress])</span>
                            <b title="{{ $recentFile['name'] }}"><bdi>{{ $recentFile['name'] }}</bdi></b>
                            <small>{{ $recentFile['last_modified']->diffForHumans() }}<bdi dir="ltr">{{ $recentFile['size'] }}</bdi></small>
                            <span class="k-latest__ways">
                                @if($recentFile['type'] == 'image')
                                    <button type="button" class="k-round k-round--small view-image-in-modal" data-title="{{ $recentFile['name'] }}" data-src="{{ $itsAddress }}" data-link="{{ $itsAddress }}" data-path="{{ $recentFile['db_path'] }}" aria-label="{{ translate('View') }}: {{ $recentFile['name'] }}"><x-k.icon name="eye" :size="16" /></button>
                                @endif
                                @if($recentFile['extension'] == 'pdf')
                                    <a class="k-round k-round--small" target="_blank" href="{{ $itsAddress }}" aria-label="{{ translate('View') }}: {{ $recentFile['name'] }}"><x-k.icon name="eye" :size="16" /></a>
                                @endif
                                <a download class="k-round k-round--small" href="{{ $itsAddress }}" aria-label="{{ translate('Download') }}: {{ $recentFile['name'] }}"><x-k.icon name="download" :size="16" /></a>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if($storage == 'public')
            <p class="k-files__where"><x-k.icon name="server" :size="18" />{{ translate('all_of_this_lies_on_the_server_of_the_shop') }} <a href="{{ route('admin.third-party.storage-connection-settings.index') }}" target="_blank">{{ translate('keep_the_files_elsewhere') }}</a></p>
        @endif

        @include("admin-views.file-manager.partials._upload-offcanvas", ['storage' => $storage])
    </div>
    <span id="get-file-copy-success-message" data-success="{{ translate('file_path_copied_successfully') }}"></span>

    @include("layouts.admin.partials.offcanvas._gallery-setup")
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/admin/file-manager.js') }}"></script>
@endpush
