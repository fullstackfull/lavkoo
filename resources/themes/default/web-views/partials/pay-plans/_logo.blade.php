{{-- The provider by its own file, and by its name where it gave none. The name stays readable for whoever does not see the picture. --}}
@if ($one['logo'])
    <span class="lk-later__logo"><img class="is-by-day" src="{{ $one['logo']['light'] }}" alt="{{ $one['name'] }}" height="24" loading="lazy" decoding="async"><img class="is-by-night" src="{{ $one['logo']['dark'] }}" alt="" height="24" loading="lazy" decoding="async"></span>
@else
    <bdi class="lk-later__name">{{ $one['name'] }}</bdi>
@endif
