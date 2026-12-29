@extends('layouts.admin.app')

@section('title', translate('App_Builder_Media'))

@section('content')
    <div class="content container-fluid k-studio">
        @include('admin-views.app-builder._nav', ['current' => 'media', 'title' => translate('App_Builder_Media'), 'subtitle' => $theme?->name])

        @if (!$assetsReady)
            <x-k.empty scene="shelf" :title="translate('the_image_table_has_not_been_migrated_yet')"><x-slot:action><code dir="ltr">php artisan migrate</code></x-slot:action></x-k.empty>
        @elseif (!$theme)
            <x-k.empty scene="shelf" :title="translate('create_a_theme_before_uploading_images')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.theme.index') }}">{{ translate('Theme_Management') }}</a></x-slot:action>
            </x-k.empty>
        @else
            {{-- A sheet of contact prints: the first field of the sheet takes the next picture. --}}
            <section class="k-prints" aria-label="{{ translate('images') }}">
                @if ($editable)
                    {{-- The theme's own upload action: the App Builder adds a door, never a second copy of the room behind it. --}}
                    <form action="{{ route('admin.theme.asset.upload') }}" method="post" enctype="multipart/form-data" class="k-prints__new">
                        @csrf
                        <input type="hidden" name="theme_id" value="{{ $theme->id }}">
                        <h2 class="k-title">{{ translate('upload_an_image') }}</h2>
                        <x-k.field :label="translate('image')" for="ab-asset-file" :required="true">
                            <x-k.drop shape="4/3" fit="contain" for="ab-asset-file">
                                <input type="file" data-picture="theme_picture" id="ab-asset-file" name="asset" class="upload-file__input single_file_input" required
                                       accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon">
                            </x-k.drop>
                        </x-k.field>
                        <x-media-guide for="theme_picture" />
                        <x-k.field :label="translate('label')" for="ab-asset-label" :hint="translate('the_file_type_is_verified_from_the_file_contents_not_its_name')">
                            <input type="text" id="ab-asset-label" name="label" class="k-input" maxlength="120" placeholder="{{ translate('for_example_ramadan_banner') }}">
                        </x-k.field>
                        <button type="submit" class="k-btn k-btn--primary k-btn--block">{{ translate('upload') }}</button>
                    </form>
                @else
                    <p class="k-under__said">{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</p>
                @endif
                <div class="k-prints__laid">
                    <p class="k-prints__lead"><b>{{ translate('images') }}: <span class="k-num">{{ $theme->assets->count() }}</span></b> {{ translate('copy_an_image_url_here_and_paste_it_into_any_image_field_in_the_composer') }}</p>
                    <ul class="k-contacts">
                        @forelse ($theme->assets->sortByDesc('id') as $asset)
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
                                    <input type="text" dir="ltr" readonly class="k-input" onfocus="this.select();" value="{{ $asset->url }}" title="{{ translate('copy_this_url_into_an_image_field') }}" aria-label="{{ translate('copy_this_url_into_an_image_field') }}">
                                    <button type="button" class="k-round k-round--small" data-k-copy="{{ $asset->url }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
                                    @if ($editable)
                                        <form action="{{ route('admin.theme.asset.delete') }}" method="post" onsubmit="return confirm('{{ asked(translate('delete_this_image')) }}')">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $asset->id }}">
                                            <button type="submit" class="k-round k-round--small k-round--away" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                                        </form>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="k-contacts__none"><x-k.empty scene="shelf" :title="translate('no_images_uploaded_yet_upload_one_and_its_url_works_in_every_image_field')" /></li>
                        @endforelse
                    </ul>
                </div>
            </section>
        @endif
    </div>
@endsection
