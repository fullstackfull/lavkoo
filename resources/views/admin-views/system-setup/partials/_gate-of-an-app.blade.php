{{-- One app and its two phones: what someone sees whose app is older than the version written beside it. --}}
<form action="{{ route('admin.system-setup.app-settings') }}" method="post" data-k-bench novalidate="novalidate"
      class="k-pane k-sheet k-gate form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
    @csrf
    <input type="hidden" name="type" value="{{ $type }}">
    <x-k.part :title="$app" :lead="$whose" :scene="$scene">
        <div class="k-gate__two">
            @foreach (['for_android' => ['Android', 'Google_Play', 'https://play.google.com/store/apps/…'], 'for_ios' => ['iPhone', 'App_Store', 'https://apps.apple.com/app/…']] as $phone => [$itsName, $itsShop, $example])
                @php $said = $control[$phone] ?? []; @endphp
                <div class="k-gate__one" role="group" aria-label="{{ $app }}, {{ $itsName }}">
                    <div class="k-phone k-gate__phone" aria-hidden="true">
                        <div class="k-phone__screen">
                            <div class="k-gate__open"><img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt="" width="38"><b>{{ translate('every_version_opens') }}</b><i></i><i></i></div>
                            <div class="k-gate__shut" data-k-when="{{ $phone }}[version] {{ $phone }}[status]">
                                <x-k.icon name="download" :size="24" />
                                <b>{{ translate('there_is_a_newer_version') }}</b>
                                <span>{{ translate('this_one_is_older_than') }} <bdi dir="ltr" data-k-mirror="{{ $phone }}[version]">{{ $said['version'] ?? '' }}</bdi></span>
                                <em>{{ translate($itsShop) }}</em>
                            </div>
                        </div>
                    </div>
                    <div class="k-gate__fields">
                        <h3>{{ $itsName }}</h3>
                        @if ($canBeSwitchedOff)
                            {{-- What an unticked box posts: nothing at all, so the 0 stands before it. --}}
                            <input type="hidden" name="{{ $phone }}[status]" value="0">
                            <div class="k-gate__switch">
                                <label for="{{ $phone }}-force-update">{{ translate('hold_back_older_apps') }}</label>
                                <label class="switcher" for="{{ $phone }}-force-update"><input class="switcher_input" type="checkbox" value="1" name="{{ $phone }}[status]" id="{{ $phone }}-force-update" {{ ($said['status'] ?? 1) ? 'checked' : '' }}><span class="switcher_control"></span></label>
                            </div>
                        @else
                            <input type="hidden" name="{{ $phone }}[status]" value="1">
                        @endif
                        <x-k.field class="form-group" :label="translate('lowest_version_that_still_opens')" :for="$type . '-' . $phone . '-version'" required>
                            <input type="text" class="form-control" dir="ltr" id="{{ $type }}-{{ $phone }}-version" name="{{ $phone }}[version]" placeholder="2.1" value="{{ $said['version'] ?? '' }}" data-required-msg="{{ translate('write_the_lowest_version_that_still_opens') }}" required>
                        </x-k.field>
                        <x-k.field class="form-group" :label="translate('its_page_in_the_store')" :for="$type . '-' . $phone . '-link'" :hint="translate('where_the_update_button_leads')" required>
                            <input type="url" class="form-control" dir="ltr" id="{{ $type }}-{{ $phone }}-link" name="{{ $phone }}[link]" placeholder="{{ $example }}" value="{{ $said['link'] ?? '' }}" data-required-msg="{{ translate('write_the_address_of_the_app_in_the_store') }}" required>
                        </x-k.field>
                    </div>
                </div>
            @endforeach
        </div>
    </x-k.part>
    <x-k.save>
        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
    </x-k.save>
</form>
