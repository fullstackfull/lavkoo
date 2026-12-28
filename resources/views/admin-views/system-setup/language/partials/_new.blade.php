<form action="{{ route('admin.system-setup.language.add-new') }}" method="post" class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
    @csrf
    <x-k.part :title="translate('Add_New_Language')" :lead="translate('it_begins_with_the_english_texts_and_stays_hidden_until_you_switch_it_on')" scene="chat">
        <div class="k-fields k-part__fields">
            <x-k.field :label="translate('language_name')" for="new-language-name" :hint="translate('as_your_customers_call_it')" class="form-group" required>
                <input type="text" name="name" id="new-language-name" class="form-control" dir="auto" data-required-msg="{{ translate('Language_field_is_required') }}" placeholder="{{ translate('language_name') }}" required>
                <input name="type" value="add" hidden>
            </x-k.field>
            <x-k.field :label="translate('country_code')" for="new-language-code" :hint="translate('its_flag_stands_beside_the_language')" class="form-group" required>
                <select name="code" id="new-language-code" class="custom-select image-var-select" data-placeholder="{{ translate('Select_from_dropdown') }}" data-required-msg="{{ translate('country_code_is_required') }}" required>
                    <option></option>
                    @foreach($languageLocaleList as $languageLocale)
                        @if($languageLocale['locale'] !='en')
                            <option value="{{ strtolower($languageLocale['locale']) }}" data-image-url="{{ $languageLocale['flag'] }}">
                                {{ ucwords($languageLocale['name']) }}
                                @if(isset($languageLocale['script']))
                                    - {{ $languageLocale['script'] }}
                                @endif
                            </option>
                        @endif
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('Direction')" class="is-whole">
                @include('admin-views.system-setup.language.partials._way-of-reading', ['of' => '', 'reads' => 'ltr'])
            </x-k.field>
        </div>
    </x-k.part>
    <x-k.save :making="true">
        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('add_the_language') }}</button>
    </x-k.save>
</form>
