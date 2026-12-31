@use('App\Models\ProductQuestion')
@use('App\Services\Catalogue\ProductQuestions')
{{-- What customers asked about the products, with the answer and the place to write it. Expects $questions, $counts, $status, $list (the address of the list), $answersTo (question → address), $approves (the shop, which also hides) and $viewOf (question → address of its product, or null). --}}
@php($names = [ProductQuestion::WAITING => translate('wait_for_an_answer'), ProductQuestion::ANSWERED => translate('answered_and_not_approved_yet'), ProductQuestion::SHOWN => translate('shown_in_the_shop'), ProductQuestion::HIDDEN => translate('hidden')])
<x-k.data-view class="k-visitors__leaf k-questions" :searchable="false">
    <x-slot:quick>
        <a class="k-quick" href="{{ $list }}" @if ($status === null) aria-current="true" @endif>{{ translate('all') }}</a>
        @foreach ($names as $key => $name)
            <a class="k-quick" href="{{ $list }}?status={{ $key }}" @if ($status === $key) aria-current="true" @endif>{{ $name }}@if ($counts[$key]) <span class="k-num">{{ number_format($counts[$key]) }}</span>@endif</a>
        @endforeach
    </x-slot:quick>

    @forelse ($questions as $question)
        @php($asker = $question->customer ? trim($question->customer->f_name . ' ' . $question->customer->l_name) : translate('customer_removed'))
        <article class="k-entry" id="question-{{ $question->id }}">
            <header>
                <x-k.badge>{{ $names[$question->status] ?? $question->status }}</x-k.badge>
                <time datetime="{{ $question->created_at }}">{{ dateForItsReaders(date: $question->created_at, format: 'j F Y') }}</time>
            </header>
            <blockquote dir="auto">{{ $question->question }}</blockquote>
            <footer>
                <span class="k-entry__who"><x-k.avatar :name="$asker" /><b dir="auto">{{ $asker }}</b></span>
                @if ($question->product)
                    <a class="k-entry__of" href="{{ $viewOf($question) }}"><img src="{{ getStorageImages(path: $question->product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="34" height="42" loading="lazy"><span dir="auto">{{ $question->product->nameForItsReader() }}</span></a>
                @else
                    <span class="k-entry__no">{{ translate('Product_has_been_deleted') }}</span>
                @endif
            </footer>
            @if ($question->answer)
                <div class="k-entry__answer"><b>{{ app(ProductQuestions::class)->nameOfTheAnswerer(question: $question) }}</b> <time datetime="{{ $question->answered_at }}">{{ dateForItsReaders(date: $question->answered_at, format: 'j F Y') }}</time><p dir="auto">{{ $question->answer }}</p></div>
            @endif
            <details class="k-entry__write" @if ($approves ? $question->status === ProductQuestion::ANSWERED : ($question->status === ProductQuestion::WAITING && $loop->first)) open @endif>
                <summary><x-k.icon :name="$question->answer ? 'edit' : 'message'" :size="16" /> {{ match (true) { !$question->answer => translate('answer_this_question'), $approves && $question->status !== ProductQuestion::SHOWN => translate('read_it_through_and_show_it'), default => translate('change_the_answer') } }}</summary>
                <form method="post" action="{{ $answersTo($question) }}">
                    @csrf
                    <textarea class="k-textarea" rows="3" name="answer" dir="auto" required maxlength="{{ ProductQuestions::LONGEST_ANSWER }}" aria-label="{{ translate('answer') }}" placeholder="{{ translate('write_the_answer') }}">{{ $question->answer }}</textarea>
                    <p>{{ $approves ? translate('everybody_who_opens_the_product_reads_it_and_the_asker_is_told') : translate('your_answer_is_shown_once_it_was_approved') }}</p>
                    <button type="submit" class="k-btn k-btn--primary">{{ $approves ? translate('approve_and_show') : translate('send') }}</button>
                </form>
            </details>
            @if ($approves && $question->status !== ProductQuestion::HIDDEN)
                <form method="post" action="{{ route('admin.reviews.questions.hide', ['question' => $question->id]) }}">
                    @csrf
                    <button type="submit" class="k-btn k-btn--ghost k-btn--sm"><x-k.icon name="eye-off" :size="15" /> {{ translate('hide_this_question') }}</button>
                </form>
            @endif
        </article>
    @empty
        <x-k.empty scene="chat" :title="translate('no_question_here')" :text="translate('customers_ask_on_the_page_of_a_product')" />
    @endforelse

    @if ($questions->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $questions->firstItem() }}–{{ $questions->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($questions->total()) }}</span></span>
            <div>{!! $questions->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
