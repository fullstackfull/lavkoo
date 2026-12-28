@props(['of' => 'words', 'count' => 1])
{{-- Where something will stand in a moment. of: words | card | row. --}}
@for ($bone = 0; $bone < (int) $count; $bone++)
    <div {{ $attributes->class(['lk-bones']) }} aria-hidden="true">@if ($of === 'card')<i class="is-photo"></i><i></i><i class="is-short"></i>@elseif ($of === 'row')<i class="is-round"></i><i></i>@else<i class="is-title"></i><i></i><i></i><i class="is-short"></i>@endif</div>
@endfor
