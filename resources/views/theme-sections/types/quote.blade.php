@use('App\Services\Theme\Experience\ExperienceContrast')
@php $band = $s['style'] === 'band' ? $s['band_color'] : null; @endphp
<figure class="lk-saying is-{{ $s['style'] }} is-{{ $s['size'] }} {{ $s['image'] ? 'has-portrait' : '' }} ml-reveal" @if ($band) style="--lk-panel:{{ $band }};--lk-ink:{{ app(ExperienceContrast::class)->inkOn(ground: $band) }}" @endif>
    @if ($s['image'])<div class="lk-saying__portrait">@include('theme-sections.partials.picture', ['card' => $s + ['title' => $s['name']], 'section' => $s])</div>@endif
    <blockquote><p dir="auto">{{ $s['words'] }}</p></blockquote>
    <figcaption><b>{{ $s['name'] }}</b>@if ($s['role'])<span>{{ $s['role'] }}</span>@endif</figcaption>
</figure>
