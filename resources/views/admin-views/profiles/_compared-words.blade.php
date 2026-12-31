{{-- Words as they stand on the page beside the words that would stand there, one row for each field and language that is different. Pass $words. --}}
<div class="k-people__two">
    @foreach ($words as $word)
        <div>
            <h3>{{ $word['field'] }} <small>{{ languageNameForItsReaders(code: $word['language'], name: ucfirst(getLanguageName($word['language']))) }}</small></h3>
            <div><small>{{ translate('on_the_page_now') }}</small><p dir="auto">{{ $word['now'] ?? '–' }}</p></div>
            <div class="is-then"><small>{{ translate('after_your_yes') }}</small><p dir="auto">{{ $word['then'] ?? '–' }}</p></div>
        </div>
    @endforeach
</div>
