@php
    $written = collect($value['translations'])->where('key', $value['key'])->pluck('value', 'locale');
@endphp
{{-- One stop of the platform's own road. A language nobody wrote in stays empty, and what is sent instead stands behind it. --}}
<li class="k-stop form-group {{ $isFirst ? 'is-open' : '' }}" data-k-stop="{{ $one['key'] }}" data-k-title="{{ $one['title'] }}" data-k-default="{{ $one['unwritten'] }}" data-k-other="{{ $value['message'] }}">
    <div class="k-stop__line">
        <i class="k-stop__knot" aria-hidden="true"></i>
        <button type="button" class="k-stop__open" aria-expanded="{{ $isFirst ? 'true' : 'false' }}" aria-controls="stop-{{ $value['id'] }}"><b class="k-line__name">{{ $one['name'] }}</b><span class="k-stop__said" dir="auto">{{ $value['message'] }}</span></button>
        <label class="switcher" for="{{ $prefix }}{{$value['key']}}">
            <input
                class="switcher_input custom-modal-plugin"
                type="checkbox" value="1" name="status{{$value['id']}}"
                id="{{ $prefix }}{{$value['key']}}"
                {{$value['status']==1?'checked':''}}
                aria-label="{{ $one['name'] }}"
                data-modal-type="input-change"
                data-modal-form="#{{ $formId }}"
                data-on-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/bell.webp') }}"
                data-off-image="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/bell.webp') }}"
                data-on-title="{{ translate('send_this_message_again_from_now_on') }}: {{ $one['name'] }}"
                data-off-title="{{ translate('stop_this_message') }}: {{ $one['name'] }}"
                data-on-message="<p>{{ translate('it_reaches_their_phones_at_this_stop_of_the_order') }}</p>"
                data-off-message="<p>{{ translate('nothing_reaches_their_phones_at_this_stop') }}</p>"
                data-on-button-text="{{ translate('turn_on') }}"
                data-off-button-text="{{ translate('turn_off') }}">
            <span class="switcher_control"></span>
        </label>
    </div>
    <div class="k-stop__body" id="stop-{{ $value['id'] }}">
        @foreach (json_decode($language) as $lang)
            <div class="lang-form {{ $lang }}-form {{ $lang != $shownLanguage ? 'd-none' : '' }}" data-k-language="{{ $lang }}">
                <input type="hidden" name="lang{{$value['id']}}[]" value="{{ $lang }}">
                <textarea name="message{{$value['id']}}[]" rows="2" class="form-control" dir="auto" aria-label="{{ $one['name'] }}, {{ languageNameForItsReaders(code: $lang, name: \App\Utils\Helpers::get_language_name($lang)) }}"
                          placeholder="{{ $lang === 'en' ? '' : $value['message'] }}">{{ $lang === 'en' ? $value['message'] : ($written[$lang] ?? '') }}</textarea>
            </div>
        @endforeach
        @include('admin-views.push-notification.partials._filled-in')
    </div>
</li>
