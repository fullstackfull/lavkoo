{{-- One way to pay, as a plate that is chosen: $id of its radio (the form it sends is called $id . '_form'), $title, $text: what it means in one sentence, $icon or $image: the mark of the provider,
     $says: what the button of the page says once it is chosen, $terms: whether the texts beside that button must be agreed to first (as ever: paying by hand and from the wallet never asked). --}}
<label class="lk-way__plate">
    <input type="radio" id="{{ $id }}" @if ($isOnline ?? false) name="online_payment" value="{{ $id }}" @endif data-lk-way data-lk-do="{{ $says }}" @if ($terms ?? true) data-lk-terms @endif @checked($chosen ?? false) @disabled($shut ?? false)>
    <span class="lk-way__sign" aria-hidden="true">@if ($image ?? false)<img src="{{ $image }}" alt="" width="40" height="40" loading="lazy" decoding="async">@else<x-lk.icon :name="$icon" />@endif</span>
    <span class="lk-way__said"><b>{{ $title }}</b><span>{{ $text }}</span></span>
    <span class="lk-way__mark" aria-hidden="true"><x-lk.icon name="check" /></span>
</label>
