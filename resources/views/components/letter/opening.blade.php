@use('App\Services\Notification\LetterBrand')
@props(['icon', 'image' => null])
<div class="lk-mail-opening">
    <img id="view-mail-icon" src="{{ $image ?: LetterBrand::picture(name: $icon) }}" width="96" alt="">
    <h1 dir="auto" class="view-mail-title">{{ $slot }}</h1>
</div>
