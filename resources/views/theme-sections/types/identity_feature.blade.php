{{-- One of the people or shops, large, with the products they recommend beside or under the card. --}}
@php
    ['card' => $card, 'look' => $look, 'goods' => $goods] = $person;
@endphp
<x-lk.area name="people" later />
@include('theme-sections.partials.heading', ['head' => ['title' => '', 'way' => null, 'row' => null]])
<div @class(['lk-people__one', 'is-' . $look['card'], 'has-goods' => $goods->isNotEmpty()])>
    @include('web-views.profiles._card')
    @if ($goods->isNotEmpty())
        <div class="lk-people__goods">@foreach ($goods as $product)<div>@include('web-views.partials._inline-single-product-without-eye', ['product' => $product])</div>@endforeach</div>
    @endif
</div>
