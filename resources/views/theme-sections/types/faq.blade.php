{{-- FAQ: a help panel beside native <details> accordions (works without JS). --}}

@php
    $faqStyle = $s['style'] ?? 'panel';
    $questions = collect($__section['blocks'] ?? [])->map(static fn (array $qa): array => $qa['settings'] ?? [])->filter(static fn (array $qa): bool => !empty($qa['question']));
    $subjectOf = static fn (array $qa): string => trim((string) ($qa['subject'] ?? ''));
    $subjects = $questions->map($subjectOf)->unique();
    $hasSubjects = $subjects->count() > 1;
    $isFound = $hasSubjects || !empty($s['with_search']);
@endphp
{{-- Panel puts the questions beside a help panel; two_column splits them
     into two readable columns for a long list; cards makes each question a
     tile, which suits a short set of high-intent questions (delivery,
     returns, prescriptions). --}}
@if (count($blocks))
    <div class="ml-faq ml-faq--{{ $faqStyle }}">
        <aside class="ml-faq__intro ml-reveal">
            <span class="ml-eyebrow">{{ $s['eyebrow'] ?: translate('help_center') }}</span>
            <h3>{{ $s['title'] ?: translate('frequently_asked_questions') }}</h3>
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
            @if (!empty($s['button_text']))
                <a href="{{ $s['link'] ?: route('contacts') }}" class="ml-btn ml-btn-light">{{ $s['button_text'] }}</a>
            @endif
        </aside>
        @if ($isFound)
            <div class="lk-asked ml-reveal" data-lk-asked data-none="{{ translate('no_question_was_found') }}">
                <div class="lk-asked__by" hidden>
                    @if (!empty($s['with_search']))
                        <input type="search" class="lk-find" placeholder="{{ translate('search_in_the_questions') }}" aria-label="{{ translate('search_in_the_questions') }}" autocomplete="off">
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
                    <summary><span>{{ $qa['question'] }}</span></summary>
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
