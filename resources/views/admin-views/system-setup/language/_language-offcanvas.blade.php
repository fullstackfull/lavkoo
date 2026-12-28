@php
    use Illuminate\Support\Facades\File;
@endphp
@foreach($languageList as $key => $language)
<form action="{{ route('admin.system-setup.language.update') }}" method="post">
    @csrf
    <div class="offcanvas offcanvas-end" tabindex="-1" id="languageEditModal{{ $language['id'] }}" aria-labelledby="languageEditModal{{ $language['id'] }}Label">
        <div class="offcanvas-header">
            <h3 id="languageEditModal{{ $language['id'] }}Label">{{ translate('Edit_Language') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body k-one-under-other">
            <x-k.field :label="translate('language_name')" :for="'language-' . $language['id']">
                <input type="text" name="name" class="form-control" dir="auto" value="{{ $language['name'] }}" placeholder="{{ translate('language_name') }}" id="language-{{ $language['id'] }}">
                <input name="type" value="update" hidden>
            </x-k.field>
            <x-k.field :label="translate('country_code')" :hint="translate('it_names_the_file_of_its_texts_and_stays_as_it_is')">
                <input type="hidden" name="code" value="{{ $language['code'] }}">
                <select class="custom-select image-var-select" data-placeholder="{{ translate('Select_from_dropdown') }}" aria-label="{{ translate('country_code') }}" disabled>
                    <option></option>
                    <?php
                        $countryCodeArr = explode('-', $language['code']);
                        $languageCode = $countryCodeArr[0];
                    ?>
                    @foreach(File::files(base_path('public/assets/front-end/img/flags')) as $path)
                        @if(pathinfo($path)['filename'] != 'en' && pathinfo($path)['filename'] == $languageCode)
                            <option value="{{ pathinfo($path)['filename'] }}" selected
                                data-image-url="{{ dynamicAsset(path: 'public/assets/front-end/img/flags/'.pathinfo($path)['filename'].'.png') }}"
                                >
                                {{ strtoupper(pathinfo($path)['filename']) }}
                            </option>
                        @endif
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('Direction')">
                @include('admin-views.system-setup.language.partials._way-of-reading', ['of' => $language['id'], 'reads' => $language['direction'] ?? 'ltr'])
            </x-k.field>
        </div>
        <div class="offcanvas-footer k-two-ways">
            <button type="reset" class="k-btn k-btn--secondary">{{ translate('reset') }}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
        </div>
    </div>
</form>
@endforeach
