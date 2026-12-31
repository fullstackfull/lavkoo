@extends('layouts.admin.app')

@section('title', translate('what_products_tell'))

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_products_tell')" :subtitle="translate('ingredients_how_to_use_skin_type_each_in_a_field_of_its_own')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" :href="route('admin.product-facts.create')">{{ translate('a_new_field') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @if (!$areTold)
            <div class="k-pane k-trait-values mb-3">
                <h2>{{ translate('nothing_of_this_is_asked_for_or_shown_yet') }}</h2>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.settings.features.index') }}">{{ translate('switch_it_on') }}</a>
            </div>
        @endif

        @if ($facts->isEmpty())
            <x-k.empty scene="bottle_empty" :title="translate('no_field_yet')" :text="translate('write_the_first_one_such_as_ingredients_or_skin_type')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.product-facts.create') }}">{{ translate('a_new_field') }}</a></x-slot:action>
            </x-k.empty>
        @else
            <section class="k-pane k-traits">
                <ul>
                    @foreach ($facts as $fact)
                        <li class="k-trait">
                            <div class="k-trait__name">
                                <h2><a href="{{ route('admin.product-facts.edit', ['fact' => $fact->id]) }}" dir="auto">{{ $fact->told() }}</a></h2>
                                <p>{{ translate('products') }}: <b class="k-num">{{ number_format($fact->products_count) }}</b></p>
                            </div>
                            <div class="k-strips">
                                @if (!$fact->is_on)<x-k.badge>{{ translate('switched_off') }}</x-k.badge>@endif
                                @forelse (array_filter(array_map(fn ($id) => $departments->get($id)?->name, $fact->category_ids ?? [])) as $department)
                                    <x-k.chip :key="translate('category')">{{ $department }}</x-k.chip>
                                @empty
                                    <x-k.chip>{{ translate('all_categories') }}</x-k.chip>
                                @endforelse
                                @if ($fact->may_narrow)<x-k.chip>{{ translate('customers_filter_by_it') }}</x-k.chip>@endif
                                @if ($fact->hasChoices())
                                    @foreach ($fact->choices->take(9) as $choice)<span class="k-strip"><bdi>{{ $choice->told() }}</bdi></span>@endforeach
                                    @if ($fact->choices->count() > 9)<a class="k-strip k-strip--more" href="{{ route('admin.product-facts.edit', ['fact' => $fact->id]) }}">{{ strtr(translate('and_:values_more'), [':values' => countOf(of: 'value', count: $fact->choices->count() - 9)]) }}</a>@endif
                                @else
                                    <x-k.chip>{{ translate('a_text_of_its_own') }}</x-k.chip>
                                @endif
                            </div>
                            <div class="k-twig__ways">
                                <a class="k-round k-round--small" href="{{ route('admin.product-facts.edit', ['fact' => $fact->id]) }}" aria-label="{{ translate('edit') }}: {{ $fact->told() }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="16" /></a>
                                <button type="button" class="k-round k-round--small delete-data" data-id="product-fact-{{ $fact->id }}" aria-label="{{ translate('delete') }}: {{ $fact->told() }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                                <form action="{{ route('admin.product-facts.delete', ['fact' => $fact->id]) }}" method="post" id="product-fact-{{ $fact->id }}">@csrf</form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
