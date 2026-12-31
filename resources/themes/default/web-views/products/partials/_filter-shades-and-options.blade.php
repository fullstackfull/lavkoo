{{-- The shades, the shop's own attributes and what the products tell of themselves: what some product of the list comes in. Expects $filterChoices. --}}
@php
    $__filters = app(\App\Services\Storefront\ChosenFilters::class);
    $__asked = \App\Services\Catalogue\ProductFilters::asked(request: request());
    $__chosenOptions = array_filter((array) request('attribute_options', []), 'is_string');
    $__row = fn (string $key, array $chosen, string $id, string $name, ?string $shade = null) => [
        'id' => $id, 'name' => $name, 'count' => null, 'shade' => $shade, 'on' => in_array($id, $chosen, true),
        'href' => $__filters->addressWith(request: request(), chosen: [$key => array_values(array_unique([...$chosen, $id]))]),
    ];
@endphp
@if ($filterChoices['colors'] !== [])
    @include('web-views.products.partials._filter-names', ['title' => translate('shade'), 'key' => 'color_ids', 'search' => translate('search_by_shade'), 'rows' => array_map(fn ($color) => $__row(key: 'color_ids', chosen: $__asked['color_ids'], id: $color['code'], name: $color['name'], shade: $color['code']), $filterChoices['colors'])])
@endif
@foreach ($filterChoices['attributes'] as $__attribute)
    @include('web-views.products.partials._filter-names', ['title' => $__attribute['name'], 'key' => 'attribute_options', 'search' => null, 'rows' => array_map(fn ($option) => $__row(key: 'attribute_options', chosen: array_values($__chosenOptions), id: $__attribute['id'] . ':' . $option, name: $option), $__attribute['options'])])
@endforeach
@foreach ($filterChoices['facts'] ?? [] as $__fact)
    @include('web-views.products.partials._filter-names', ['title' => $__fact['name'], 'key' => 'fact_choices', 'search' => null, 'rows' => array_map(fn ($choice) => $__row(key: 'fact_choices', chosen: array_values(array_filter((array) request('fact_choices', []), 'is_string')), id: (string) $choice['id'], name: $choice['name']), $__fact['choices'])])
@endforeach
