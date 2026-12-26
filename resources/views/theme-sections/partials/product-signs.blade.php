{{-- The signs a merchant wrote for this product. They are one button, so a finger has room for it however many there are, and it opens what they mean. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
@if ($__signs = $__card->signsOn(product: $product))
    <button type="button" class="lk-signs" data-lk-signs="{{ implode(' ', array_column($__signs, 'id')) }}" aria-haspopup="dialog">
        @foreach ($__signs as $__sign)<span class="lk-sign is-{{ $__sign['tone'] }}">{{ $__sign['text'] }}</span>@endforeach
    </button>
@endif
