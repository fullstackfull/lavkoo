{{-- What the product already comes in besides its colours, and the values the shop has recorded for it. --}}
@foreach($choice_options as $key=>$choice)
    @php($attributeId = $choice_no[$key] ?? '')
    <div class="k-field">
        <input type="hidden" name="choice_no[]" value="{{ $attributeId }}">
        <input type="hidden" name="choice[]" value="{{ $choice['title'] }}">
        <label class="k-field__label" for="choice-options-{{ $attributeId }}">{{ $choice['title'] }}</label>
        <input type="text" class="form-control call-update-sku alpha-numeric-input" id="choice-options-{{ $attributeId }}" name="choice_options_{{$attributeId}}[]" data-role="tagsinput"
               value="@foreach($choice['options'] as $c){{$c.','}}@endforeach">
        @include('admin-views.product.making._known-values')
    </div>
@endforeach
