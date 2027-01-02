{{-- What is written and not in force: the difference, what a contract does not allow, and the button that publishes it. --}}
<section id="draft" class="k-plan-draft">
    @if ($draft->isOvertaken())
        <section class="k-pane k-overtaken">
            <h2>{{ translate('somebody_else_published_since_you_began') }}</h2>
            <p>{{ translate('bring_your_changes_over_and_look_at_them_again') }}</p>
            @if ($mayWrite)<form action="{{ route('admin.payments.plans.draft.bring-over') }}" method="post">@csrf<input type="hidden" name="market" value="{{ $market->key }}"><x-k.button type="submit" variant="primary">{{ translate('bring_my_changes_over') }}</x-k.button></form>@endif
        </section>
    @endif
    <section class="k-pane k-pay-pad">
        <h2 class="k-title">{{ translate('what_will_change') }}</h2>
        @include('admin-views.payments.plans._changes', ['changes' => $draft->changes])
    </section>
    @if ($refusals !== [])
        <section class="k-pane k-overtaken" role="alert">
            <h2>{{ translate('some_rows_cannot_be_put_in_force') }}</h2>
            @foreach ($refusals as $refusal)
                <p><b><bdi>{{ \App\Services\Payments\NameOfAGateway::shown(key: $refusal->gateway) }}</bdi></b> ({{ \App\Services\Payments\PayPlans\Desk\WordsOfThePlans::field($refusal->place) }}): {{ \App\Services\Payments\PayPlans\Desk\WordsOfThePlans::refused($refusal->words) }}</p>
            @endforeach
        </section>
    @endif
    @if ($mayWrite)
        @unless ($draft->isOvertaken() || $refusals !== [])
            <form action="{{ route('admin.payments.plans.draft.publish') }}" method="post" class="k-pane k-publish">
                @csrf
                <input type="hidden" name="market" value="{{ $market->key }}">
                <input type="hidden" name="seen" value="{{ $draft->fingerprint() }}">
                <x-k.field :label="translate('why_in_a_few_words')" for="publish-words"><input class="form-control" id="publish-words" name="words" maxlength="190"></x-k.field>
                <x-k.step-up id="publish" action="integration_switch" class="k-pay-sure" />
                <x-k.button type="submit" variant="primary">{{ translate('publish_these_changes') }}</x-k.button>
            </form>
        @endunless
        <form action="{{ route('admin.payments.plans.draft.discard') }}" method="post" class="k-pay-foot">@csrf<input type="hidden" name="market" value="{{ $market->key }}"><p>{{ translate('what_is_in_force_stays_as_it_is') }}</p><x-k.button type="submit" variant="ghost" size="sm">{{ translate('throw_the_draft_away') }}</x-k.button></form>
    @endif
</section>
