@if((bool) config('gcc.theme.publish_per_channel', false))
    <select name="publish_channel" class="{{ $fieldClass }}" aria-label="{{ translate('what_this_publish_is_for') }}">
        <option value="">{{ translate('the_website_and_the_apps') }}</option>
        <option value="{{ \App\Models\ThemeVersion::CHANNEL_WEB }}">{{ translate('the_website_only') }}</option>
        <option value="{{ \App\Models\ThemeVersion::CHANNEL_APP }}">{{ translate('the_apps_only') }}</option>
    </select>
@endif
