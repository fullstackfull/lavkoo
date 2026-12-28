{{-- The niche beside the form: the picture that was chosen and the name of the product, as they will stand together. --}}
<x-k.look :title="translate('how_it_will_stand')" :note="translate('only_one_product_is_shown_at_a_time')">
    <div class="k-alcove k-alcove--small">
        <div class="k-alcove__arch"><x-k.scene name="bottle_full" :height="120" /></div>
        <div class="k-alcove__shelf">
            <img data-k-mirror-picture="image" src="{{ $picture }}" alt="" @if (!$picture) hidden @endif>
            <b class="k-alcove__name" data-k-mirror="product_id" data-k-placeholder="{{ translate('select_Product') }}">{{ $mostDemandedProduct?->product?->name ?? translate('select_Product') }}</b>
        </div>
    </div>
</x-k.look>
