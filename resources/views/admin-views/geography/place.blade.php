@extends('layouts.admin.app')

@section('title', $place->name)

@section('content')
    @php
        $levelNames = array_column($form?->levels ?? [], 'names', 'code');
        $change = route('admin.geography.directory.change', $place->id);
        $walk = static fn (int $id): string => route('admin.geography.directory.index', ['country' => $place->country, 'under' => $id]);
        $above = $place->path[array_key_last($place->path)] ?? null;
        $isActive = $place->status === 'active';
        $tones = ['active' => 'success', 'historic' => 'neutral', 'merged' => 'info', 'held' => 'warning'];
        $done = old('change');
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$place->name" :subtitle="$place->names[''] !== $place->name ? $place->names[''] : null" :back="count($place->path) > 1 ? $walk($above['id']) : route('admin.geography.directory.index', ['country' => $place->country])" :back-label="translate('directory_of_places')" />

        <div class="k-world__band">
            <x-k.badge :tone="$tones[$place->status] ?? 'neutral'">{{ translate('place_status_' . $place->status) }}</x-k.badge>
            <span>@include('admin-views.geography.partials._level', ['code' => $place->level, 'names' => $levelNames[$place->level] ?? null])</span>
            <span dir="auto">@foreach ($place->path as $step)<a href="{{ $walk($step['id']) }}">{{ $step['name'] }}</a>@unless ($loop->last) / @endunless @endforeach</span>
            <span>{{ translate('number_of_the_place') }}: <b class="k-num">{{ $place->id }}</b></span>
            @unless ($place->isSelectable)<span>{{ translate('not_offered_to_customers') }}</span>@endunless
            @if ($into)<span>{{ translate('its_addresses_go_to') }}: <a href="{{ route('admin.geography.directory.place', $into->id) }}" dir="auto">{{ $into->name }}</a>@if ($row->merged_from) ({{ dateForItsReaders(date: $row->merged_from, format: 'j F Y') }})@endif</span>@endif
        </div>

        <div class="k-world">
            <div>
                <section class="k-world__part">
                    <h2 class="k-title">{{ translate('what_it_is_called') }}</h2>
                    <ul class="k-world__names">
                        @foreach ($names as $language => $ofTheLanguage)
                            <li><span>{{ $language === '' ? translate('no_language_said') : strtoupper($language) }}</span>
                                <ul>@foreach ($ofTheLanguage as $one)
                                    <li @class(['is-refused' => $one->is_refused])><b dir="auto">{{ $one->name }}</b> <small>{{ translate('name_kind_' . $one->kind) }}@if ($one->written_by) · {{ translate('written_by_the_shop') }}@elseif ($one->source) · {{ $one->source }}@endif @if ($one->is_refused) · {{ translate('not_used') }}@endif</small>
                                        @if ($mayEdit && !$one->is_refused)<form method="POST" action="{{ $change }}" data-k-asks="{{ translate('this_name_is_no_longer_used_sure') }}">@csrf<input type="hidden" name="change" value="refuse_name"><input type="hidden" name="name_id" value="{{ $one->id }}"><button class="k-round" type="submit" aria-label="{{ translate('stop_using_the_name') }}: {{ $one->name }}" data-k-tip="{{ translate('stop_using_the_name') }}"><x-k.icon name="close" :size="15" /></button></form>@endif</li>
                                @endforeach</ul></li>
                        @endforeach
                    </ul>
                </section>

                @if ($children->places !== [])
                    <section class="k-world__part">
                        <h2 class="k-title">{{ translate('what_lies_under_it') }}</h2>
                        <p class="k-world__few">@foreach (array_slice($children->places, 0, 24) as $child)<a href="{{ route('admin.geography.directory.place', $child->id) }}" dir="auto">{{ $child->name }}</a>@endforeach<a class="k-world__all" href="{{ $walk($place->id) }}">{{ translate('show_all') }}: <span class="k-num">{{ number_format($effect->under) }}</span></a></p>
                    </section>
                @endif

                <section class="k-world__part">
                    <h2 class="k-title">{{ translate('where_it_comes_from') }}</h2>
                    <x-k.facts lines>
                        @if ($source)<div><dt>{{ translate('source') }}</dt><dd>{{ $source->name }}@if ($source->licence) ({{ $source->licence }})@endif</dd></div>@endif
                        @foreach ($refs as $ref)<div><dt>{{ $ref->source }}@if ($ref->record_type !== 'place') ({{ $ref->record_type }})@endif</dt><dd class="k-num">{{ $ref->ref }}@if ($ref->missing_since) <small>{{ translate('no_longer_named_by_the_source') }}</small>@endif</dd></div>@endforeach
                        @if ($row->latitude !== null)<div><dt>{{ translate('address_coordinates') }}</dt><dd class="k-num">{{ round($row->latitude, 5) }}, {{ round($row->longitude, 5) }}</dd></div>@endif
                        @if ($row->population)<div><dt>{{ translate('people_who_live_there') }}</dt><dd class="k-num">{{ number_format($row->population) }}</dd></div>@endif
                        @if ($postcodes->isNotEmpty())<div><dt>{{ translate('postcodes') }}</dt><dd>@foreach ($postcodes as $code)<span class="k-num">{{ $code->code }}@if ($code->is_prefix)…@endif</span> @endforeach</dd></div>@endif
                        <div><dt>{{ translate('looked_at_by_a_person') }}</dt><dd>{{ $row->checked > 0 ? translate('yes') : translate('not_yet') }}</dd></div>
                    </x-k.facts>
                </section>

                <section class="k-world__part">
                    <h2 class="k-title">{{ translate('what_was_changed') }}</h2>
                    @if ($changes->isEmpty())<p class="k-note">{{ translate('nobody_changed_it_yet') }}</p>@else
                        <x-k.story>
                            @foreach ($changes as $line)
                                @php($after = json_decode($line->after ?? '[]', true) ?? [])
                                @php($before = json_decode($line->before ?? '[]', true) ?? [])
                                <x-k.moment :name="translate('place_change_' . $line->action)" :when="dateForItsReaders(date: $line->created_at, format: 'j F Y, H:i')" icon="edit">
                                    <p class="k-diary__line"><span>{{ $line->by ?? ($line->version ? translate('release') . ' ' . $line->version : translate('places_by_itself')) }}</span>@if (isset($before['name'], $after['name']) && $before['name'] !== $after['name'])<span dir="auto">{{ $before['name'] }} ⟵ {{ $after['name'] }}</span>@elseif (isset($after['name']))<span dir="auto">{{ $after['name'] }}</span>@endif @if ($line->reason)<span dir="auto">{{ $line->reason }}</span>@endif</p>
                                </x-k.moment>
                            @endforeach
                        </x-k.story>
                    @endif
                </section>
            </div>

            <aside>
                <section class="k-world__weight">
                    <h2 class="k-title">{{ translate('what_hangs_on_it') }}</h2>
                    <x-k.facts lines :items="[[translate('places_under_it'), number_format($effect->under)], [translate('names'), number_format($effect->names)], [translate('postcodes'), number_format($effect->postcodes)]]">
                        @foreach ($effect->uses as $who => $many)<div><dt>{{ translate($who) }}</dt><dd class="k-num">{{ number_format($many) }}</dd></div>@endforeach
                    </x-k.facts>
                    @if ($effect->uses === [])<p class="k-note">{{ translate('no_address_and_no_link_uses_it') }}</p>@endif
                </section>

                @if ($mayEdit && $place->level !== 'country')
                    <div class="k-world__deeds">
                        @if (!$isActive)
                            <form method="POST" action="{{ $change }}" data-k-asks="{{ translate('bring_the_place_back_sure') }}">@csrf<input type="hidden" name="change" value="bring_back"><x-k.button type="submit" variant="primary" icon="refresh">{{ translate('bring_the_place_back') }}</x-k.button></form>
                        @else
                            @if (!$row->checked)<form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="confirm"><x-k.button type="submit" icon="check">{{ translate('i_looked_and_it_is_right') }}</x-k.button></form>@endif

                            <details class="k-world__deed" @if ($done === 'rename') open @endif><summary><x-k.icon name="edit" :size="17" />{{ translate('correct_the_name') }}</summary>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="rename">
                                    <x-k.field :label="translate('name')" for="rename-name" name="name" required :hint="translate('the_name_people_there_use')"><input class="form-control" id="rename-name" name="name" value="{{ old('name', $place->names['']) }}" maxlength="200" required dir="auto"></x-k.field>
                                    <x-k.button type="submit" variant="primary">{{ translate('keep_the_name') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if ($done === 'add_name') open @endif><summary><x-k.icon name="globe" :size="17" />{{ translate('add_a_translation_or_another_name') }}</summary>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="add_name">
                                    <x-k.field :label="translate('name')" for="other-name" name="name" required><input class="form-control" id="other-name" name="name" maxlength="200" required dir="auto"></x-k.field>
                                    <x-k.field :label="translate('what_kind_of_name')" for="other-kind"><select class="form-select" id="other-kind" name="kind">@foreach (['translation', 'common', 'old', 'transliteration', 'variant'] as $kind)<option value="{{ $kind }}">{{ translate('name_kind_' . $kind) }}</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('language')" for="other-language" name="language" :hint="translate('two_letters_as_ar_or_en')"><input class="form-control" id="other-language" name="language" value="ar" maxlength="12" dir="ltr"></x-k.field>
                                    <x-k.button type="submit" variant="primary">{{ translate('add_the_name') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if ($done === 'move') open @endif><summary><x-k.icon name="truck" :size="17" />{{ translate('lay_it_under_another_place') }}</summary>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="move"><input type="hidden" name="seen" value="{{ $effect->mark() }}">
                                    @include('admin-views.geography.partials._pick', ['id' => 'move-to', 'country' => $place->country, 'label' => translate('place_above')])
                                    @include('admin-views.geography.partials._reason', ['id' => 'move-reason'])
                                    <p class="k-note">{{ translate('what_lies_under_it_goes_along') }}</p>
                                    <x-k.button type="submit" variant="primary">{{ translate('lay_it_there') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if ($done === 'merge') open @endif><summary><x-k.icon name="link" :size="17" />{{ translate('it_is_the_same_as_another_place') }}</summary>
                                <form method="POST" action="{{ $change }}" data-k-asks="{{ translate('merge_the_place_sure') }}">@csrf<input type="hidden" name="change" value="merge"><input type="hidden" name="seen" value="{{ $effect->mark() }}">
                                    @include('admin-views.geography.partials._pick', ['id' => 'merge-to', 'country' => $place->country, 'label' => translate('the_place_that_stays')])
                                    <x-k.field :label="translate('from_which_day')" for="merge-from" name="from" :hint="translate('empty_means_today')"><input class="form-control" id="merge-from" type="date" name="from" max="{{ now()->toDateString() }}"></x-k.field>
                                    @include('admin-views.geography.partials._reason', ['id' => 'merge-reason'])
                                    <p class="k-note">{{ translate('merge_the_place_help') }}</p>
                                    <x-k.button type="submit" variant="primary">{{ translate('merge_the_two') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if ($done === 'split') open @endif><summary><x-k.icon name="copy" :size="17" />{{ translate('divide_it_into_two') }}</summary>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="split"><input type="hidden" name="seen" value="{{ $effect->mark() }}">
                                    <x-k.field :label="translate('name_of_the_new_place')" for="split-name" name="name" required><input class="form-control" id="split-name" name="name" maxlength="200" required dir="auto"></x-k.field>
                                    <x-k.field :label="translate('address_name_ar')" for="split-ar"><input class="form-control" id="split-ar" name="name_ar" maxlength="200" dir="auto"></x-k.field>
                                    <x-k.field :label="translate('address_name_en')" for="split-en"><input class="form-control" id="split-en" name="name_en" maxlength="200" dir="auto"></x-k.field>
                                    @if ($children->places !== [])<fieldset class="k-world__along"><legend>{{ translate('what_goes_to_the_new_place') }}</legend>@foreach ($children->places as $child)<label class="k-ticked"><input class="form-check-input" type="checkbox" name="along[]" value="{{ $child->id }}"><span dir="auto">{{ $child->name }}</span></label>@endforeach</fieldset>@endif
                                    @include('admin-views.geography.partials._reason', ['id' => 'split-reason'])
                                    <p class="k-note">{{ translate('divide_it_help') }}</p>
                                    <x-k.button type="submit" variant="primary">{{ translate('make_the_new_place') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if (in_array($done, ['level', 'point'], true)) open @endif><summary><x-k.icon name="sliders" :size="17" />{{ translate('level_and_point_on_the_map') }}</summary>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="level">
                                    <x-k.field :label="translate('level_of_a_place')" for="level-level"><select class="form-select" id="level-level" name="level">@foreach (array_diff(\App\Enums\Geography\PlaceLevel::codes(), ['country']) as $code)<option value="{{ $code }}" @selected($place->level === $code)>@include('admin-views.geography.partials._level', ['code' => $code, 'names' => $levelNames[$code] ?? null])</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('may_a_customer_choose_it')" for="level-selectable"><select class="form-select" id="level-selectable" name="selectable"><option value="">{{ translate('as_the_levels_of_the_country_say') }}</option><option value="1">{{ translate('yes') }}</option><option value="0">{{ translate('no') }}</option></select></x-k.field>
                                    <x-k.button type="submit">{{ translate('keep_the_level') }}</x-k.button></form>
                                <form method="POST" action="{{ $change }}">@csrf<input type="hidden" name="change" value="point">
                                    <x-k.field :label="translate('address_latitude')" for="point-latitude" name="latitude" :error="$errors->first('latitude') ?: null"><input class="form-control" id="point-latitude" name="latitude" inputmode="decimal" dir="ltr" value="{{ old('latitude', $row->latitude) }}" required></x-k.field>
                                    <x-k.field :label="translate('address_longitude')" for="point-longitude" name="longitude" :error="$errors->first('longitude') ?: null"><input class="form-control" id="point-longitude" name="longitude" inputmode="decimal" dir="ltr" value="{{ old('longitude', $row->longitude) }}" required></x-k.field>
                                    <x-k.button type="submit">{{ translate('keep_the_point') }}</x-k.button></form></details>

                            <details class="k-world__deed" @if ($done === 'put_away') open @endif><summary><x-k.icon name="pause" :size="17" />{{ translate('put_it_away') }}</summary>
                                <form method="POST" action="{{ $change }}" data-k-asks="{{ translate('put_it_away_sure') }}">@csrf<input type="hidden" name="change" value="put_away"><input type="hidden" name="seen" value="{{ $effect->mark() }}">
                                    <x-k.field :label="translate('why_it_is_put_away')" for="away-as"><select class="form-select" id="away-as" name="as"><option value="held">{{ translate('it_is_doubtful') }}</option><option value="historic">{{ translate('nobody_lives_there_any_more') }}</option></select></x-k.field>
                                    @include('admin-views.geography.partials._reason', ['id' => 'away-reason'])
                                    <p class="k-note">{{ translate('put_it_away_help') }}</p>
                                    <x-k.button type="submit" variant="danger">{{ translate('put_it_away') }}</x-k.button></form></details>
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </div>
@endsection
