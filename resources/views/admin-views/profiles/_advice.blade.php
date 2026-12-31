{{-- What the figures suggest: the first on the stage, the others in one open list. Pass $findings and $leads, which gives the address of the form a finding is accepted in, or nothing. --}}
@php
    use Modules\AI\app\Services\CreatorAdvice\Finding;
    $__first = $findings[0];
@endphp
<section class="k-pane k-night k-stage k-advised-first" aria-label="{{ $__first->says }}">
    <div>
        <small>{{ Finding::kindInWords($__first->kind) }}</small>
        <h2>{{ $__first->says }}</h2>
        @if ($__first->about !== '')<b dir="auto">{{ $__first->about }}</b>@endif
        <p>{{ $__first->why }}</p>
        @if ($__address = $leads($__first))<a class="k-btn k-btn--primary" href="{{ $__address }}">{{ $__first->button() }}</a>@endif
    </div>
    <dl>
        @foreach ($__first->figures as $__name => $__figure)<div><dt>{{ $__name }}</dt><dd @class(['k-num' => is_int($__figure), 'is-words' => !is_int($__figure)])>{{ is_int($__figure) ? number_format($__figure) : $__figure }}</dd></div>@endforeach
    </dl>
</section>
@if (count($findings) > 1)
    <ul class="k-advised">
        @foreach (array_slice($findings, 1) as $__one)
            <li>
                <div>
                    <small>{{ Finding::kindInWords($__one->kind) }}</small>
                    <b>{{ $__one->says }}</b>
                    @if ($__one->about !== '')<span dir="auto">{{ $__one->about }}</span>@endif
                    <p>{{ $__one->why }}</p>
                </div>
                <dl>
                    @foreach ($__one->figures as $__name => $__figure)<div><dt>{{ $__name }}</dt><dd @class(['k-num' => is_int($__figure), 'is-words' => !is_int($__figure)])>{{ is_int($__figure) ? number_format($__figure) : $__figure }}</dd></div>@endforeach
                </dl>
                @if ($__address = $leads($__one))<a class="k-btn k-btn--secondary" href="{{ $__address }}">{{ $__one->button() }}</a>@endif
            </li>
        @endforeach
    </ul>
@endif
