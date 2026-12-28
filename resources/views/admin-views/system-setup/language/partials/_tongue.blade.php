@php
    use App\Services\Localization\HowFarALanguageIs;

    $isDefault = array_key_exists('default', $language) && $language['default'];
    $isOn = $isDefault || $language['status'] == 1;
    $asked = max(1, $far['told'] + $far['english']);
    $told = $far['told'] / $asked * 100;
    $english = $far['english'] / $asked * 100;
    $itsName = languageNameForItsReaders(code: $language['code'], name: $language['name']);
@endphp
{{-- One language: its letter in a ring that closes with every text that is told in it. --}}
<li @class(['k-tongue', 'is-default' => $isDefault, 'is-off' => !$isOn])>
    <div class="k-tongue__ring" style="--k-told: {{ round($told, 2) }}; --k-english: {{ round($english, 2) }}">
        <svg viewBox="0 0 160 160" aria-hidden="true">
            <circle class="k-tongue__way" cx="80" cy="80" r="72" pathLength="100" />
            @if ($english > 0)<circle class="k-tongue__english" cx="80" cy="80" r="72" pathLength="100" />@endif
            <circle class="k-tongue__told" cx="80" cy="80" r="72" pathLength="100" />
        </svg>
        <span class="k-tongue__letter" aria-hidden="true">{{ HowFarALanguageIs::letterOf(code: $language['code'], name: $language['name']) }}</span>
    </div>

    <div class="k-tongue__said">
        <h3 class="k-tongue__name" dir="auto">{{ $itsName }}</h3>
        <p class="k-tongue__about">
            @if (strcasecmp($itsName, $language['name']) !== 0)<bdi>{{ $language['name'] }}</bdi>@endif
            <code>{{ $language['code'] }}</code>
            <span>{{ ($language['direction'] ?? 'ltr') === 'rtl' ? translate('Right_to_Left') : translate('Left_to_Right') }}</span>
        </p>
        <p class="k-tongue__share"><b class="k-num">{{ number_format($far['share'], $far['share'] < 100 ? 1 : 0) }}%</b>
            @if ($far['english'] + $far['unmet'] > 0)
                @if ($far['english'] > 0)<span>{{ translate('still_in_english') }}: <span class="k-num">{{ number_format($far['english']) }}</span></span>@endif
                @if ($far['unmet'] > 0)<small>{{ translate('they_join_when_their_page_is_opened') }}: <span class="k-num">{{ number_format($far['unmet']) }}</span></small>@endif
            @elseif ($language['code'] === 'en')
                <span>{{ translate('every_other_language_is_translated_from_it') }}</span>
            @endif
        </p>
    </div>

    <div class="k-tongue__do">
        @if (array_key_exists('default', $language) && $language['default'])
            <span class="k-tongue__lamp"><x-k.icon name="bulb" :size="16" />{{ translate('the_shop_opens_in_it') }}</span>
            <label class="switcher visually-hidden" id="default-language-status-alert" data-text="{{ translate('default_language_can_not_be_deactivate').'!' }}">
                <input type="checkbox" class="switcher_input" checked disabled aria-label="{{ translate('status') }}">
                <span class="switcher_control"></span>
            </label>
        @else
            <form action="{{ route('admin.system-setup.language.update-status') }}" method="post" id="language-id-{{ $language['id'] }}-form" class="no-reload-form k-tongue__switch">
                @csrf
                <input type="hidden" name="code" value="{{ $language['code'] }}">
                <label class="switcher" for="language-status-{{ $language['id'] }}">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                           id="language-status-{{ $language['id'] }}" {{ $language['status'] == 1 ? 'checked' : ' '}}
                           aria-label="{{ translate('customers_can_choose_it') }}: {{ $language['name'] }}"
                           data-modal-type="input-change-form"
                           data-modal-form="#language-id-{{ $language['id'] }}-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/language-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/language-off.png') }}"
                           data-on-title="{{ translate('want_to_Turn_ON_Language_Status').'?'}}"
                           data-off-title="{{ translate('want_to_Turn_OFF_Language_Status').'?'}}"
                           data-on-message="<p>{{ translate('if_enabled_this_language_will_be_available_throughout_the_entire_system') }}</p>"
                           data-off-message="<p>{{ translate('if_disabled_this_language_will_be_hidden_from_the_entire_system') }}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
                <span>{{ translate('customers_can_choose_it') }}</span>
            </form>
        @endif

        <div class="k-tongue__acts">
            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.system-setup.language.translate', ['lang' => $language['code']]) }}">
                <x-k.icon name="languages" :size="16" /> {{ $language['code'] === 'en' ? translate('its_texts') : translate('translate') }}
            </a>
            <div class="dropdown">
                <button type="button" class="k-round k-round--small" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ translate('more') }}: {{ $language['name'] }}"><x-k.icon name="more" :size="18" /></button>
                <div class="dropdown-menu dropdown-menu-end">
                    <button type="button" class="dropdown-item d-flex align-items-center gap-2 {{ (array_key_exists('default', $language) && $language['default'] === true) ? "mark-as-default-language-alert opacity-50" : "" }}"
                            @if(!(array_key_exists('default', $language) && $language['default'] === true))
                                data-bs-toggle="modal"
                                data-bs-target="#languageDefaultModal{{ $language['id'] }}"
                            @endif
                    >
                        <x-k.icon name="bulb" :size="16" /> {{ translate('open_the_shop_in_it') }}
                    </button>
                    @if($language['code'] != 'en')
                        <a class="dropdown-item d-flex align-items-center gap-2" role="button" href="#languageEditModal{{ $language['id'] }}" data-bs-toggle="offcanvas" data-bs-target="#languageEditModal{{ $language['id'] }}">
                            <x-k.icon name="edit" :size="16" /> {{ translate('edit') }}
                        </a>
                    @endif
                    @if ($language['code'] == 'en' || $language['default'] === true)
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2 default-language-delete-alert opacity-50" data-code="{{ $language['code'] }}">
                            <x-k.icon name="trash" :size="16" /> {{ translate('delete') }}
                        </button>
                    @else
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#languageDeleteModal{{ $language['id'] }}">
                            <x-k.icon name="trash" :size="16" /> {{ translate('delete') }}
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</li>
