@php
    use App\Enums\GlobalConstant;
    use App\Utils\FileManagerLogic;
@endphp
{{-- A talk, the oldest word first: in a conversation with a shop or a courier and under a ticket.
     $letters: rows of ['key' => its number, 'isMine', 'face' => the picture of who wrote it, 'text', 'files' => attachments as the models give them, 'at' => when]. --}}
@php $dayBefore = null; @endphp
@php $faceBefore = null; @endphp
@foreach ($letters as $letter)
    @php
        $day = $letter['at']->isToday() ? translate('today') : ($letter['at']->isYesterday() ? translate('yesterday') : dateForItsReaders(date: $letter['at'], format: 'l d F Y'));
        $endingOf = static fn (array $file): string => strtolower((string) strrchr((string) $file['key'], '.'));
        [$papers, $pictures] = collect($letter['files'] ?? [])->partition(fn (array $file): bool => in_array($endingOf($file), GlobalConstant::DOCUMENT_EXTENSION, true));
        $pictures = $pictures->values();
    @endphp
    @if ($day !== $dayBefore)
        <li class="lk-talk__day"><span>{{ $day }}</span></li>
    @endif
    <li @class(['lk-letter', 'is-mine' => $letter['isMine'], 'is-next' => $day === $dayBefore && $faceBefore === ($letter['isMine'] ? 'mine' : $letter['face'])])>
        @if (!$letter['isMine'])<img class="lk-letter__face" src="{{ $letter['face'] }}" alt="" width="40" height="40" loading="lazy">@endif
        <div class="lk-letter__body">
            @foreach ($papers as $file)
                @php $size = empty($file['path']) ? 'Unknown Size' : FileManagerLogic::getFileSize($file['path']); @endphp
                <a class="lk-paper" href="{{ $file['path'] ?? '' }}" download target="_blank">
                    <x-lk.icon name="file" />
                    <span><bdi>{{ $file['key'] }}</bdi>@if ($size !== 'Unknown Size')<small><bdi>{{ $size }}</bdi></small>@endif</span>
                    <x-lk.icon name="download" />
                </a>
            @endforeach
            @if ($pictures->isNotEmpty())
                <div class="lk-letter__pictures zip-wrapper">
                    <div class="zip-images" data-of="{{ min(4, $pictures->count()) }}">
                        @foreach ($pictures as $place => $file)
                            <button type="button" data-lk-open="pictures-of-{{ $letter['key'] }}" data-lk-at="{{ $place }}" aria-label="{{ translate('look_at_it_large') }}" @if ($place > 3) hidden @endif>
                                @if (in_array($endingOf($file), GlobalConstant::VIDEO_EXTENSION, true))
                                    <video preload="metadata" muted playsinline><source src="{{ $file['path'] ?? '' }}"></video><x-lk.icon name="play" />
                                @else
                                    <img src="{{ getStorageImages(path: $file, type: 'backend-basic') }}" alt="" loading="lazy">
                                @endif
                                @if ($place === 3 && $pictures->count() > 4)<b dir="ltr">+{{ $pictures->count() - 4 }}</b>@endif
                            </button>
                        @endforeach
                    </div>
                    @if ($pictures->count() > 1)
                        <x-lk.button kind="text" small icon="download" class="zip-download" data-archive="{{ theme_asset(path: 'public/assets/front-end/js/js-zip/jszip.min.js') }}">{{ translate('download_all') }}</x-lk.button>
                    @endif
                </div>
                <x-lk.window id="pictures-of-{{ $letter['key'] }}" :title="translate('pictures_and_files')" wide="760">
                    <div class="lk-reel">
                        @foreach ($pictures as $file)
                            <figure>
                                @if (in_array($endingOf($file), GlobalConstant::VIDEO_EXTENSION, true))
                                    <video controls preload="none" playsinline><source src="{{ $file['path'] ?? '' }}"></video>
                                @else
                                    <img src="{{ getStorageImages(path: $file, type: 'backend-basic') }}" alt="" loading="lazy">
                                @endif
                                <figcaption><x-lk.button kind="quiet" small icon="download" :href="$file['path'] ?? ''" download>{{ translate('download') }}</x-lk.button></figcaption>
                            </figure>
                        @endforeach
                    </div>
                    @if ($pictures->count() > 1)
                        <div class="lk-reel__ways">
                            <x-lk.button kind="round" icon="chevron-start" :label="translate('previous')" data-lk-reel="-1" />
                            <x-lk.button kind="round" icon="chevron-end" :label="translate('next')" data-lk-reel="1" />
                        </div>
                    @endif
                </x-lk.window>
            @endif
            @if (filled($letter['text']))<p dir="auto">{{ $letter['text'] }}</p>@endif
            <time datetime="{{ $letter['at']->toIso8601String() }}">{{ dateForItsReaders(date: $letter['at'], format: 'h:i A') }}</time>
        </div>
    </li>
    @php $dayBefore = $day; @endphp
    @php $faceBefore = $letter['isMine'] ? 'mine' : $letter['face']; @endphp
@endforeach
