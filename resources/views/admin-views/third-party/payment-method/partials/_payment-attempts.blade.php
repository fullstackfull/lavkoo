{{-- Every payment that was begun with this provider, and what can be done with it. --}}
@php
    use App\Enums\MyFatoorah\AttemptStatus;
    use App\Services\MyFatoorah\SaidByMyFatoorah;

    $statusWord = static fn (string $status): string => match ($status) {
        AttemptStatus::Created->value => translate('begun_without_an_invoice'),
        AttemptStatus::Redirected->value => translate('the_customer_is_at_the_payment_page'),
        default => translate($status),
    };
    $statusMark = static fn (string $status): string => match ($status) {
        AttemptStatus::Paid->value => 'delivered',
        AttemptStatus::Failed->value, AttemptStatus::Cancelled->value, AttemptStatus::Expired->value, AttemptStatus::Mismatch->value => 'gone',
        AttemptStatus::Redirected->value => 'on-the-road',
        default => 'waiting',
    };
    // What went wrong is kept in the English of the log. The reasons this shop writes itself are told in the words of the reader.
    $whyItFailed = static fn (object $attempt): ?string => match ($attempt->last_error_code) {
        'never_created_confirmed' => translate('an_operator_found_no_invoice_at_the_provider'),
        'never_created' => translate('the_provider_has_no_invoice_for_it_and_nothing_was_charged'),
        'already_paid_elsewhere' => translate('this_order_was_already_paid_by_another_payment'),
        'amount_changed' => translate('the_total_of_the_order_changed_before_it_was_paid'),
        'bad_payment_url' => translate('the_provider_gave_no_page_to_pay_on'),
        'paid_after_abandonment' => translate('it_was_paid_after_we_had_given_it_up'),
        'request_amount_changed' => translate('the_order_costs_something_else_now'),
        'amount_unreadable' => translate('the_provider_did_not_say_how_much_was_paid'),
        'currency_mismatch' => translate('it_was_paid_in_another_currency_than_the_order'),
        'amount_mismatch' => translate('another_amount_was_paid_than_the_order_costs'),
        'reference_missing', 'reference_mismatch', 'invoice_mismatch' => translate('the_provider_answered_about_another_payment'),
        default => null,
    };
    $isStranded = static fn (object $attempt): bool => $attempt->status === 'paid' && $attempt->hook_completed_at === null;
    $isInDoubt = static fn (object $attempt): bool => $attempt->status === 'created' && $attempt->payment_url === null && $attempt->live_slot !== null;
    $mayBeAppliedAgain = static fn (object $attempt): bool => $isStranded($attempt) && $attempt->hook_started_at !== null;
    $isAsked = requestString('search') || requestString('status');
