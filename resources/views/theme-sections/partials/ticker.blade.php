@php $messages = array_values(array_filter(array_column($messages, 'settings'), static fn (array $message): bool => trim((string) ($message['text'] ?? '')) !== '')); @endphp
@if ($messages !== [])
    <div class="lk-ticker is-{{ $s['style'] }} is-{{ $s['size'] }} is-sep-{{ $s['separator'] }} @if ($s['reverse']) is-reverse @endif" style="--lk-round:{{ (int) $s['seconds'] }}s">
        @foreach ([false, true] as $isRepeat)
            <ul @if ($isRepeat) aria-hidden="true" @endif>
                @for ($times = 0; $times < max(1, (int) ceil(8 / count($messages))); $times++)
                    @foreach ($messages as $message)
                        <li @if ($times > 0) aria-hidden="true" @endif>
                            @if (!empty($message['link']))<a href="{{ $message['link'] }}" @if ($isRepeat || $times > 0) tabindex="-1" @endif>{{ $message['text'] }}</a>@else{{ $message['text'] }}@endif
                        </li>
                    @endforeach
                @endfor
            </ul>
        @endforeach
    </div>
@endif
