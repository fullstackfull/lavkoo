{{-- Where an account takes the payments of another company: the paper that says it may. --}}
@foreach ($papers as ['account' => $account, 'market' => $market, 'papers' => $written])
    @php($standing = collect($written)->first(static fn ($paper): bool => $paper->approved_at !== null))
    @php($formId = "paper-$account->id-$market->key")
    <section class="k-pane k-pay-pad k-pay-paper">
        <header>
            <x-k.flag :market="$market->key" :size="30" />
            <h2><bdi>{{ $account->label }}</bdi></h2>
            @if ($standing)<x-k.badge tone="success">{{ translate('may_collect') }}</x-k.badge>
            @elseif ($written !== [])<x-k.badge tone="warning">{{ translate(collect($written)->contains(static fn ($paper): bool => $mayApprove[$paper->id]) ? 'waits_for_approval' : 'waits_for_another_person') }}</x-k.badge>
            @else<x-k.badge tone="danger">{{ translate('no_paper_yet') }}</x-k.badge>@endif
        </header>
        <p>{{ translate('in_this_market_another_company_sells_so_a_paper_must_allow_this_account_to_collect_for_it') }}</p>
        <x-k.facts :items="[[translate('company_that_sells'), $market->companyName], [translate('company_of_the_account'), $account->companyName]]" />
        @foreach ($written as $paper)
            <div class="k-pay-paper__said">
                <p><b><bdi>{{ $paper->document_reference }}</bdi></b><small>{{ sideBySide([translate('from_day') . ' ' . dateForItsReaders($paper->starts_at, 'j M Y'), $paper->ends_at === null ? translate('without_an_end') : translate('until_day') . ' ' . dateForItsReaders($paper->ends_at, 'j M Y')]) }}</small><small>{{ translate('what_the_provider_said') }}: <bdi>{{ $paper->provider_confirmation }}</bdi></small></p>
                @if ($mayDecide[$account->id . $market->key])
                    @if ($paper->approved_at === null)
                        @if (!$mayApprove[$paper->id])<small>{{ translate('another_person_approves_what_you_wrote') }}</small>
                        @else
                            <form action="{{ route('admin.payments.gateways.papers.approve', ['paper' => $paper->id]) }}" method="post" autocomplete="off">@csrf<x-k.step-up id="approve-{{ $paper->id }}" class="k-pay-sure" /><x-k.button type="submit" size="sm" variant="primary">{{ translate('approve_this_paper') }}</x-k.button></form>
                        @endif
                    @endif
                    <form action="{{ route('admin.payments.gateways.papers.revoke', ['paper' => $paper->id]) }}" method="post">@csrf<x-k.button type="submit" size="sm" variant="ghost">{{ translate('take_this_paper_back') }}</x-k.button></form>
                @endif
            </div>
        @endforeach
        @if ($mayDecide[$account->id . $market->key])
            <details class="k-account__keys" @if ($written === []) open @endif>
                <summary>{{ translate('write_a_paper_down') }}</summary>
                <form action="{{ route('admin.payments.gateways.accounts.paper', ['account' => $account->id]) }}" method="post" autocomplete="off">
                    @csrf
                    <input type="hidden" name="market" value="{{ $market->key }}">
                    <div class="k-pay-fields">
                        <x-k.field :label="translate('number_or_name_of_the_document')" for="{{ $formId }}-document" required><input class="form-control" id="{{ $formId }}-document" name="document" maxlength="190" required></x-k.field>
                        <x-k.field :label="translate('what_the_provider_said')" for="{{ $formId }}-provider" :hint="translate('such_as_the_number_of_its_message_that_allows_it')" required><input class="form-control" id="{{ $formId }}-provider" name="provider_said" maxlength="190" required></x-k.field>
                        <x-k.field :label="translate('from_day')" for="{{ $formId }}-from" required><input class="form-control" type="date" id="{{ $formId }}-from" name="from" value="{{ now()->toDateString() }}" required></x-k.field>
                        <x-k.field :label="translate('until_day')" for="{{ $formId }}-until"><input class="form-control" type="date" id="{{ $formId }}-until" name="until"></x-k.field>
                    </div>
                    <x-k.button type="submit">{{ translate('write_it_down') }}</x-k.button>
                </form>
            </details>
        @endif
    </section>
@endforeach