@endphp
<div id="payments" class="k-taken">
    <x-k.data-view :title="translate('payments')" :count="$attempts->total()" searchName="search" :searchPlaceholder="translate('reference_invoice_or_payment_id')">
        <x-slot:quick>
            <form method="GET" action="{{ route('admin.third-party.payment-method.myfatoorah.index') }}">
                <input type="hidden" name="search" value="{{ requestString('search') }}">
                <select name="status" class="form-select" aria-label="{{ translate('status') }}" onchange="this.form.submit()">
                    <option value="">{{ translate('all_statuses') }}</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ $statusWord($status) }}</option>
                    @endforeach
                </select>
                <noscript><button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('filter') }}</button></noscript>
            </form>
        </x-slot:quick>
        <x-slot:actions>
            <form action="{{ route('admin.third-party.payment-method.myfatoorah.reconcile') }}" method="POST">
                @csrf
                <button class="k-btn k-btn--secondary k-btn--sm" type="submit"><x-k.icon name="scale" :size="15" />{{ translate('reconcile_now') }}</button>
            </form>
        </x-slot:actions>

        @if ($attempts->isEmpty())
            <x-k.empty :scene="$isAsked ? 'search_none' : 'receipt'" :title="$isAsked ? translate('nothing_matches_these_words') : translate('no_payments_yet')">
                @if ($isAsked)
                    <x-slot:action><x-k.button :href="route('admin.third-party.payment-method.myfatoorah.index') . '#payments'">{{ translate('show_all_the_payments') }}</x-k.button></x-slot:action>
                @endif
            </x-k.empty>
        @else
            <table class="k-table k-table--folds k-own k-taken__table">
                <thead>
                    <tr>
                        <th class="k-table__num">{{ translate('amount') }}</th>
                        <th>{{ translate('status') }}</th>
                        <th>{{ translate('reference') }}</th>
                        <th>{{ translate('created') }}</th>
                        <th><span class="visually-hidden">{{ translate('actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($attempts as $attempt)
                        <tr>
                            <td class="k-table__num k-cell--sum">
                                <strong class="k-num">{{ amountWithCode(amount: $attempt->expected_amount, currencyCode: $attempt->expected_currency) }}</strong>
                                @if($attempt->captured_amount !== null && (float) $attempt->captured_amount !== (float) $attempt->expected_amount)
                                    <span class="k-table__under is-bad">{{ translate('captured') }}: <span class="k-num">{{ amountWithCode(amount: $attempt->captured_amount, currencyCode: $attempt->captured_currency) }}</span></span>
                                @endif
                            </td>
                            <td class="k-cell--stands">
                                <span class="k-state {{ $statusMark($attempt->status) === 'gone' ? 'is-gone' : '' }}"><i class="k-mark k-mark--{{ $statusMark($attempt->status) }}" aria-hidden="true"></i><span>{{ $statusWord($attempt->status) }}</span></span>
                                @if($isStranded($attempt))<span class="k-table__under is-bad">{{ translate('no_order_created') }}</span>@endif
                                <span class="k-table__under">{{ sideBySide([$attempt->mode === 'live' ? translate('live') : translate('test'), $attempt->platform]) }}</span>
                            </td>
                            <td class="k-cell--grows">
                                <code class="k-table__key" dir="ltr" title="{{ $attempt->external_identifier }}">{{ $attempt->external_identifier }}</code>
                                <span class="k-table__under">{{ translate('payment_request') }}: <code dir="ltr" title="{{ $attempt->payment_request_id }}">{{ Str::limit($attempt->payment_request_id, 10, '…') }}</code></span>
                                @if($attempt->invoice_id || $attempt->payment_id)
                                    <span class="k-table__under">{{ translate('invoice') }}: <code dir="ltr">{{ $attempt->invoice_id ?? '—' }}</code></span>
                                    <span class="k-table__under">{{ translate('payment_id') }}: <code dir="ltr">{{ $attempt->payment_id ?? '—' }}</code></span>
                                @endif
                            </td>
                            <td class="k-cell--when" data-k-name="{{ translate('created') }}">
                                <span><time datetime="{{ $attempt->created_at }}">{{ dateForItsReaders($attempt->created_at, 'j F, g:i A') }}</time>
                                <span class="k-table__under">{{ translate('last_checked') }}: {{ $attempt->last_verified_at ? dateForItsReaders($attempt->last_verified_at, 'j F, g:i A') : '—' }}</span></span>
                            </td>
                            <td class="k-cell--do">
                                <div class="k-taken__do">
                                    @if($isInDoubt($attempt))
                                        <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="modal" data-bs-target="#release-{{ $attempt->id }}">{{ translate('no_invoice_in_portal_release') }}</button>
                                    @endif
                                    @if($mayBeAppliedAgain($attempt))
                                        <button type="button" class="k-btn k-btn--danger k-btn--sm" data-bs-toggle="modal" data-bs-target="#apply-{{ $attempt->id }}">{{ translate('apply_payment_after_review') }}</button>
                                    @endif
                                    @if($attempt->status === 'paid')
                                        <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="modal" data-bs-target="#refund-{{ $attempt->id }}">
                                            <x-k.icon name="undo" :size="15" />{{ translate('refund') }}@if($attempt->refunds->isNotEmpty()) <b class="k-num">{{ $attempt->refunds->count() }}</b>@endif
                                        </button>
                                    @endif
                                    <form action="{{ route('admin.third-party.payment-method.myfatoorah.attempts.reverify', $attempt->id) }}" method="POST">
                                        @csrf
                                        <button class="k-btn k-btn--ghost k-btn--sm k-btn--icon" type="submit" title="{{ translate('re_check') }}" aria-label="{{ translate('re_check') }}"><x-k.icon name="refresh" :size="16" /></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @if($attempt->last_error_code || $attempt->hook_error)
                            <tr class="k-taken__fault">
                                <td colspan="5">
                                    <p title="{{ $attempt->last_error_message ?? $attempt->hook_error }}">
                                        <x-k.icon name="alert" :size="15" /><span class="visually-hidden">{{ translate('last_error') }}</span>
                                        @if($why = $whyItFailed($attempt))
                                            <span>{{ $why }}</span>
                                        @elseif($attempt->last_error_code)
                                            <code dir="ltr">{{ $attempt->last_error_code }}</code> <span dir="auto">{{ Str::limit(SaidByMyFatoorah::of($attempt->last_error_message), 90) }}</span>
                                        @else
                                            <span dir="auto">{{ Str::limit(SaidByMyFatoorah::of($attempt->hook_error), 90) }}</span>
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($attempts->hasPages())
            <x-slot:pager>{{ $attempts->fragment('payments')->links() }}</x-slot:pager>
        @endif
    </x-k.data-view>
</div>

@foreach($attempts as $attempt)
    {{-- An attempt whose create call never came back, which MyFatoorah will not settle the question of. It holds the order's one live slot, so the
         customer cannot pay again until a person has read the portal and said there is no invoice. --}}
    @if($isInDoubt($attempt))
        <x-k.dialog :id="'release-' . $attempt->id" :title="translate('no_invoice_in_portal_release')" :lead="translate('confirm_only_if_the_myfatoorah_portal_shows_no_invoice_for_this_reference')" scene="receipt" size="narrow">
            <form action="{{ route('admin.third-party.payment-method.myfatoorah.attempts.never-created', $attempt->id) }}" method="POST" class="k-taken__sure">
                @csrf
                <code dir="ltr">{{ $attempt->external_identifier }}</code>
                <div class="k-taken__answer">
                    <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('no_invoice_in_portal_release') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endif

    {{-- Its hook began and never finished. Re-running may repeat work that already happened, so the operator confirms the four side effects first. --}}
    @if($mayBeAppliedAgain($attempt))
        <x-k.dialog :id="'apply-' . $attempt->id" :title="translate('apply_payment_after_review')" :lead="translate('confirm_you_have_checked_the_order_the_stock_the_shipment_and_the_wallet')" scene="hourglass" size="narrow">
            <form action="{{ route('admin.third-party.payment-method.myfatoorah.attempts.rerun-hook', $attempt->id) }}" method="POST" class="k-taken__sure">
                @csrf
                <code dir="ltr">{{ $attempt->external_identifier }}</code>
                <div class="k-taken__answer">
                    <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--danger">{{ translate('apply_payment_after_review') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endif

    @includeWhen($attempt->status === 'paid', 'admin-views.third-party.payment-method.partials._refund-window')
@endforeach
