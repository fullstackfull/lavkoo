{{-- The pictures kept with a theme, on their shelf. <details> needs no script, and the first one stands open. --}}
@foreach ($themes as $theme)
    <details class="k-shelfroom" @if ($loop->first) open @endif>
        <summary><h2 class="k-title">{{ translate('Theme_Images') }}</h2><span class="k-shelfroom__of"><bdi>{{ $theme->name }}</bdi></span><span class="k-num k-shelfroom__count">{{ $theme->assets->count() }}</span><x-k.icon name="chevron-down" :size="18" /></summary>
        <p class="k-shelfroom__lead">{{ translate('upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting') }}</p>
        <div class="k-shelfroom__inside">
            <form action="{{ route('admin.theme.asset.upload') }}" method="post" enctype="multipart/form-data" class="k-shelfroom__new">
                @csrf
                <input type="hidden" name="theme_id" value="{{ $theme->id }}">
                <x-k.field :label="translate('image')" for="asset-file-{{ $theme->id }}" :required="true">
                    <x-k.drop shape="4/3" fit="contain" :for="'asset-file-' . $theme->id">
                        <input type="file" data-picture="theme_picture" id="asset-file-{{ $theme->id }}" name="asset" class="upload-file__input single_file_input" required
                               accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon">
                    </x-k.drop>
                </x-k.field>
                <x-media-guide for="theme_picture" />
                <x-k.field :label="translate('label')" for="asset-label-{{ $theme->id }}" :hint="translate('the_file_type_is_verified_from_the_file_contents_not_its_name')">
                    <input type="text" id="asset-label-{{ $theme->id }}" name="label" class="k-input" maxlength="120" placeholder="{{ translate('for_example_header_logo') }}">
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary k-btn--block">{{ translate('upload') }}</button>
            </form>
            @if ($theme->assets->isEmpty())
                <x-k.empty scene="shelf" :title="translate('no_images_uploaded_for_this_theme_yet')" />
            @else
                <ul class="k-contacts">
                    @foreach ($theme->assets->sortByDesc('id') as $asset)
                        <li class="k-contact">
                            <span class="k-contact__picture">
                                @if ($asset->isFilm())
                                    <video src="{{ $asset->url }}" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true"></video>
                                @else
                                    <img src="{{ $asset->url }}" alt="{{ $asset->label ?? translate('theme_image') }}" loading="lazy" decoding="async">
                                @endif
                            </span>
                            <strong dir="auto" title="{{ $asset->label }}">{{ $asset->label ?? translate('untitled') }}</strong>
                            <small dir="ltr">{{ str($asset->mime_type)->afterLast('/')->before('+')->upper() }} <span class="k-num">{{ $asset->size_for_humans }}</span></small>
                            <span class="k-contact__address">
                                <input type="text" dir="ltr" readonly class="k-input" onfocus="this.select();" value="{{ $asset->url }}" aria-label="{{ translate('copy_this_url_into_a_theme_setting') }}" title="{{ translate('copy_this_url_into_a_theme_setting') }}">
                                <button type="button" class="k-round k-round--small" data-k-copy="{{ $asset->url }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
                                <form action="{{ route('admin.theme.asset.delete') }}" method="post" onsubmit="return confirm('{{ asked(translate('delete_this_image')) }}')">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $asset->id }}">
                                    <button type="submit" class="k-round k-round--small k-round--away" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                                </form>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </details>
@endforeach
