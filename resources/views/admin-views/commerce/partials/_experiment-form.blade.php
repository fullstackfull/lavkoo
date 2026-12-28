{{-- A new experiment: the section it is tried in, and what each new version writes there. The frames beside it change as it is typed. --}}
@php use App\Services\Commerce\ExperimentVersions; @endphp
<x-k.bench>
    <form action="{{ route('admin.commerce.experiments.store') }}" method="post" id="xp-form" class="k-pane k-sheet">
        @csrf
        <h2 class="k-hanging-form__title">{{ translate('new_experiment') }}</h2>
        <x-k.part :title="translate('what_do_you_try_and_where')">
            <x-k.field :label="translate('name')" for="xp-name" required>
                <input type="text" name="name" id="xp-name" class="form-control" required maxlength="120" placeholder="{{ translate('hero_message_test') }}">
            </x-k.field>
            <x-k.field :label="translate('the_section')" for="xp-section" required :hint="translate('only_published_sections_whose_words_picture_or_arrangement_can_change_stand_here')">
                <div class="select-wrapper"><select name="section_uuid" id="xp-section" class="form-select" required>
                    @foreach (collect($sections)->groupBy('page') as $page => $ofPage)
                        <optgroup label="{{ $page }}">
                            @foreach ($ofPage as $section)
                                <option value="{{ $section['uuid'] }}" data-section="{{ json_encode($section) }}">{{ $section['name'] }}{{ empty($section['now']['title']) ? '' : ': ' . $section['now']['title'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select></div>
            </x-k.field>
        </x-k.part>
        <x-k.part :title="translate('what_differs_in_the_new_version')" :lead="translate('fill_in_only_what_changes_whatever_you_leave_empty_stays_as_it_is_published')">
            <div id="xp-variants" class="k-trial__writing"></div>
            <template data-k-version>
                <fieldset class="xp-variant k-trial__sheet">
                    <legend><b class="k-version__letter" data-k-letter>B</b>
                        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-rule__off" aria-label="{{ translate('take_out') }}"><x-k.icon name="close" :size="15" /></button>
                    </legend>
                    <label class="k-trial__share"><span>{{ translate('visitors_who_see_it') }}</span> <input type="range" min="1" max="99" value="50" data-k-share> <output class="k-num" data-k-share-said>50%</output></label>
                    @foreach (ExperimentVersions::FIELDS as $field)
                        <label class="k-trial__field"><span>{{ ExperimentVersions::wordOf(field: $field) }}</span>
                            @if ($field === 'style')
                                <span class="select-wrapper"><select class="form-select" data-patch-key="style" data-k-leave="{{ translate('leave_as_it_is') }}"></select></span>
                            @elseif ($field === 'columns' || $field === 'limit')
                                <input type="number" min="1" class="form-control" data-patch-key="{{ $field }}">
                            @else
                                <input type="text" class="form-control" data-patch-key="{{ $field }}" @if ($field === 'image') dir="ltr" @else dir="auto" @endif>
                            @endif
                        </label>
                    @endforeach
                </fieldset>
            </template>
            <input type="hidden" name="variants" id="xp-variants-json" value="[]">
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="xp-add-variant"><x-k.icon name="plus" :size="15" /> {{ translate('add_another_version') }}</button>
            <p class="k-rules__note">{{ translate('words_you_change_are_the_words_of_the_first_language_a_translation_that_is_written_for_another_language_stays') }}</p>
        </x-k.part>
        <x-k.save :making="true">
            <button type="submit" class="btn btn-primary px-4">{{ translate('create_experiment') }}</button>
        </x-k.save>
    </form>
    <x-slot:side>
        <x-k.look :title="translate('side_by_side')" :note="translate('it_starts_only_when_you_press_start')">
            <div class="k-trial__looks" data-k-looks data-k-today="{{ translate('as_the_shop_shows_it_today') }}"></div>
            <template data-k-frame>
                <figure class="k-version">
                    @include('admin-views.commerce.partials._version-frame', ['says' => [], 'changes' => []])
                    <figcaption><b class="k-version__letter"></b> <bdi class="k-num"></bdi></figcaption>
                </figure>
            </template>
        </x-k.look>
    </x-slot:side>
</x-k.bench>
