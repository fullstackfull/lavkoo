@props(['id', 'title' => null, 'text' => null, 'kind' => 'dialog', 'wide' => null])
{{-- kind: dialog (in the middle) | drawer (along the side) | near (beside the button that opens it); on a phone each comes from below. Opened by `data-lk-open="id"` or lk.open(id), shut by `data-lk-shut`,
     by Escape and by a press beside it. A form may stand around the slots: put it in the default slot and give the button in `foot` its `form`. --}}
<dialog id="{{ $id }}" {{ $attributes->class(['lk-window', "is-{$kind}"]) }} @if ($title) aria-labelledby="{{ $id }}-title" @endif @if ($wide) style="--lk-window:{{ (int) $wide }}px" @endif>
    <div class="lk-window__head">
        <div>@if ($title)<h2 class="lk-window__title" id="{{ $id }}-title">{{ $title }}</h2>@endif @if ($text)<p class="lk-window__text">{{ $text }}</p>@endif {{ $head ?? '' }}</div>
        <button type="button" class="lk-window__shut" data-lk-shut aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
    </div>
    <div class="lk-window__body">{{ $slot }}</div>
    @isset($foot)<div class="lk-window__foot">{{ $foot }}</div>@endisset
</dialog>
