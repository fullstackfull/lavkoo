{{-- The ring of an account, an arc for every step of its ladder, lit where it is switched on; the flag of its market stands inside. Expects $held, $steps and $market (?string). --}}
@use('App\Services\Storefront\StorefrontChoice')
<span class="k-stepring" role="img" aria-label="{{ translate('switched_on_modes') }}: {{ $held }} / {{ $steps }}">
    <svg viewBox="0 0 100 100" aria-hidden="true">
        @for ($step = 0; $step < $steps; $step++)<circle cx="50" cy="50" r="44" pathLength="{{ $steps * 10 }}" @class(['is-lit' => $step < $held]) stroke-dasharray="7 {{ $steps * 10 - 7 }}" stroke-dashoffset="{{ -$step * 10 }}" />@endfor
    </svg>
    @if ($market)<img src="{{ StorefrontChoice::flagOf(country: $market) }}" alt="" width="38" height="38" loading="lazy">@else<x-k.icon name="store" :size="30" />@endif
</span>
