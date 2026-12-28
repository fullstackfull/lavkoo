@props(['photo', 'name', 'what' => null, 'at' => null, 'stars' => 0, 'count' => null, 'facts' => null, 'closed' => null, 'scene' => null])
{{-- Somebody, as one meets him: his picture in the niche, his name, what others say of him, and the ways to him (slot). A shop, a courier. --}}
<section {{ $attributes->class(['lk-pane', 'lk-who']) }}>
    <x-lk.arch class="lk-who__photo" :src="$photo" :href="$at" :width="260" :height="320" :tabindex="$at ? '-1' : null" :aria-hidden="$at ? 'true' : null" early />
    <div class="lk-who__said">
        @if ($what)<p class="lk-who__what">{{ $what }}</p>@endif
        <h2 dir="auto">@if ($at)<a href="{{ $at }}">{{ $name }}</a>@else{{ $name }}@endif</h2>
        @if ($stars > 0)
            <x-lk.stars :value="number_format($stars, 1)" :count="$count" />
        @else
            <p class="lk-who__facts">{{ translate('nobody_has_rated_it_yet') }}</p>
        @endif
        @if ($facts)<p class="lk-who__facts">{{ $facts }}</p>@endif
        @if ($closed)<p class="lk-state is-waiting"><x-lk.icon name="moon" />{{ $closed }}</p>@endif
        {{ $slot }}
    </div>
    @if ($scene)<x-lk.scene :name="$scene" :height="150" class="lk-who__scene" />@endif
</section>
