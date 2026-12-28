{{-- The parts that are there, each with its plug: in, or pulled out. --}}
@if(count($addons) > 0)
    <div class="k-plugs">
        @foreach($addons as $key => $addon)
            @php($addonData = include(base_path($addon.'/Addon/info.php')))
            @php($itsName = ucwords(str_replace('_', ' ', $addonData['name'])))
            <section @class(['k-pane', 'k-plug', 'is-in' => $addonData['is_published'] == 1]) aria-label="{{ $itsName }}">
                <span class="k-plug__band"><x-k.icon name="plug" :size="38" /><img class="k-plug__face" data-k-if-there alt="" loading="lazy" src="{{ isset($addonData['module_name']) ? config(strtolower($addonData['module_name']).'.thumbnail') : dynamicAsset(path: 'public/assets/backend/media/modules-thumb/gateways-thumbnail.webp') }}"></span>
                <div class="k-plug__said">
                    <h2>{{ $itsName }}</h2>
                    <p><i aria-hidden="true"></i>{{ $addonData['is_published'] == 1 ? translate('plugged_in') : translate('pulled_out') }}</p>
                </div>
                <div class="k-plug__ways">
                    @if(config('app.mode') != 'demo')
                        @if ($addonData['is_published'] == 0)
                            <button type="button" class="k-round k-round--small" data-bs-toggle="modal" data-bs-target="#deleteThemeModal_{{ $key }}" aria-label="{{ translate('delete') }}: {{ $itsName }}"><x-k.icon name="trash" :size="17" /></button>
                        @endif
                        <label class="switcher" for="addon-publish-{{ $key }}">
                            <input type="checkbox" id="addon-publish-{{ $key }}" class="switcher_input addon-publish-status addon-publish-status-{{ $key }}" aria-label="{{ $itsName }}"
                                   {{ $addonData['is_published'] == 1 ? 'checked' : '' }} data-bs-toggle="modal" data-bs-target="#shiftThemeModal_{{ $key }}">
                            <span class="switcher_control"></span>
                        </label>
                    @else
                        <label class="switcher {{ getDemoModeFormButton(type: 'class') }}"><input type="checkbox" disabled class="switcher_input" checked aria-label="{{ $itsName }}"><span class="switcher_control"></span></label>
                    @endif
                </div>
            </section>

            @if ($addonData['is_published'] == 0)
                <x-k.dialog id="deleteThemeModal_{{ $key }}" :title="asked(translate('delete_this_part') . ': ' . $itsName)" :lead="translate('its_files_leave_the_server_to_have_it_again_you_would_bring_the_zip_file_once_more')" size="narrow">
                    <form action="{{ route('admin.system-setup.addon.delete') }}" method="post" class="addon-delete-form">
                        @csrf
                        <input type="hidden" name="path" value="{{ $addon }}">
                        <div class="modal-footer">
                            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('leave_it_so') }}</button>
                            <button type="submit" class="k-btn k-btn--danger">{{ translate('delete') }}</button>
                        </div>
                    </form>
                </x-k.dialog>
            @endif

            <x-k.dialog id="shiftThemeModal_{{ $key }}" :title="($addonData['is_published'] ? translate('pull_this_part_out') : translate('plug_this_part_in')) . ': ' . $itsName"
                        :lead="$addonData['is_published'] ? translate('what_it_brought_disappears_from_the_shop_at_once_its_files_and_settings_stay') : translate('what_it_brings_is_there_for_the_shop_at_once')" size="narrow">
                <form action="{{ route('admin.system-setup.addon.publish') }}" method="post" class="addon-publish-form">
                    @csrf
                    <input type="hidden" value="{{ $addon }}" name="path">
                    <div class="modal-footer">
                        <button type="button" data-bs-dismiss="modal" class="k-btn k-btn--secondary">{{ translate('leave_it_so') }}</button>
                        <button type="submit" data-bs-dismiss="modal" class="k-btn k-btn--primary">{{ $addonData['is_published'] ? translate('pull_out') : translate('plug_in') }}</button>
                    </div>
                </form>
            </x-k.dialog>
        @endforeach
    </div>
@else
    <x-k.empty class="k-pane k-plugs__none" scene="shelf" :title="translate('no_part_is_plugged_in')" :text="translate('bring_one_as_a_zip_file_below')" />
@endif
