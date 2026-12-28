{{-- The road one request for money goes. $stops: [[label, moment or null], …] in their order; $at: the place it has reached; $end: 'paid' | 'refused' | null while it is on its way. --}}
<ol class="k-payroad" @if ($end) data-end="{{ $end }}" @endif>
    @foreach ($stops as $stop => [$label, $moment])
        <li @class(['is-done' => $stop < $at, 'is-now' => $stop === $at]) @if ($stop === $at) aria-current="step" @endif>
            <i aria-hidden="true">@if ($stop === $at && $end)<x-k.icon :name="$end === 'paid' ? 'check' : 'close'" :size="13" />@endif</i>
            <span>{{ $label }}</span>
            @if ($moment)<time datetime="{{ $moment->toIso8601String() }}">{{ dateForItsReaders($moment, 'j M Y') }}</time>@endif
        </li>
    @endforeach
</ol>
