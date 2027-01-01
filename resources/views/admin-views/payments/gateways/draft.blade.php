@extends('layouts.admin.app')

@section('title', translate('what_will_change'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_will_change')" :subtitle="sideBySide([translate('begun_on_version') . ' ' . $draft->basedOn, translate('version_in_force') . ' ' . $draft->inForce->version])" />
        @include('admin-views.payments.gateways._head', ['current' => 'draft'])

        @foreach ($conflicts as $conflict)
            <p class="k-pay-note is-bad"><x-k.icon name="alert" :size="17" /><span>{{ $words->row(section: $conflict['section'], key: $conflict['key']) }}@if ($conflict['field']): {{ \App\Services\Payments\Panel\WordsOfPaying::field($conflict['field']) }}@endif. {{ translate('both_of_you_changed_this_and_theirs_stayed') }}</span></p>
        @endforeach

        @if (!$draft->isBegun)
            <x-k.empty scene="rings" :title="translate('there_is_no_draft')" :text="translate('what_you_change_waits_here_until_you_publish_it')"><x-slot:action><x-k.button :href="route('admin.payments.gateways.index')">{{ translate('payment_gateways') }}</x-k.button></x-slot:action></x-k.empty>
        @else
            @if ($draft->isOvertaken())
                <section class="k-pane k-overtaken">
                    <h2>{{ translate('somebody_else_published_since_you_began') }}</h2>
                    <p>{{ sideBySide([$draft->inForce->adminName, $draft->inForce->publishedAt === null ? null : dateForItsReaders($draft->inForce->publishedAt, 'j M, H:i'), $draft->inForce->words]) }}</p>
                    <p>{{ translate('bring_your_changes_over_and_look_at_them_again') }}</p>
                    <form action="{{ route('admin.payments.gateways.draft.bring-over') }}" method="post">@csrf<x-k.button type="submit" variant="primary">{{ translate('bring_my_changes_over') }}</x-k.button></form>
                </section>
            @endif

            <section class="k-pane k-pay-pad">@include('admin-views.payments.gateways._changes', ['changes' => $draft->changes])</section>

            @if ($refusals !== [])
                <section class="k-pane k-overtaken">
                    <h2>{{ translate('some_rows_cannot_be_put_in_force') }}</h2>
                    @foreach ($refusals as $refusal)<p>{{ $words->row(section: $refusal->section, key: $refusal->key) }}: {{ \App\Services\Payments\Panel\WordsOfPaying::named($refusal->words) }}</p>@endforeach
                </section>
            @endif

            @include('admin-views.payments.gateways._waits-to-be-moved')

            @unless ($draft->isOvertaken())
                <form action="{{ route('admin.payments.gateways.draft.publish') }}" method="post" class="k-pane k-publish">
                    @csrf
                    <input type="hidden" name="seen" value="{{ $draft->fingerprint() }}">
                    @include('admin-views.payments.gateways._no-way-left')
                    <x-k.field :label="translate('why_in_a_few_words')" for="publish-words"><input class="form-control" id="publish-words" name="words" maxlength="190"></x-k.field>
                    <x-k.step-up id="publish" action="integration_switch" class="k-pay-sure" />
                    <x-k.button type="submit" variant="primary">{{ translate('publish_these_changes') }}</x-k.button>
                </form>
            @endunless
            <form action="{{ route('admin.payments.gateways.draft.discard') }}" method="post" class="k-pay-foot">@csrf<p>{{ translate('what_is_in_force_stays_as_it_is') }}</p><x-k.button type="submit" variant="ghost" size="sm">{{ translate('throw_the_draft_away') }}</x-k.button></form>
        @endif
    </div>
@endsection
