@use('App\Services\Media\MediaSpecifications')
@php
    $filmGuide = pictureGuide('theme_film');
    $filmsWanted = config('media-specifications.theme_film.largest');
@endphp
{{-- The pictures and the films of the theme: looked through, uploaded, described, cropped into new ones and exchanged in the draft. --}}
<div class="tb-overlay" id="tb-media">
    <div class="tb-dialog ts-media" role="dialog" aria-modal="true" aria-labelledby="ts-media-title">
        <div class="tb-dialog__head">
            <span class="tb-dialog__title" id="ts-media-title" data-film="{{ translate('choose_a_film') }}" data-picture-title="{{ translate('choose_an_image') }}">{{ translate('choose_an_image') }}</span>
            <button type="button" class="tb-icon-btn" data-close aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="ts-media__tools">
            <input type="search" class="tb-input" id="ts-media-search" data-for-pictures="{{ translate('search_pictures_by_description') }}" data-for-films="{{ translate('search_films_by_description') }}" placeholder="{{ translate('search_pictures_by_description') }}" aria-label="{{ translate('search_pictures_by_description') }}">
            <div class="tb-seg" role="group" aria-label="{{ translate('pictures') }}" id="ts-media-shelves">
                <button type="button" data-shelf="" aria-pressed="true">{{ translate('my_pictures') }}</button>
                <button type="button" data-shelf="ready" aria-pressed="false">{{ translate('demonstration_pictures') }}</button>
            </div>
            @if($editable)
                <button type="button" class="tb-icon-btn tb-icon-btn--primary" id="ts-media-add"><x-k.icon name="upload" :size="16" />{{ translate('upload') }}</button>
                <input type="file" data-picture="theme_picture" id="tb-file" accept="{{ $uploadAccept }}" multiple hidden>
                <input type="file" data-picture="theme_film" id="ts-film-file" accept="{{ $filmGuide->accept() }}" hidden>
            @endif
        </div>
        <div class="ts-media__body" id="ts-media-body">
            <div class="ts-media__shelf">
                <div id="ts-media-fits"><x-media-guide for="theme_picture" /></div>
                <div id="ts-films-fit" hidden>
                    <x-media-guide for="theme_film" />
                    @if (MediaSpecifications::serverTakes() < $filmsWanted)
                        <p class="tb-hint ts-media__small">{{ strtr(translate('this_server_takes_files_up_to_so_much_ask_your_hosting_company'), [':now' => "\u{2066}" . round(MediaSpecifications::serverTakes() / 1024, 1) . " MB\u{2069}", ':wanted' => "\u{2066}" . intdiv($filmsWanted, 1024) . " MB\u{2069}"]) }}</p>
                    @endif
                </div>
                <p class="tb-hint" id="ts-media-said" role="status"></p>
                <div class="tb-media-grid" id="tb-media-grid"></div>
                <button type="button" class="tb-icon-btn" id="ts-media-more" hidden>{{ translate('show_more') }}</button>
                @if($editable)
                    <p class="tb-hint" id="ts-media-drop" data-film="{{ translate('drop_a_film_here_to_upload_it') }}" data-picture-title="{{ translate('drop_pictures_here_to_upload_them') }}">{{ translate('drop_pictures_here_to_upload_them') }}</p>
                @endif
            </div>
            <aside class="ts-media__one" id="ts-media-one" hidden>
                <div class="ts-crop" id="ts-crop">
                    <img id="ts-media-picture" alt="">
                    <video id="ts-media-film" muted playsinline controls preload="metadata" hidden></video>
                    <div class="ts-crop__part" id="ts-crop-part" role="slider" tabindex="0" aria-label="{{ translate('part_of_the_picture') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" hidden><i></i></div>
                </div>
                <p class="tb-hint" id="ts-media-facts"></p>
                <p class="tb-hint ts-media__small" id="ts-crop-small" role="status" hidden></p>
                <div id="ts-crop-tools" hidden>
                    <div class="tb-seg" role="group" aria-label="{{ translate('shape') }}">
                        <button type="button" data-shape="" id="ts-crop-fits" aria-pressed="false" hidden>{{ translate('recommended_shape') }} <bdi dir="ltr"></bdi></button>
                        @foreach (['' => translate('free_shape'), '1' => '1:1', '1.3333' => '4:3', '0.75' => '3:4', '0.8' => '4:5', '0.5625' => '9:16', '1.5' => '3:2', '1.7778' => '16:9', '2.3333' => '21:9', '3' => '3:1'] as $shape => $name)
                            <button type="button" data-shape="{{ $shape }}" aria-pressed="{{ $shape === '' ? 'true' : 'false' }}">{{ $name }}</button>
                        @endforeach
                    </div>
                    <p class="tb-hint">{{ translate('drag_the_frame_or_use_the_arrow_keys_with_shift_to_resize') }}</p>
                    <div class="ts-media__actions">
                        <button type="button" class="tb-icon-btn tb-icon-btn--primary" id="ts-crop-save">{{ translate('save_as_a_new_picture') }}</button>
                        <button type="button" class="tb-icon-btn" id="ts-crop-cancel">{{ translate('cancel') }}</button>
                    </div>
                </div>
                <div id="ts-media-work">
                    <div id="ts-media-judged"></div>
                    <button type="button" class="tb-icon-btn tb-icon-btn--primary" id="ts-media-use" data-film="{{ translate('use_this_film') }}" data-picture-title="{{ translate('use_this_picture') }}">{{ translate('use_this_picture') }}</button>
                    @if($editable)
                        <div id="ts-media-ready" hidden>
                            <p class="tb-hint">{{ translate('made_for_this_theme_to_show_it_it_shows_no_real_product_replace_it_with_your_own_before_you_open') }}</p>
                            <button type="button" class="tb-icon-btn" id="ts-media-adopt"><x-k.icon name="copy" :size="16" />{{ translate('copy_to_my_pictures_to_crop_it') }}</button>
                        </div>
                        <div id="ts-media-own">
                        <label for="ts-media-words" id="ts-media-words-label" data-film="{{ translate('what_the_film_shows') }}" data-picture-title="{{ translate('what_the_picture_shows') }}">{{ translate('what_the_picture_shows') }}</label>
                        <input type="text" class="tb-input" id="ts-media-words" maxlength="120">
                        <p class="tb-hint" id="ts-media-read">{{ translate('read_aloud_to_people_who_cannot_see_it_and_written_beside_it_where_it_is_put') }}</p>
                        <p class="tb-hint" id="ts-media-cropped" hidden>{{ translate('this_picture_was_cropped_from_another_one_that_is_still_kept') }}</p>
                        </div>
                        <div class="ts-media__actions">
                            <button type="button" class="tb-icon-btn" id="ts-media-original" hidden><x-k.icon name="undo" :size="16" />{{ translate('go_back_to_the_original_picture') }}</button>
                            <button type="button" class="tb-icon-btn" id="ts-media-crop"><x-k.icon name="crop" :size="16" />{{ translate('crop') }}</button>
                            <button type="button" class="tb-icon-btn" id="ts-media-exchange" hidden>{{ translate('replace_everywhere_in_this_draft') }}</button>
                            <button type="button" class="tb-icon-btn tb-icon-btn--danger" id="ts-media-remove"><x-k.icon name="trash" :size="16" />{{ translate('delete') }}</button>
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</div>
