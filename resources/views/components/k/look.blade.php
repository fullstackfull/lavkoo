@props(['title' => null, 'note' => null])
{{-- The lit stage beside a form: the thing itself, as the person it is for will see it. --}}
<section {{ $attributes->merge(['class' => 'k-pane k-night k-look']) }} aria-label="{{ $title ?? translate('what_customers_see') }}">
    <i class="k-look__light" aria-hidden="true"></i>
    <header class="k-look__head"><h2 class="k-look__title">{{ $title ?? translate('what_customers_see') }}</h2>{{ $beside ?? '' }}<button type="button" class="k-round k-look__fold" aria-expanded="false" aria-label="{{ $title ?? translate('what_customers_see') }}"><x-k.icon name="chevron-down" /></button></header>
    {{ $slot }}
    @if ($note)<p class="k-look__note">{{ $note }}</p>@endif
</section>
