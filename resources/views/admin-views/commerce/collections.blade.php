@extends('layouts.admin.app')

@section('title', translate('product_collections'))

@section('content')
    @php
        use App\Services\Commerce\RuleWords;

        $ruleFields = collect($fields)->map(static fn (array $field, string $name): array => ['label' => RuleWords::ofTheProduct(field: $name)] + $field)->all();
        $live = $collections->where('status', true);
    @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('product_collections')" :subtitle="translate('a_collection_fills_itself_with_products_by_your_conditions_choose_it_in_a_section_of_a_page_to_show_it')">
            <x-slot:actions>
                @if ($ready && $editable)
                    <x-k.button variant="primary" icon="plus" data-k-make data-k-new-one>{{ translate('new_collection') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.commerce._nav', ['current' => 'collections'])

        @if (!$enabled)
            <x-k.word tone="warning">{{ translate('commerce_experience_is_switched_off') }}. {{ translate('until_then_no_collection_fills_a_section_of_the_shop') }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.empty scene="parcel" :title="translate('the_collection_tables_have_not_been_migrated_yet')">
                <x-slot:action><code dir="ltr">php artisan migrate</code></x-slot:action>
            </x-k.empty>
        @else
            @if ($live->isNotEmpty() && $enabled)
                <section class="k-pane k-night k-stage k-fan" id="collection-on-the-table" aria-live="polite" data-k-fan data-k-none="{{ translate('no_products_match_right_now') }}" data-k-failed="{{ translate('preview_failed') }}">
                    <header><h2 data-k-fan-name dir="auto">{{ $live->first()->name }}</h2><p data-k-fan-note>{{ translate('what_the_shop_shows_of_it_now_in_this_order') }}</p></header>
                    <ol class="cx-preview-result" data-k-first="{{ $live->first()->id }}"></ol>
                    <p class="k-fan__named" data-k-fan-said></p>
                </section>
            @endif

            @if ($editable)
                <x-k.maker :open="$collections->isEmpty()">
                    @include('admin-views.commerce.partials._collection-form')
                </x-k.maker>
            @else
                <x-k.word>{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</x-k.word>
            @endif

            @if ($collections->isNotEmpty())
                <ul class="k-stacks">
                    @foreach ($collections as $collection)
                        @include('admin-views.commerce.partials._collection')
                    @endforeach
                </ul>
                <p class="k-stacks__age">
                    @if ($metricsAge)
                        {{ translate('sales_views_and_ratings_were_counted') }}: {{ dateForItsReaders(date: $metricsAge, format: 'j M Y, H:i') }}
                    @else
                        {{ translate('sales_views_and_ratings_were_never_counted_an_order_or_condition_built_on_them_does_not_work_until_this_runs') }} <code dir="ltr">php artisan commerce:metrics-refresh</code>
                    @endif
                </p>
            @else
                <x-k.empty scene="shelf" :title="translate('no_collection_yet')" :text="translate('make_one_then_choose_it_as_the_source_of_a_product_section_in_the_page_builder')" />
            @endif
        @endif
    </div>
    @stack('commerce-windows')
@endsection
