{{-- What a part of the page is for, and whether visitors see it. The switch is saved with the form it stands in. --}}
<header class="k-invite__head">
    <div>
        <h2>{{ $title }}</h2>
        <p>{{ $lead }}</p>
    </div>
    <label class="k-invite__shown" for="{{ $switch }}">
        <span>{{ translate('it_stands_on_the_page') }}</span>
        <span class="switcher">
            <input
                class="switcher_input custom-modal-plugin"
                type="checkbox" value="1" name="status"
                id="{{ $switch }}"
                data-k-name="{{ translate('it_stands_on_the_page') }}"
                {{ $isShown ? 'checked' : '' }}
                data-modal-type="input-change"
                data-on-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-on.svg') }}"
                data-off-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-off.svg') }}"
                data-on-title="{{ translate('show_this_part_on_the_page') }}"
                data-off-title="{{ translate('take_this_part_off_the_page') }}"
                data-on-message="<p>{{ translate('sellers_see_it_as_soon_as_you_have_saved') }}</p>"
                data-off-message="<p>{{ translate('its_words_and_pictures_stay_here_the_page_leaves_it_out_as_soon_as_you_have_saved') }}</p>"
                data-on-button-text="{{ translate('turn_on') }}"
                data-off-button-text="{{ translate('turn_off') }}">
            <span class="switcher_control"></span>
        </span>
    </label>
</header>
