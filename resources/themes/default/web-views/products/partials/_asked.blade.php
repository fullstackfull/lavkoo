{{-- What was asked about it and what the shop answered; a signed-in customer asks here. Expects $product, $asked. --}}
<x-lk.area name="facts" later />
<div class="lk-asked">
    @foreach ($asked as $question)
        <details class="lk-asked__one" @if ($loop->index < 3) open @endif>
            <summary><h3 dir="auto">{{ $question['question'] }}</h3></summary>
            <p dir="auto">{{ $question['answer'] }}</p>
            <small><b dir="auto">{{ $question['answered_by'] }}</b> <time datetime="{{ $question['answered_at'] }}">{{ dateForItsReaders(date: $question['answered_at'], format: 'd M Y') }}</time></small>
        </details>
    @endforeach
    @if ($asked === [])
        <x-lk.empty scene="chat" :level="3" :title="translate('nobody_asked_about_it_yet')" />
    @endif
    @if (auth('customer')->check())
        <form class="lk-asked__ask" action="{{ route('product-questions.ask', ['productId' => $product->id]) }}" method="post" data-lk-waits>
            @csrf
            <x-lk.field :label="translate('ask_about_this_product')" for="question-of-a-customer" needed>
                <textarea id="question-of-a-customer" name="question" rows="3" minlength="3" maxlength="{{ \App\Services\Catalogue\ProductQuestions::LONGEST_QUESTION }}" dir="auto" required>{{ old('question') }}</textarea>
            </x-lk.field>
            <x-lk.button kind="quiet" type="submit" icon="send" directional>{{ translate('ask') }}</x-lk.button>
        </form>
    @else
        <x-lk.button kind="line" :href="route('customer.auth.login')">{{ translate('sign_in_to_ask') }}</x-lk.button>
    @endif
    <p class="lk-asked__beware">{{ translate('the_answers_are_general_and_take_the_place_of_no_doctor_or_pharmacist') }}</p>
</div>
