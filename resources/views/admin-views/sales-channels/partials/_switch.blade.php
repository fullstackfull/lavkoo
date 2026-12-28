{{-- A switch that posts 0 when off and 1 when on. Expects $name, $id, $label, $checked; optional $help and $disabled (shown, not changeable). --}}
<div class="k-turnon">
    <input type="hidden" name="{{ $name }}" value="0">
    <label for="{{ $id }}">{{ $label }}</label>
    <input class="k-switch" type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @checked($checked) @disabled($disabled ?? false)>
    @isset($help)<p>{{ $help }}</p>@endisset
</div>
