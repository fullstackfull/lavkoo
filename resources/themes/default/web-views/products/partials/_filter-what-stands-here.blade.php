{{-- What is in stock, what is on offer and how it is rated. Expects $filterChoices. Only what some product of the list answers to is written. --}}
@php
    $__ticks = array_filter(['in_stock' => 'only_what_is_in_stock', 'on_offer' => 'only_what_is_on_offer'], fn ($says, $name) => $filterChoices[$name] || request()->boolean($name), ARRAY_FILTER_USE_BOTH);
    $__stars = is_numeric(request('min_rating')) ? (int) request('min_rating') : 0;
@endphp
@if ($__ticks !== [])
    <fieldset class="lk-narrow__part">
        <legend>{{ translate('availability') }}</legend>
        <div class="lk-chips">
            @foreach ($__ticks as $__name => $__says)
                <x-lk.chip><x-slot:input><input type="checkbox" class="product-list-filter-input" name="{{ $__name }}" value="1" @checked(request()->boolean($__name))></x-slot:input>{{ translate($__says) }}</x-lk.chip>
            @endforeach
        </div>
    </fieldset>
@endif
@if ($filterChoices['min_rating'] !== [])
    <fieldset class="lk-narrow__part">
        <legend>{{ translate('rating') }}</legend>
        <div class="lk-chips">
            @foreach ([0, ...$filterChoices['min_rating']] as $__least)
                <x-lk.chip><x-slot:input><input type="radio" class="product-list-filter-input" name="min_rating" value="{{ $__least ?: 'all' }}" @checked($__stars === $__least)></x-slot:input>{{ $__least ? strtr(translate('from_:stars_stars'), [':stars' => $__least]) : translate('All') }}</x-lk.chip>
            @endforeach
        </div>
    </fieldset>
@endif
