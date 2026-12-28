{{-- One brand as its plate on the shelf. A brand that is switched off stands matt. --}}
@php $picture = getStorageImages(path: $brand->image_full_url, type: 'backend-brand'); @endphp
<li class="k-brandplate {{ $brand['status'] ? '' : 'is-matt' }}">
    <a class="k-brandplate__plate" href="{{ route('admin.brand.update', $brand['id']) }}" tabindex="-1" aria-hidden="true"><img src="{{ $picture }}" alt="" loading="lazy"></a>
    <div class="k-brandplate__says">
        <h2 class="k-brandplate__name"><a href="{{ route('admin.brand.update', $brand['id']) }}" dir="auto">{{ $brand['defaultname'] }}</a></h2>
        <p>{{ translate('products') }}: <b class="k-num">{{ number_format($brand['brand_all_products_count']) }}</b></p>
        <p>{{ translate('orders') }}: <b class="k-num">{{ number_format($brand['order_lines_count']) }}</b></p>
    </div>
    <div class="k-brandplate__ways">
        <form action="{{ route('admin.brand.status-update') }}" method="post" id="brand-status{{ $brand['id'] }}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{ $brand['id'] }}">
            <label class="switcher" for="brand-status{{ $brand['id'] }}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="brand-status{{ $brand['id'] }}" {{ $brand['status'] == 1 ? 'checked' : '' }}
                       aria-label="{{ translate('seen_in_the_shop') }}: {{ $brand['defaultname'] }}"
                       data-modal-type="input-change-form" data-reload="true" data-modal-form="#brand-status{{ $brand['id'] }}-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/brand-status-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/brand-status-off.png') }}"
                       data-on-title="{{ translate('show_the_brand') }}: {{ $brand['defaultname'] }}"
                       data-off-title="{{ translate('hide_the_brand') }}: {{ $brand['defaultname'] }}"
                       data-on-message="<p>{{ translate('if_enabled_this_brand_will_be_available_on_the_website_and_customer_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_brand_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}" data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
        <button type="button" class="k-round k-round--small" data-bs-toggle="offcanvas" data-bs-target="#k-brand-about" data-k-reads="{{ $brand['id'] }}" aria-label="{{ translate('View') }}: {{ $brand['defaultname'] }}" data-k-tip="{{ translate('View') }}"><x-k.icon name="eye" :size="16" /></button>
        <a class="k-round k-round--small" href="{{ route('admin.brand.update', $brand['id']) }}" aria-label="{{ translate('Edit') }}: {{ $brand['defaultname'] }}" data-k-tip="{{ translate('Edit') }}" data-k-edit><x-k.icon name="edit" :size="16" /></a>
        <button type="button" class="k-round k-round--small k-leave" data-bs-toggle="modal" data-bs-target="#k-leaving" data-k-leave="{{ $brand['id'] }}"
                data-name="{{ $brand['defaultname'] }}" data-picture="{{ $picture }}" data-products="{{ $brand['brand_all_products_count'] }}"
                aria-label="{{ translate('delete') }}: {{ $brand['defaultname'] }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
    </div>
    <template data-k-about="{{ $brand['id'] }}">@include('admin-views.brand.partials._about')</template>
</li>
