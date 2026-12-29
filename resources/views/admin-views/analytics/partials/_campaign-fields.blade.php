{{-- What a campaign link is made of: where it leads, and the marks by which its visits are known again. --}}
<div class="k-campaign-form__pair">
    <x-k.field :label="translate('campaign_name')" name="name" :required="true">
        <input type="text" class="k-input" id="name" name="name" value="{{ old('name') }}" required maxlength="191" placeholder="{{ translate('eg_ramadan_whatsapp_broadcast') }}">
    </x-k.field>
    <x-k.field :label="translate('destination')" name="destination_url" :required="true" :error="$errors->first('destination_url') ?: null" :hint="translate('the_destination_must_be_on_this_shop') . ': ' . implode(', ', $data['allowed_hosts'])">
        <input type="url" class="k-input" id="destination_url" name="destination_url" value="{{ old('destination_url') }}" required placeholder="https://…" dir="ltr">
    </x-k.field>
</div>
<div class="k-campaign-form__marks">
    <x-k.field :label="translate('where_will_it_stand')" name="utm_source" :required="true" hint="utm_source">
        <input type="text" class="k-input" id="utm_source" name="utm_source" value="{{ old('utm_source') }}" required maxlength="96" placeholder="whatsapp" list="ana-sources" dir="ltr">
        <datalist id="ana-sources">
            <option value="whatsapp"><option value="instagram"><option value="facebook">
            <option value="telegram"><option value="google"><option value="email"><option value="sms">
            <option value="print"><option value="influencer">
        </datalist>
    </x-k.field>
    <x-k.field :label="translate('in_which_form')" name="utm_medium" :required="true" hint="utm_medium">
        <input type="text" class="k-input" id="utm_medium" name="utm_medium" value="{{ old('utm_medium') }}" required maxlength="64" placeholder="social" list="ana-mediums" dir="ltr">
        <datalist id="ana-mediums">
            <option value="social"><option value="cpc"><option value="email"><option value="sms">
            <option value="referral"><option value="banner"><option value="qr">
        </datalist>
    </x-k.field>
    <x-k.field :label="translate('its_mark_in_the_address')" name="utm_campaign" :required="true" hint="utm_campaign">
        <input type="text" class="k-input" id="utm_campaign" name="utm_campaign" value="{{ old('utm_campaign') }}" required maxlength="96" placeholder="ramadan_2026" dir="ltr">
    </x-k.field>
    <x-k.field :label="translate('which_picture_or_text') . ' (' . translate('optional') . ')'" name="utm_content" hint="utm_content">
        <input type="text" class="k-input" id="utm_content" name="utm_content" value="{{ old('utm_content') }}" maxlength="96" dir="ltr">
    </x-k.field>
    <x-k.field :label="translate('which_search_word') . ' (' . translate('optional') . ')'" name="utm_term" hint="utm_term">
        <input type="text" class="k-input" id="utm_term" name="utm_term" value="{{ old('utm_term') }}" maxlength="96" dir="ltr">
    </x-k.field>
    <div class="k-field">
        <span class="k-field__label">{{ translate('expires_on') }} ({{ translate('optional') }})</span>
        <label class="k-day"><span>{{ translate('expires_on') }}</span><b class="k-day__said"></b><x-k.icon name="calendar" :size="16" /><input type="date" name="expires_at" value="{{ old('expires_at') }}"></label>
    </div>
</div>
<p class="k-note">{{ translate('this_is_checked_when_the_link_is_created_and_again_on_every_click_so_a_short_link_can_never_send_a_customer_somewhere_else') }}</p>
