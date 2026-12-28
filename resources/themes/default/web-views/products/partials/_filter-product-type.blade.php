@if($web_config['digital_product_setting'])
    <fieldset class="lk-narrow__part">
        <legend>{{ translate('product_Type') }}</legend>
        <div class="lk-chips">
            @foreach (['all' => 'All', 'physical' => 'physical', 'digital' => 'digital'] as $__type => $__says)
                <x-lk.chip><x-slot:input><input type="radio" class="product-list-filter-input" name="product_type" value="{{ $__type }}" @checked((in_array(request('product_type'), ['physical', 'digital'], true) ? request('product_type') : 'all') === $__type)></x-slot:input>{{ translate($__says) }}</x-lk.chip>
            @endforeach
        </div>
    </fieldset>
@endif
