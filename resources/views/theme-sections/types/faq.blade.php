{{-- Questions that open in place. `panel` has a lit stage beside them that says where else to ask, `two_column` is for a long list, `cards` for a few that matter. --}}
@php
    $faqStyle = $s['style'] ?? 'panel';
    $questions = collect($__section['blocks'] ?? [])->map(static fn (array $qa): array => $qa['settings'] ?? [])->filter(static fn (array $qa): bool => !empty($qa['question']));
    $subjectOf = static fn (array $qa): string => trim((string) ($qa['subject'] ?? ''));
    $subjects = $questions->map($subjectOf)->unique();
    $hasSubjects = $subjects->count() > 1;
    $isFound = $hasSubjects || !empty($s['with_search']);
@endphp
@if (count($blocks))
    <div class="ml-faq ml-faq--{{ $faqStyle }}">
        <aside class="ml-faq__intro ml-reveal" @if ($faqStyle === 'panel') data-lk-scheme="dark" @endif>
            @if ($faqStyle === 'panel')<x-lk.scene name="chat" height="150" />@endif
            <div>
                <span class="ml-eyebrow">{{ $s['eyebrow'] ?: translate('help_center') }}</span>
                <h2>{{ $s['title'] ?: translate('frequently_asked_questions') }}</h2>
                @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
            </div>
            @if (!empty($s['button_text']))
                <a href="{{ $s['link'] ?: route('contacts') }}" class="ml-btn">{{ $s['button_text'] }}<x-lk.icon name="arrow-end" directional /></a>
            @endif
        </aside>
        @if ($isFound)
            <div class="lk-asked ml-reveal" data-lk-asked data-none="{{ translate('no_question_was_found') }}">
                <div class="lk-asked__by" hidden>
                    @if (!empty($s['with_search']))
                        <label class="lk-asked__find"><x-lk.icon name="search" /><input type="search" placeholder="{{ translate('search_in_the_questions') }}" aria-label="{{ translate('search_in_the_questions') }}" autocomplete="off"></label>
                    @endif
                    @if ($hasSubjects)
                        <div class="lk-asked__subjects" role="group" aria-label="{{ translate('subjects_of_the_questions') }}">
                            @foreach ($subjects->filter()->prepend('') as $subject)<button type="button" data-subject="{{ $subject }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $subject === '' ? translate('all') : $subject }}</button>@endforeach
                        </div>
                    @endif
                </div>
        @endif
        <div class="{{ $isFound ? '' : 'ml-reveal ' }}ml-faq__list">
            @foreach ($questions as $qa)
                <details @if ($loop->first && $faqStyle === 'panel') open @endif @if ($hasSubjects) data-subject="{{ $subjectOf($qa) }}" @endif>
                    <summary><span>{{ $qa['question'] }}</span><x-lk.icon name="plus" /></summary>
                    <div>{{ $qa['answer'] ?? '' }}</div>
                </details>
            @endforeach
        </div>
        @if ($isFound)
                <p class="lk-asked__none" role="status"></p>
            </div>
        @endif
    </div>
@endif
