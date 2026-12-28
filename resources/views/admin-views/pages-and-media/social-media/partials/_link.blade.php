{{-- One mark opened: where it leads, whether it is lit, and taking it away. --}}
<section class="k-found" id="link-{{ $socialMediaLink->id }}" data-k-found hidden aria-labelledby="link-{{ $socialMediaLink->id }}-name">
    <header>
        <h2 id="link-{{ $socialMediaLink->id }}-name">{{ $names[$socialMediaLink->name] ?? $socialMediaLink->name }}</h2>
        <form action="{{route('admin.pages-and-media.social-media-status-update', ['id'=>$socialMediaLink['id']]) }}" method="post" id="social-media-status{{ $socialMediaLink->id }}-form">
            @csrf
            <label for="social-media-status{{ $socialMediaLink->id }}">{{ translate('it_stands_in_the_foot_of_the_shop') }}</label>
            <label class="switcher" for="social-media-status{{ $socialMediaLink->id }}">
                <input
                    class="switcher_input custom-modal-plugin"
                    type="checkbox" value="1" name="status"
                    id="social-media-status{{ $socialMediaLink->id }}"
                    {{ $socialMediaLink->active_status == 1 ? 'checked' : ''}}
                    data-modal-type="input-change-form"
                    data-modal-form="#social-media-status{{ $socialMediaLink->id }}-form"
                    data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-on.png') }}"
                    data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-off.png') }}"
                    data-on-title="{{ translate('light_this_mark') }}: {{ $names[$socialMediaLink->name] ?? $socialMediaLink->name }}"
                    data-off-title="{{ translate('put_this_mark_out') }}: {{ $names[$socialMediaLink->name] ?? $socialMediaLink->name }}"
                    data-on-message="<p>{{ translate('customers_find_it_at_the_foot_of_every_page_of_the_shop') }}</p>"
                    data-off-message="<p>{{ translate('it_leaves_the_foot_of_the_shop_and_its_link_stays_here') }}</p>"
                    data-on-button-text = "{{translate('yes_turn_on')}}"
                    data-off-button-text = "{{translate('yes_turn_off')}}"
                    data-no-button-text = "{{translate('no')}}">
                <span class="switcher_control"></span>
            </label>
        </form>
    </header>
    <form action="{{ route('admin.pages-and-media.social-media-update',  ['id'=>$socialMediaLink['id']]) }}" method="post" class="k-found__link">
        @csrf
        <input type="hidden" name="name" value="{{ $socialMediaLink['name'] }}">
        <x-k.field :label="translate('social_media_link')" :for="'link-of-' . $socialMediaLink->id" required>
            <input type="url" name="link" class="form-control" id="link-of-{{ $socialMediaLink->id }}" value="{{ $socialMediaLink['link'] }}" dir="ltr" placeholder="https://" required>
        </x-k.field>
        <footer>
            <x-k.button icon="trash" data-bs-toggle="modal" :data-bs-target="'#deleteModal' . $socialMediaLink['id']">{{ translate('delete') }}</x-k.button>
            <x-k.button icon="external" :href="$socialMediaLink['link']" target="_blank" rel="noopener">{{ translate('try_the_link') }}</x-k.button>
            <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
        </footer>
    </form>
</section>
