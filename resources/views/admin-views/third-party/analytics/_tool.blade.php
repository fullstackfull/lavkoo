{{-- One house that counts visits, on one line: its mark, whether it counts, the number it knows the shop by, and its switch. --}}
@php $isActive = $script?->is_active == 1; $isKnown = filled($script?->script_id); @endphp
<form action="{{ config('app.mode') != 'demo' ? route('admin.third-party.analytics-update') : 'javascript:' }}" method="post" enctype="multipart/form-data" id="{{ $tool['slug'] }}-status-form" @class(['k-tool', 'is-on' => $isActive])>
    @csrf
    @include('admin-views.third-party.analytics._market-field')
    <input type="hidden" name="type" value="{{ $tool['type'] }}">
    <span class="k-tool__mark" id="tool-{{ $tool['slug'] }}"><img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/' . $tool['mark']) }}" alt="">@isset($tool['sign'])<x-k.icon :name="$tool['sign']" :size="14" />@endisset</span>
    <div class="k-tool__name">
        <h3><bdi>{{ $tool['name'] }}</bdi></h3>
        <p @class(['is-good' => $isActive && $isKnown, 'is-bad' => $isActive && ! $isKnown])>{{ $isActive ? ($isKnown ? translate('counts_the_visits_now') : translate('switched_on_but_has_no_number')) : translate('switched_off') }}</p>
    </div>
    <div class="k-tool__field">
        <label for="{{ $tool['slug'] }}-id">{{ $tool['label'] }}</label>
        <textarea id="{{ $tool['slug'] }}-id" dir="ltr" spellcheck="false" class="form-control" rows="1" name="script_id" placeholder="{{ $tool['ask'] }}">{{ $script?->script_id }}</textarea>
    </div>
    <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="k-btn k-btn--secondary k-btn--sm {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save') }}</button>
    <button type="button" class="k-round k-round--small" data-bs-toggle="modal" data-bs-target="#{{ $tool['guide'] }}" title="{{ translate('how_it_works') }}" aria-label="{{ translate('how_it_works') }}: {{ $tool['name'] }}"><x-k.icon name="help" :size="18" /></button>
    <label class="switcher" for="{{ $tool['slug'] }}-status">
        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="is_active" id="{{ $tool['slug'] }}-status" aria-label="{{ $tool['name'] }}" {{ $isActive ? 'checked' : '' }}
               data-modal-type="input-change-form"
               data-modal-form="#{{ $tool['slug'] }}-status-form"
               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/' . $tool['mark']) }}"
               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/' . $tool['mark']) }}"
               data-on-title="{{ $tool['on'] }}"
               data-off-title="{{ $tool['off'] }}"
               data-on-message="<p>{{ $tool['sureOn'] }}? {{ translate('enable_this_option_to_make_the_marketing_tool_available_for_website_utilization.') }}</p>"
               data-off-message="<p>{{ $tool['sureOff'] }}? {{ translate('disable_this_option_to_make_the_marketing_tool_unavailable_for_website_utilization.') }}</p>"
               data-on-button-text="{{ translate('turn_on') }}"
               data-off-button-text="{{ translate('turn_off') }}">
        <span class="switcher_control"></span>
    </label>
</form>
