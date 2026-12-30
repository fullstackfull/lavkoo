@php
    use App\Services\Notification\WhatAMessageSays;

    $own = ($marketWording[$userType] ?? collect())->get($value['key']);
    $says = app(WhatAMessageSays::class);
@endphp
{{-- One stop of a market's own road: empty follows the platform, whose words stand behind the field. --}}
<li class="k-stop form-group {{ $isFirst ? 'is-open' : '' }}" data-k-stop="{{ $one['key'] }}" data-k-title="{{ $one['title'] }}" data-k-default="{{ $one['unwritten'] }}" data-k-of-a-market>
    <div class="k-stop__line">
        <i class="k-stop__knot" aria-hidden="true"></i>
        <button type="button" class="k-stop__open" aria-expanded="{{ $isFirst ? 'true' : 'false' }}" aria-controls="stop-{{ $value['key'] }}"><b class="k-line__name">{{ $one['name'] }}</b><span class="k-stop__said" dir="auto">{{ ($own['message'] ?? '') ?: $says->to(language: $shownLanguage, message: $value) }}</span></button>
        <label class="switcher" for="market-{{ $value['key'] }}">
            <input class="switcher_input" type="checkbox" value="1" name="status_{{ $value['key'] }}"
                   id="market-{{ $value['key'] }}" aria-label="{{ $one['name'] }}" {{ ($own['status'] ?? $value['status']) == 1 ? 'checked' : '' }}>
            <span class="switcher_control"></span>
        </label>
    </div>
    <div class="k-stop__body" id="stop-{{ $value['key'] }}">
        @foreach (json_decode($language) as $index => $lang)
            @php
                $words = $lang === 'en'
                    ? ($own['message'] ?? null)
                    : optional(($own?->translations ?? collect())->where('locale', $lang)->where('key', 'message')->first())->value;
                $ofThePlatform = $says->to(language: $lang, message: $value);
            @endphp
            <div class="lang-form {{ $lang }}-form market-lang-{{ $lang }} {{ $lang === $shownLanguage ? '' : 'd-none' }}" data-k-language="{{ $lang }}">
                <input type="hidden" name="lang_{{ $value['key'] }}[]" value="{{ $lang }}">
                <textarea name="message_{{ $value['key'] }}[]" class="form-control" rows="2" dir="auto" aria-label="{{ $one['name'] }}, {{ languageNameForItsReaders(code: $lang, name: \App\Utils\Helpers::get_language_name($lang)) }}"
                          data-k-ready="{{ $ofThePlatform }}" placeholder="{{ $ofThePlatform }}">{{ $words }}</textarea>
            </div>
        @endforeach
        @include('admin-views.push-notification.partials._filled-in')
    </div>
</li>
