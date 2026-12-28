{{-- Two ways a design comes into the house: cut here, or brought in a file. --}}
<section class="k-cutting" aria-labelledby="k-cutting-name">
    <form action="{{ route('admin.theme.store') }}" method="post" class="k-cutting__new">
        @csrf
        <h2 class="k-title" id="k-cutting-name">{{ translate('a_new_theme') }}</h2>
        <x-k.field :label="translate('name_of_a_new_theme')" for="new-theme-name" :required="true" :error="isset($errors) ? $errors->first('name') : null">
            <input type="text" id="new-theme-name" name="name" maxlength="191" required class="k-input" value="{{ old('name') }}">
        </x-k.field>
        <x-k.field :label="translate('start_from')" for="new-theme-starter">
            <select id="new-theme-starter" name="starter" class="k-select">
                <option value="">{{ translate('an_empty_page') }}</option>
                @foreach ($starters as $starter => $about)
                    <option value="{{ $starter }}" @selected(old('starter') === $starter)>{{ $about['name'] }}</option>
                @endforeach
            </select>
        </x-k.field>
        @include('admin-views.theme.partials._storefront-field')
        <x-k.field :label="translate('description')" for="new-theme-description" class="k-cutting__wide">
            <input type="text" id="new-theme-description" name="description" maxlength="500" class="k-input" value="{{ old('description') }}">
        </x-k.field>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('create_theme') }}</button>
    </form>

    <form action="{{ route('admin.theme.import') }}" method="post" enctype="multipart/form-data" class="k-pane k-cutting__file">
        @csrf
        <h2 class="k-title">{{ translate('import_a_design_file') }}</h2>
        <label class="k-letterbox" for="theme-file" data-k-letterbox>
            <x-k.icon name="file" :size="26" />
            <span data-k-letterbox-name>{{ translate('choose_the_file_of_a_design_or_drop_it_here') }}</span>
            <input type="file" data-picture="theme_file" id="theme-file" name="theme_file" accept="application/json,.json" required>
        </label>
        <x-media-guide for="theme_file" />
        <p class="k-cutting__safe">{{ translate('an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it') }}</p>
        <label class="k-agree"><input type="checkbox" class="k-tick" name="as_new_theme" value="1"> <span>{{ translate('import_it_as_a_new_theme') }}</span></label>
        <div class="k-cutting__ways">
            <button type="submit" class="k-btn k-btn--secondary">{{ translate('import') }}</button>
            <a href="{{ route('admin.theme.example') }}" class="k-btn k-btn--ghost"><x-k.icon name="download" :size="16" /> {{ translate('download_an_example_file') }}</a>
        </div>
    </form>
</section>
