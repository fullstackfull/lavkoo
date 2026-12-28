{{-- Whether customers are ASKED for a postcode at all, and beneath it the postcodes that are served: two different questions. --}}
@php($isOnlyInAreas = isset($zipCodeAreaRestrictionStatus) && $zipCodeAreaRestrictionStatus->value == 1)
<section class="k-where" data-k-bench aria-labelledby="where-to-areas">
    <header class="k-where__head">
        <h2 id="where-to-areas">
            <span data-k-when="delivery-available-zip-code-status" @if (!$isOnlyInAreas) hidden @endif>{{ translate('and_only_to_these_postcodes') }}</span>
            <span data-k-when="!delivery-available-zip-code-status" @if ($isOnlyInAreas) hidden @endif>{{ translate('and_to_every_postcode') }}</span>
        </h2>
        <form action="{{ route('admin.business-settings.delivery-zone.zipcode-restriction-status-change') }}" method="post" id="delivery-available-zip-code-status-form" class="no-reload-form">
            @csrf
            <label class="k-where__switch" for="delivery-available-zip-code-status">
                <span>{{ translate('only_to_chosen_postcodes') }}</span>
                <span class="switcher">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="delivery-available-zip-code-status" {{ isset($zipCodeAreaRestrictionStatus) && $zipCodeAreaRestrictionStatus->value == 1 ? 'checked' : '' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#delivery-available-zip-code-status-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/zip-code-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/zip-code-off.png') }}"
                           data-on-title="{{ translate('want_to_Turn_ON_Delivery_Available_Zip_Code_Area') . '?' }}"
                           data-off-title="{{ translate('want_to_Turn_OFF_Delivery_Available_Zip_Code_Area') . '?' }}"
                           data-on-message="<p>{{ translate('if_enabled_deliveries_will_be_available_only_in_the_added_zip_code_areas') }}</p>"
                           data-off-message="<p>{{ translate('if_disabled_there_will_be_no_delivery_restrictions_based_on_zip_code_areas') }}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </span>
            </label>
        </form>
        <p data-k-when="delivery-available-zip-code-status" @if (!$isOnlyInAreas) hidden @endif>{{ translate('an_address_with_another_postcode_is_not_served') }}</p>
        <p data-k-when="!delivery-available-zip-code-status" @if ($isOnlyInAreas) hidden @endif>{{ translate('the_postcodes_below_wait_until_you_switch_this_on') }}</p>
        <form action="{{ route('admin.business-settings.delivery-zone.zipcode-field-status-change') }}" method="post" id="zip-code-field-status-form" class="no-reload-form k-where__ask">
            @csrf
            <label class="k-where__switch" for="zip-code-field-status">
                <span>{{ translate('ask_customers_for_a_zip_code') }}</span>
                <span class="switcher">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="zip-code-field-status" {{ $zipCodeFieldStatus ? 'checked' : '' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#zip-code-field-status-form"
                           data-on-title="{{ translate('want_to_Turn_ON_Zip_Code_Field') }}"
                           data-off-title="{{ translate('want_to_Turn_OFF_Zip_Code_Field') }}"
                           data-on-message="<p>{{ translate('if_disabled_the_zip_field_is_hidden_everywhere_and_never_required') }}</p>"
                           data-off-message="<p>{{ translate('if_disabled_the_zip_field_is_hidden_everywhere_and_never_required') }}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </span>
            </label>
            <p>{{ translate('if_disabled_the_zip_field_is_hidden_everywhere_and_never_required') }}</p>
        </form>
    </header>

    <div class="k-where__sheet" data-k-follows="delivery-available-zip-code-status">
        <div class="k-where__bar">
            <h3>{{ translate('Zip_Code_List') }}: <span class="k-num">{{ $storedZip->total() }}</span></h3>
            <form action="{{ route('admin.business-settings.delivery-zone.index') }}" method="get" class="k-where__seek" role="search">
                <input type="search" class="form-control" placeholder="{{ translate('Search_ZIP_Code') }}" aria-label="{{ translate('Search_ZIP_Code') }}" name="search_zip_code" value="{{ requestString('search_zip_code') }}">
                <button type="submit" class="k-round k-round--small" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="17" /></button>
            </form>
        </div>
        @if (count($storedZip) == 0)
            <x-k.empty scene="search_none" :title="translate('no_zip_code_found')" />
        @else
            <ul class="k-plates">
                @foreach ($storedZip as $zip)
                    <li class="k-numberplate">
                        <b class="k-num" dir="ltr">{{ $zip->zipcode }}</b>
                        @include('admin-views.partials._market-mark-of-a-settings-row', ['row' => $zip])
                        <button type="button" class="k-round k-round--small delete-data" data-id="zip-{{ $zip->id }}" aria-label="{{ translate('delete') }}: {{ $zip->zipcode }}"><x-k.icon name="trash" :size="16" /></button>
                        <form action="{{ route('admin.business-settings.delivery-zone.zip-code-delete', ['id' => $zip->id]) }}" method="post" id="zip-{{ $zip->id }}">
                            @csrf @method('delete')
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $storedZip->links() }}
        <form action="{{ route('admin.business-settings.delivery-zone.add-zip-code') }}" method="post" class="k-where__add form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            @include('admin-views.partials._market-of-a-settings-row', ['table' => 'delivery_zip_codes'])
            <div class="form-group">
                <label class="form-label" for="new-postcodes">{{ translate('zip_code') }}</label>
                <input type="text" class="form-control bootstrap-tags-input" name="zipcode" id="new-postcodes" placeholder="{{ translate('enter_zip_code') }}" data-required-msg="{{ translate('zip_code_is_required') }}" required>
            </div>
            <button type="submit" class="k-btn k-btn--primary zip_code">{{ translate('add') }}</button>
        </form>
    </div>
</section>
