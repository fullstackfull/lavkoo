@extends('layouts.front-end.app')

@section('title',translate('FAQ'))

@section('content')
    <x-lk.area name="pages" script />
    <x-lk.area name="asked" />
    <x-lk.stage first class="lk-asking" :title="translate('what_would_you_like_to_know')" :text="count($helps) > 0 ? translate('the_answers_to_what_we_are_asked_most') : null">
        @if (count($helps) > 0)
            <label class="lk-asking__search">
                <x-lk.icon name="search" /><span class="sr-only">{{ translate('search_in_the_questions') }}</span>
                <input type="search" placeholder="{{ translate('search_in_the_questions') }}" autocomplete="off" data-lk-find="#accordion">
            </label>
        @endif
        <x-slot:scene><x-lk.scene name="chat" :height="260" early /></x-slot:scene>
    </x-lk.stage>

    <div class="container lk-answers">
        @if (count($helps) > 0)
            <div class="lk-faq" id="accordion">
                @foreach($helps as $help)
                    <div class="lk-faq__one">
                        <h2><button class="lk-faq__ask collapsed" type="button" data-toggle="collapse"
                                id="faq-ask-{{ $help['id'] }}" data-target="#collapseTwo{{ $help['id'] }}"
                                aria-expanded="false" aria-controls="collapseTwo{{ $help['id'] }}">
                            <span><bdi dir="{{ directionOfWords(words: $help['question']) }}">{{ $help['question'] }}</bdi></span>
                            <i class="lk-faq__sign" aria-hidden="true"></i>
                        </button></h2>
                        <div id="collapseTwo{{ $help['id'] }}" class="collapse"
                             aria-labelledby="faq-ask-{{ $help['id'] }}" data-parent="#accordion">
                            <div class="lk-faq__answer"><bdi dir="{{ directionOfWords(words: $help['answer']) }}">{{ $help['answer'] }}</bdi></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="lk-answers__none" data-lk-none hidden><x-lk.empty scene="search_none" :title="translate('no_question_has_these_words')" :text="translate('try_one_word_of_it_or_ask_us')" /></div>
        @else
            <x-lk.empty scene="chat" :title="translate('there_is_no_FAQs')" :text="translate('ask_us_and_we_answer_you_ourselves')" />
        @endif

        <aside class="lk-answers__else">
            <h2>{{ translate('did_not_find_your_answer') }}</h2>
            <x-lk.button kind="main" :href="route('contacts')" icon="message">{{ translate('ask_us') }}</x-lk.button>
            <x-lk.button kind="line" :href="route('track-order.index')" icon="truck">{{ translate('where_is_my_order') }}</x-lk.button>
        </aside>
    </div>
@endsection
