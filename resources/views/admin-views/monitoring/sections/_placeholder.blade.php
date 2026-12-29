{{--
    A room whose view has not been written yet. It says so plainly: an empty page reads as "there is no data", a much more comforting claim than
    "this is not built".
--}}
<div class="k-mr-unbuilt">
    <x-k.empty icon="settings"
               :title="translate('this_section_is_not_installed_in_this_build')"
               :text="translate('its_data_is_being_collected_the_view_for_it_is_not_part_of_this_release')" />
    @if (!empty($panel) && is_array($panel))
        <x-mon.fold :title="translate('raw_data_for_this_section')">
            <pre class="k-mr-raw" dir="ltr">{{ json_encode(collect($panel)->except('state')->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) }}</pre>
        </x-mon.fold>
    @endif
</div>
