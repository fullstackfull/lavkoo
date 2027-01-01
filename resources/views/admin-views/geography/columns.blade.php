@extends('layouts.admin.app')

@section('title', translate('what_the_columns_mean'))

@section('content')
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_the_columns_mean')" :subtitle="$file['called']" :back="route('admin.geography.import.index')" :back-label="translate('import_and_coverage')" />
        <form method="POST" action="{{ route('admin.geography.import.read', $mark) }}">@csrf
            <div class="k-world">
                <section class="k-world__part">
                    <h2 class="k-title">{{ translate('first_lines_of_the_file') }}</h2>
                    <div class="k-world__sheet" tabindex="0" role="region" aria-label="{{ translate('first_lines_of_the_file') }}"><table class="k-table"><thead><tr><th class="k-num">#</th>@foreach ($heads as $head)<th dir="auto">{{ $head }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($first as $line => $texts)<tr><td class="k-num">{{ $line }}</td>@foreach ($heads as $head)<td dir="auto">{{ \Illuminate\Support\Str::limit($texts[$head] ?? '', 60) }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                    <h2 class="k-title">{{ translate('which_column_says_what') }}</h2>
                    @error('map')<p class="k-world__trouble">{{ $message }}</p>@enderror
                    <div class="k-world__map">
                        @foreach (\App\Services\Geography\Uploads\ColumnsOfAFile::ALL as $column)
                            <x-k.field :label="translate('column_' . $column)" for="map-{{ $column }}"><select class="form-select" id="map-{{ $column }}" name="map[{{ $column }}]"><option value="">{{ translate('not_in_the_file') }}</option>@foreach ($heads as $head)<option value="{{ $head }}" @selected(old("map.{$column}", $guess[$column] ?? '') === $head)>{{ $head }}</option>@endforeach</select></x-k.field>
                        @endforeach
                    </div>
                </section>
                <aside>
                    <h2 class="k-title">{{ translate('of_the_whole_file') }}</h2>
                    <x-k.field :label="translate('country')" for="file-country" name="country" required :hint="translate('where_a_line_says_none')" :error="$errors->first('country') ?: null"><select class="form-select" id="file-country" name="country">@foreach ($countries as $one)<option value="{{ $one['code'] }}" @selected(old('country', $country) === $one['code'])>{{ $one['name'] }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('level_of_a_place')" for="file-level" name="level" required :hint="translate('where_a_line_says_none')"><select class="form-select" id="file-level" name="level">@foreach (array_diff(\App\Enums\Geography\PlaceLevel::codes(), ['country']) as $code)<option value="{{ $code }}" @selected(old('level', $level) === $code)>{{ translate('level_' . $code) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('where_the_file_is_from')" for="file-source" name="source" required :hint="translate('the_same_name_updates_the_same_places')" :error="$errors->first('source') ?: null"><input class="form-control" id="file-source" name="source" value="{{ old('source') }}" maxlength="120" required dir="auto"></x-k.field>
                    <x-k.field :label="translate('licence')" for="file-licence" name="licence" required :hint="translate('on_what_terms_you_may_use_it')" :error="$errors->first('licence') ?: null"><input class="form-control" id="file-licence" name="licence" value="{{ old('licence') }}" maxlength="80" required dir="auto"></x-k.field>
                    <x-k.field :label="translate('address_of_the_source')" for="file-url" name="url" :error="$errors->first('url') ?: null"><input class="form-control" id="file-url" type="url" name="url" value="{{ old('url') }}" maxlength="255" dir="ltr"></x-k.field>
                    <label class="k-ticked"><input class="form-check-input" type="checkbox" name="may_be_passed_on" value="1" @checked(old('may_be_passed_on'))><span>{{ translate('it_may_be_given_to_other_shops') }}</span></label>
                    <p><x-k.button type="submit" variant="primary">{{ translate('read_the_file') }}</x-k.button></p>
                    <p class="k-note">{{ translate('nothing_changes_before_you_say_so') }}</p>
                </aside>
            </div>
        </form>
    </div>
@endsection
