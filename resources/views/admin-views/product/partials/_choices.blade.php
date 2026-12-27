@php
    use App\Services\Catalogue\AttributeOptionValues;
    use App\Services\Storefront\StorefrontCatalog;
    use App\Services\Storefront\StorefrontContext;

    $marketOfTheProduct = data_get($product ?? null, StorefrontCatalog::COLUMN);
    $recordedValuesOf = static function ($attributeId) use ($marketOfTheProduct): array {
        $market = $marketOfTheProduct ?? (app()->bound(StorefrontContext::class)
            ? app(StorefrontContext::class)->storefront
            : null);

        return app(AttributeOptionValues::class)->valuesFor($attributeId, $market);
    };
@endphp

@foreach($choice_options as $key=>$choice)
    @php($attributeId = $choice_no[$key] ?? '')
    @php($recordedValues = $recordedValuesOf($attributeId))
    <div class="col-md-12 col-lg-6">
        <div class="form-group mb-0">
            <input type="hidden" name="choice_no[]" value="{{ $attributeId }}">
            <label class="form-label">{{ $choice['title'] }}</label>
            <input type="text" name="choice[]" value="{{ $choice['title'] }}" hidden>
            <div class="">
                <input type="text" class="form-control call-update-sku alpha-numeric-input"
                       id="choice-options-{{ $attributeId }}"
                       name="choice_options_{{$attributeId}}[]"
                       data-role="tagsinput"
                       value="@foreach($choice['options'] as $c){{$c.','}}@endforeach">
            </div>
            @if(count($recordedValues) > 0)
                <div class="d-flex flex-wrap gap-1 mt-1 recorded-option-values"
                     data-target-input="choice-options-{{ $attributeId }}">
                    @foreach($recordedValues as $value => $label)
                        <button type="button" class="btn btn-sm btn-outline-primary recorded-option-value"
                                data-value="{{ $value }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endforeach

@once
    @push('script')
        <script>
            // A recorded value is ADDED to the field an operator can still type into: the list is a suggestion and never a restriction
            // (B-18). Nothing is rendered, and so nothing runs, until an operator records values for an attribute.
            $(document).on('click', '.recorded-option-value', function () {
                const container = $(this).closest('.recorded-option-values');
                const input = $('#' + container.data('target-input'));

                if (input.length === 0) {
                    return;
                }

                input.tagsinput('add', $(this).data('value'));
                input.trigger('change');
            });
        </script>
    @endpush
@endonce
