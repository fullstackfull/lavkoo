@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- One client comes in by one door: the key that opens most of what stands behind it, and how many ask for none. --}}
@php
    $asks = collect($data['endpoints'])->countBy(static fn (array $endpoint): string => $endpoint['auth']['required'] ? $endpoint['auth']['mechanism'] : 'public');
    $usual = $asks->except('public')->sortDesc()->keys()->first() ?? 'public';
    $key = Words::ofAuth(mechanism: $usual);
    $header = collect($data['endpoints'])->first(static fn (array $endpoint): bool => $endpoint['auth']['mechanism'] === $usual)['auth']['header'] ?? null;
@endphp
@if ($data['endpoints'] !== [])
    <section class="k-pane k-threshold">
        <div class="k-threshold__arch" aria-hidden="true"><b class="k-num">{{ number_format($data['total']) }}</b><span>{{ translate('endpoints') }}</span></div>
        <div class="k-threshold__says">
            <h2><x-k.icon name="key" :size="19" /> {{ $key['name'] }}</h2>
            <p>{{ $key['says'] }}</p>
            @if (str_contains($header ?? '', ': '))@include('admin-views.telemetry.developer._code', ['code' => $header, 'language' => 'http'])@endif
            <p class="k-threshold__open">{{ translate('open_to_everybody') }}: <b class="k-num">{{ $asks['public'] ?? 0 }}</b> <a href="{{ route('admin.developer.section', ['section' => 'authentication']) }}">{{ translate('all_the_keys') }}</a></p>
        </div>
    </section>
@endif
@include('admin-views.telemetry.developer._shelf', ['data' => $data, 'section' => $section, 'usual' => $usual])
