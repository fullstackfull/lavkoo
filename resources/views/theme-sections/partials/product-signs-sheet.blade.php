{{-- What the signs on the cards mean. It stands in the page once, and a card opens it at its own signs. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
<dialog class="lk-signs-sheet" id="lk-signs-sheet" aria-label="{{ translate('about_this_sign') }}">
    <form method="dialog"><button class="lk-signs-sheet__close" aria-label="{{ translate('close') }}">&times;</button></form>
    @foreach ($__card->signsOfTheShop() as $__sign)
        <article data-lk-sign="{{ $__sign['id'] }}" hidden>
            @if ($__sign['image'])<span class="lk-signs-sheet__picture">@include('theme-sections.partials.picture', ['card' => $__sign])</span>@endif
            <h2><span class="lk-sign is-{{ $__sign['tone'] }}">{{ $__sign['text'] }}</span></h2>
            @if ($__sign['body'])<p>{!! nl2br(e($__sign['body'])) !!}</p>@endif
            @if ($__sign['link'])<a class="ml-btn" href="{{ $__sign['link'] }}">{{ $__sign['button_text'] ?: translate('discover') }}</a>@endif
        </article>
    @endforeach
</dialog>
