@if($web_config['digital_product_setting'])
    <fieldset class="lk-narrow__part">
        <legend>{{ translate('product_Type') }}</legend>
        <div class="lk-chips">
            @foreach (['all' => 'All', 'physical' => 'physical', 'digital' => 'digital'] as $__type => $__says)
                @if (($dataFrom ?? '') === 'vendors')
                    <x-lk.chip :href="app(\App\Services\Storefront\ChosenFilters::class)->addressWith(request: request(), chosen: $__type === 'all' ? [] : ['product_type' => $__type], instead: ['product_type', 'publishing_house_id', 'author_id'])" :on="(in_array(request('product_type'), ['physical', 'digital'], true) ? request('product_type') : 'all') === $__type">{{ translate($__says) }}</x-lk.chip>
                    @continue
                @endif
                <x-lk.chip><x-slot:input><input type="radio" class="product-list-filter-input" name="product_type" value="{{ $__type }}" @checked((in_array(request('product_type'), ['physical', 'digital'], true) ? request('product_type') : 'all') === $__type)></x-slot:input>{{ translate($__says) }}</x-lk.chip>
            @endforeach
        </div>
    </fieldset>
@endif
