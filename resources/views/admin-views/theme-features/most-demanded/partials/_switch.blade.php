{{-- Shown or not. A product that is not for sale cannot be shown. --}}
@if (isset($mostDemanded->product->status ) && $mostDemanded->product->status == 1)
    <form action="{{route('admin.most-demanded.status-update') }}" method="post" id="most-demanded{{ $mostDemanded['id'] }}-form" class="most-demanded-status-form">
        @csrf
        <input type="hidden" name="id" value="{{ $mostDemanded['id'] }}">
        <label class="switcher" for="most-demanded{{ $mostDemanded['id'] }}">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="most-demanded{{ $mostDemanded['id'] }}"
                   {{ $mostDemanded['status'] == 1 ? 'checked' : '' }}
                   aria-label="{{ translate('published') }}"
                   data-modal-type="input-change-form"
                   data-modal-form="#most-demanded{{ $mostDemanded['id'] }}-form"
                   data-on-image="{{ $picture }}"
                   data-off-image="{{ $picture }}"
                   data-on-title="{{ translate('Want_to_Turn_ON_Most_Demanded_Product_Status') }}"
                   data-off-title="{{ translate('Want_to_Turn_OFF_Most_Demanded_Product_Status') }}"
                   data-on-message="<p>{{ translate('if_enabled_this_most_demanded_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                   data-off-message="<p>{{ translate('if_disabled_this_most_demanded_product_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                   data-on-button-text="{{ translate('turn_on') }}"
                   data-off-button-text="{{ translate('turn_off') }}">
            <span class="switcher_control"></span>
        </label>
    </form>
@else
    <label class="switcher" title="{{ translate('this_product_is_not_for_sale_now') }}">
        <input type="checkbox" class="switcher_input status" name="status" id="{{ $mostDemanded->id }}" aria-label="{{ translate('published') }}" disabled>
        <span class="switcher_control"></span>
    </label>
@endif
