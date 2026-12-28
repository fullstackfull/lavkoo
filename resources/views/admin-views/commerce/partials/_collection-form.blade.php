{{-- A collection is said in three steps: which products, in what order, and what happens when they are too few. --}}
@php use App\Services\Commerce\RuleWords; use App\Services\Commerce\CommerceWords; @endphp
<x-k.bench>
    <form action="{{ route('admin.commerce.collections.store') }}" method="post" id="cx-form" class="k-pane k-sheet"
          data-k-picks data-find="{{ route('admin.theme.builder.resources') }}" data-labels="{{ route('admin.theme.builder.resource-labels') }}"
          data-off="{{ translate('take_out') }}" data-none="{{ translate('nothing_of_this_name') }}" data-search="{{ translate('search_by_name') }}">
        @csrf
        <h2 class="k-hanging-form__title" id="cx-form-title" data-k-new="{{ translate('new_collection') }}" data-k-change="{{ translate('edit_the_collection') }}">{{ translate('new_collection') }}</h2>

        <x-k.part :title="translate('what_do_you_call_it')">
            <x-k.field :label="translate('name')" for="cx-name" required :hint="translate('you_choose_it_by_this_name_in_the_page_builder')">
                <input type="text" name="name" id="cx-name" class="form-control" required maxlength="120" placeholder="{{ translate('best_selling_vitamins') }}">
            </x-k.field>
        </x-k.part>

        <x-k.part :title="translate('which_products_are_in_it')" :lead="translate('a_product_is_in_it_when_every_condition_is_true_without_a_condition_every_product_on_sale_is')">
            <p class="k-rules__lead">{{ translate('products_whose') }}</p>
            <div class="k-rules" data-k-rules data-k-and="{{ translate('and') }}" data-k-and-then="{{ RuleWords::andThen() }}">
                <div id="cx-rules" class="k-rules__lines"></div>
                @include('admin-views.commerce.partials._rules')
                <input type="hidden" name="rules" id="cx-rules-json" value="[]">
                <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="cx-add-rule"><x-k.icon name="plus" :size="15" /> {{ translate('add_a_condition') }}</button>
            </div>
            <x-k.field :label="translate('products_never_in_it')">
                <div class="cx-pick k-pickfield" data-resource="product" data-role="excluded"></div>
            </x-k.field>
        </x-k.part>

        <x-k.part :title="translate('in_what_order')">
            <x-k.field :label="translate('ranked_by')" for="cx-sort">
                <div class="select-wrapper"><select name="sort_by" id="cx-sort" class="form-select">
                    @foreach ($sorts as $sort)
                        <option value="{{ $sort }}">{{ RuleWords::ofTheOrder(sort: $sort) }}</option>
                    @endforeach
                </select></div>
            </x-k.field>
            <x-k.field :label="translate('products_fixed_at_the_front')" :hint="translate('the_first_you_choose_stands_first_the_second_second')">
                <div class="cx-pick k-pickfield" data-resource="product" data-role="pins"></div>
            </x-k.field>
            <x-k.field :label="translate('products_moved_forward')" :hint="translate('the_higher_the_number_the_further_forward_it_adds_no_product_and_removes_none')">
                <div id="cx-boosts" class="k-rules__lines"></div>
                <template data-k-boost>
                    <div class="cx-boost k-rule k-rule--lift">
                        <div class="select-wrapper k-rule__field"><select class="form-select" data-k-lift="kind" aria-label="{{ translate('choose_what_it_is_about') }}">
                            @foreach ($boostKinds as $kind)
                                <option value="{{ $kind }}">{{ CommerceWords::of(word: $kind) }}</option>
                            @endforeach
                        </select></div>
                        <span class="k-pickfield" data-k-lift="which" data-one></span>
                        <input type="number" class="form-control" min="1" max="1000" value="30" data-k-lift="weight" aria-label="{{ translate('how_far_forward') }}">
                        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-rule__off" aria-label="{{ translate('take_out') }}"><x-k.icon name="close" :size="15" /></button>
                    </div>
                </template>
                <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="cx-add-boost"><x-k.icon name="plus" :size="15" /> {{ translate('move_products_forward') }}</button>
            </x-k.field>
        </x-k.part>

        <x-k.part :title="translate('what_if_the_products_are_too_few')">
            <div class="row g-3">
                <div class="col-md-5">
                    <x-k.field :label="translate('fewest_products_to_show_it_with')" for="cx-min-items" :hint="translate('with_0_it_shows_however_few_they_are')">
                        <input type="number" id="cx-min-items" class="form-control" min="0" max="24" value="0">
                    </x-k.field>
                </div>
                <div class="col-md-7">
                    <x-k.field :label="translate('if_they_are_fewer')" for="cx-fallback-kind">
                        <div class="select-wrapper"><select id="cx-fallback-kind" class="form-select">
                            <option value="hide">{{ translate('hide_the_section') }}</option>
                            <option value="source">{{ translate('show_a_ready_list_of_the_shop') }}</option>
                            <option value="collection">{{ translate('show_another_collection') }}</option>
                        </select></div>
                        <div class="select-wrapper k-fallback" hidden><select id="cx-fallback-source" class="form-select" aria-label="{{ translate('show_a_ready_list_of_the_shop') }}">
                            @foreach ($fallbackSources as $fallbackSource)
                                <option value="{{ $fallbackSource }}">{{ RuleWords::ofTheSource(source: $fallbackSource) }}</option>
                            @endforeach
                        </select></div>
                        <div class="select-wrapper k-fallback" hidden><select id="cx-fallback-collection" class="form-select" aria-label="{{ translate('show_another_collection') }}">
                            @foreach ($collections as $other)
                                <option value="{{ $other->id }}">{{ $other->name }}</option>
                            @endforeach
                        </select></div>
                    </x-k.field>
                </div>
            </div>
            <label class="k-fallback__fill"><input type="checkbox" id="cx-replace" class="form-check-input"> <span>{{ translate('fill_the_empty_places_from_that_list_instead') }}</span></label>
        </x-k.part>

        <input type="hidden" name="merchandising" id="cx-merch-json" value="null">
        <input type="hidden" name="id" id="cx-editing-id" value="" disabled>
        <x-k.save :making="true">
            <button type="button" class="btn btn-secondary px-4" id="cx-cancel-edit" hidden>{{ translate('stop_editing_and_make_a_new_one') }}</button>
            <button type="submit" class="btn btn-primary px-4" id="cx-submit"
                    data-store="{{ route('admin.commerce.collections.store') }}"
                    data-update="{{ route('admin.commerce.collections.update') }}"
                    data-create-label="{{ translate('create_collection') }}"
                    data-update-label="{{ translate('save_Changes') }}">{{ translate('create_collection') }}</button>
        </x-k.save>
    </form>
    <x-slot:side>
        <x-k.look :title="translate('what_is_in_it')" :note="translate('its_photographs_appear_once_it_is_saved')">
            <div class="k-sentence">
                <b dir="auto" data-k-mirror="name" data-k-empty="{{ translate('new_collection') }}"></b>
                <p data-k-sentence data-k-lead="{{ translate('products_whose') }}" data-k-nobody="{{ translate('every_product_on_sale') }}">{{ translate('every_product_on_sale') }}</p>
                <small data-k-order></small>
            </div>
        </x-k.look>
    </x-slot:side>
</x-k.bench>
