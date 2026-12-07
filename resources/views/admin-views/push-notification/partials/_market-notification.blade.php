{{--
    ONE market's own push wording (I1-03).

    A separate partial from the three platform ones on purpose: those are the screen every installation already has and are not touched
    here. This one is keyed by the message KEY rather than by a row id, because a market has no row for a message until it writes one --
    which is the whole contract of the override. The platform's words are the placeholder, so an operator can see what this market is sent
    today, and clearing the field again deletes this market's row so that the market follows the platform once more.
--}}
<form action="{{ route('admin.push-notification.update', ['type' => $userType, 'tab' => request('type') ?: 'customer']) }}"
      class="text-start" method="post">
    @csrf
    {{-- The market this save is for, carried once. The controller does not trust it: it accepts only a market this employee may write. --}}
    <input type="hidden" name="market" value="{{ $market }}">
    <div class="alert alert-soft-info mb-4">
        {{ translate('you_are_writing_the_wording_of_one_market') }}: <strong>{{ $market }}</strong>.
        {{ translate('a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder') }}.
    </div>
    <div class="row g-4 mb-4">
        @foreach ($platformMessages as $value)
            @php($own = ($marketWording[$userType] ?? collect())->get($value['key']))
            <div class="col-md-6 col-lg-4">
                <div class="form-group">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-10">
                        <label for="market-{{ $value['key'] }}" class="form-label switcher_content form-label mb-0">
                            {{ translate($value['key']) }}
                        </label>
                        <label class="switcher" for="market-{{ $value['key'] }}">
                            <input class="switcher_input" type="checkbox" value="1" name="status_{{ $value['key'] }}"
                                   id="market-{{ $value['key'] }}" {{ ($own['status'] ?? $value['status']) == 1 ? 'checked' : '' }}>
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                    @foreach (json_decode($language) as $index => $lang)
                        @php($words = $lang === 'en'
                            ? ($own['message'] ?? null)
                            : optional(($own?->translations ?? collect())->where('locale', $lang)->where('key', 'message')->first())->value)
                        <div class="form-group {{ $lang === $defaultLanguage ? '' : 'd-none' }} market-lang-{{ $lang }}">
                            <input type="hidden" name="lang_{{ $value['key'] }}[]" value="{{ $lang }}">
                            <textarea name="message_{{ $value['key'] }}[]" class="form-control" rows="3"
                                      placeholder="{{ $value['message'] }}">{{ $words }}</textarea>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <div class="d-flex justify-content-end gap-3">
        <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
    </div>
</form>
