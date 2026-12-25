@if (!empty($s['eyebrow']) || !empty($s['title']) || !empty($s['subtitle']))
    <div class="ml-sec-head ml-reveal">
        <div>
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        </div>
    </div>
@endif
