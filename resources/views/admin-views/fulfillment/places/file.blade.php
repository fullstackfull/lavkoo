@extends('layouts.admin.app')

@section('title', translate('what_the_columns_mean'))

@section('content')
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_the_columns_mean')" :subtitle="sideBySide([config('fulfillment.providers.' . $scope->carrier . '.label', $scope->carrier), $scope->country, $file['called']])" :back="route('admin.fulfillment-providers.places.index', ['tab' => 'carriers', 'scope' => $scope->id])" :back-label="translate('places_tab_carriers')" />
        <form method="POST" action="{{ route('admin.fulfillment-providers.places.file.take', [$scope->id, $mark]) }}">@csrf
            <div class="k-world">
                <section class="k-world__part">
                    <h2 class="k-title">{{ translate('first_lines_of_the_file') }}</h2>
                    <div class="k-world__sheet" tabindex="0" role="region" aria-label="{{ translate('first_lines_of_the_file') }}"><table class="k-table"><thead><tr><th class="k-num">#</th>@foreach ($heads as $head)<th dir="auto">{{ $head }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($first as $line => $texts)<tr><td class="k-num">{{ $line }}</td>@foreach ($heads as $head)<td dir="auto">{{ \Illuminate\Support\Str::limit($texts[$head] ?? '', 60) }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                    <h2 class="k-title">{{ translate('which_column_says_what') }}</h2>
                    <div class="k-world__map">
                        @foreach ($columns as $column)
                            <x-k.field :label="translate($column === 'number' ? 'places_their_number' : 'column_' . $column)" for="map-{{ $column }}"><select class="form-select" id="map-{{ $column }}" name="map[{{ $column }}]"><option value="">{{ translate('not_in_the_file') }}</option>@foreach ($heads as $head)<option value="{{ $head }}" @selected(old("map.{$column}", $guess[$column] ?? '') === $head)>{{ $head }}</option>@endforeach</select></x-k.field>
                        @endforeach
                    </div>
                </section>
                <aside>
                    <h2 class="k-title">{{ translate('of_the_whole_file') }}</h2>
                    <x-k.field :label="translate('level_of_a_place')" for="file-level" name="level" required :hint="translate('where_a_line_says_none')" :error="$errors->first('level') ?: null"><select class="form-select" id="file-level" name="level">@foreach ($levels as $level)<option value="{{ $level }}" @selected(old('level') === $level)>{{ translate($level) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('places_cities_the_company_declares')" for="file-cities" name="cities" :hint="translate('places_cities_the_company_declares_help')" :error="$errors->first('cities') ?: null"><input class="form-control" id="file-cities" type="number" inputmode="numeric" min="1" name="cities" value="{{ old('cities') }}" dir="ltr"></x-k.field>
                    <label class="k-ticked"><input class="form-check-input" type="checkbox" name="is_whole" value="1" @checked(old('is_whole'))><span>{{ translate('places_this_is_the_whole_list') }}</span></label>
                    <p class="k-note">{{ translate('places_this_is_the_whole_list_help') }}</p>
                    <p><x-k.button type="submit" variant="primary">{{ translate('read_the_file') }}</x-k.button></p>
                </aside>
            </div>
        </form>
    </div>
@endsection
