<aside class="lk-floating is-{{ $s['style'] }} is-at-{{ $s['place'] }}" aria-label="{{ $s['text'] }}" hidden
       data-lk-floating="{{ $__section['uuid'] ?? $__section['id'] ?? $loop->index }}" data-after="{{ (int) $s['after_seconds'] }}" data-closed-for="{{ (int) $s['closed_for_days'] }}">
    @if ($s['image'])<span class="lk-floating__picture">@include('theme-sections.partials.picture', ['card' => ['image_alt' => ' '] + $s, 'section' => $s])</span>@endif
    <span class="lk-floating__words"><b>{{ $s['text'] }}</b>@if ($s['detail'])<small>{{ $s['detail'] }}</small>@endif</span>
    @if ($s['link'])<a class="ml-btn" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('shop_now') }}</a>@endif
    <button type="button" class="lk-floating__close" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
</aside>
