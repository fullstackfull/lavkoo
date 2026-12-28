@props(['form' => null, 'making' => false])
{{-- The bar at the foot of a form. The buttons of the page stand in it. forms.js names what was changed, or, for something new, what is still missing. It must stand inside the form, or name it. --}}
<div {{ $attributes->merge(['class' => 'k-save' . ($making ? ' k-save--making' : '')]) }} data-k-save="{{ $form }}"
     @if ($making) data-k-missing="{{ translate('still_missing') }}" data-k-ready="{{ translate('all_that_is_needed_is_there') }}" @else data-k-said="{{ translate('changed_so_far') }}" @endif>
    <p class="k-save__said" role="status"><i class="k-save__mark" aria-hidden="true"></i><span>@if ($making){{ translate('all_that_is_needed_is_there') }}@else{{ translate('nothing_changed_yet') }}@endif</span></p>
    {{ $slot }}
</div>
