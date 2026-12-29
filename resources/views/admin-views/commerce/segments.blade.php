@extends('layouts.admin.app')

@section('title', translate('customer_segments'))

@section('content')
    @php
        use App\Services\Commerce\RuleWords;

        $ruleFields = collect($fields)->mapWithKeys(static fn (string $field): array => [$field => ['label' => RuleWords::ofTheCustomer(field: $field), 'type' => 'numeric', 'operators' => $operators]])->all();
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('customer_segments')" :subtitle="translate('show_a_part_of_the_shop_to_some_customers_only')">
            <x-slot:actions>
                @if ($ready && $editable)
                    <x-k.button variant="primary" icon="plus" data-k-make data-k-new-one>{{ translate('new_segment') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.commerce._nav', ['current' => 'segments'])

        @if (!$enabled)
            <x-k.word tone="warning">{{ translate('commerce_experience_is_switched_off') }}. {{ translate('until_then_no_group_changes_anything_in_the_shop') }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.empty scene="parcel" :title="translate('the_segment_table_has_not_been_migrated_yet')">
                <x-slot:action><code dir="ltr">php artisan migrate</code></x-slot:action>
            </x-k.empty>
        @else
            @if ($sizes && $segments->isNotEmpty())
                @include('admin-views.commerce.partials._crowd')
            @endif

            @if ($editable)
                <x-k.maker :open="$segments->isEmpty()">
                    <x-k.bench>
                        <form action="{{ route('admin.commerce.segments.store') }}" method="post" id="sg-form" class="k-pane k-sheet">
                            @csrf
                            <h2 class="k-hanging-form__title" id="sg-form-title" data-k-new="{{ translate('new_segment') }}" data-k-change="{{ translate('edit_the_segment') }}">{{ translate('new_segment') }}</h2>
                            <x-k.part :title="translate('what_do_you_call_it')">
                                <x-k.field :label="translate('name')" for="sg-name" required :hint="translate('you_choose_it_by_this_name_in_the_page_builder')">
                                    <input type="text" name="name" id="sg-name" class="form-control" required maxlength="120" placeholder="{{ translate('repeat_buyer') }}">
                                </x-k.field>
                            </x-k.part>
                            <x-k.part :title="translate('who_is_in_it')" :lead="translate('a_customer_is_in_it_when_every_condition_is_true_visitors_who_did_not_sign_in_are_in_none')">
                                <p class="k-rules__lead">{{ translate('customers_whose') }}</p>
                                <div class="k-rules" data-k-rules data-k-and="{{ translate('and') }}" data-k-and-then="{{ RuleWords::andThen() }}">
                                    <div id="sg-rules" class="k-rules__lines"></div>
                                    @include('admin-views.commerce.partials._rules')
                                    <input type="hidden" name="rules" id="sg-rules-json" value="[]">
                                    <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="sg-add-rule"><x-k.icon name="plus" :size="15" /> {{ translate('add_a_condition') }}</button>
                                </div>
                                @if (\App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled())
                                    <p class="k-rules__note">{{ translate('what_they_spent_adds_the_orders_of_every_market_as_they_are_written_without_changing_the_currency') }}</p>
                                @endif
                            </x-k.part>
                            <input type="hidden" name="id" id="sg-editing-id" value="" disabled>
                            <x-k.save :making="true">
                                <button type="button" class="btn btn-secondary px-4" id="sg-cancel-edit" hidden>{{ translate('stop_editing_and_make_a_new_one') }}</button>
                                <button type="submit" class="btn btn-primary px-4" id="sg-submit"
                                        data-store="{{ route('admin.commerce.segments.store') }}"
                                        data-update="{{ route('admin.commerce.segments.update') }}"
                                        data-create-label="{{ translate('create_segment') }}"
                                        data-update-label="{{ translate('save_Changes') }}">{{ translate('create_segment') }}</button>
                            </x-k.save>
                        </form>
                        <x-slot:side>
                            <x-k.look :title="translate('who_is_in_the_group')" :note="translate('how_many_they_are_is_counted_from_the_orders_once_it_is_saved')">
                                <div class="k-sentence">
                                    <b dir="auto" data-k-mirror="name" data-k-empty="{{ translate('new_segment') }}"></b>
                                    <p data-k-sentence data-k-lead="{{ translate('customers_whose') }}" data-k-nobody="{{ translate('it_has_no_condition_yet_so_nobody_is_in_it') }}">{{ translate('it_has_no_condition_yet_so_nobody_is_in_it') }}</p>
                                </div>
                            </x-k.look>
                        </x-slot:side>
                    </x-k.bench>
                </x-k.maker>
            @else
                <x-k.word>{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</x-k.word>
            @endif

            @if ($segments->isNotEmpty())
                <ul class="k-groups">
                    @foreach ($segments as $segment)
                        @include('admin-views.commerce.partials._segment')
                    @endforeach
                </ul>
            @else
                <x-k.empty scene="heart" :title="translate('no_group_of_customers_yet')" :text="translate('make_one_and_choose_it_in_the_page_builder_under_who_sees_a_section')" />
            @endif
        @endif
    </div>
    @stack('commerce-windows')
@endsection
