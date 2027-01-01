@php($people ??= collect())
<section class="k-pane k-match-proposal">
    <header><h2 class="k-title">{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'asked', code: $proposal->kind->value) }}</h2><x-k.badge :tone="['asked' => 'warning', 'done' => 'success', 'refused' => 'danger'][$proposal->state->value] ?? 'neutral'">{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'answer', code: $proposal->state->value) }}</x-k.badge></header>
    @if ($proposal->kind->value === 'tie')<p><bdi>{{ $proposal->asked['reference'] }}</bdi> → <bdi>{{ $proposal->asked['to'] }}</bdi>: @include('admin-views.odoo.matching._amount', ['amount' => $proposal->asked['amount'], 'currency' => $proposal->asked['currency']])</p>@endif
    @if ($proposal->kind->value === 'limit')<p>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $proposal->asked['kind']) }}: @include('admin-views.odoo.matching._amount', ['amount' => $proposal->asked['amount'], 'currency' => $proposal->asked['currency']])</p>@endif
    <blockquote dir="auto">{{ $proposal->why }}</blockquote>
    <small>{{ dateForItsReaders($proposal->created_at, 'j M Y, g:i A') }}</small>@if ($proposal->reference)<small><bdi>{{ $proposal->reference }}</bdi></small>@endif
    @if ($proposal->state->value === 'asked')
        @if ($proposal->proposed_by === (int) auth('admin')->id())
            <p class="k-note">{{ translate('odoo_matching_you_asked_so_another_person_answers') }}</p>
        @else
            <form method="post" action="{{ route('admin.accounting.odoo.matching.answer', $proposal->id) }}" class="k-match-ask">
                @csrf
                <x-k.field :label="translate('note')" :for="'answer-note-' . $proposal->id"><input class="form-control" id="answer-note-{{ $proposal->id }}" name="note" maxlength="500"></x-k.field>
                <div class="k-row"><button class="k-btn k-btn--primary" type="submit" name="agrees" value="1">{{ translate('odoo_matching_agree') }}</button><button class="k-btn k-btn--secondary" type="submit" name="agrees" value="0">{{ translate('odoo_matching_refuse') }}</button></div>
            </form>
        @endif
    @endif
</section>
