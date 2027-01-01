@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\OperationalCosts\Support\Money')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', $expense->name() . ' ' . $expense->party_name)

@section('content')
    <x-k.area name="expenses" script />
    @php
        $money = static fn (mixed $amount): string => CostFormat::amount($amount, $expense->currency);
        $day = static fn (mixed $date): string => $date === null ? '' : dateForItsReaders($date, 'j M Y');
        $isApproved = $expense->state->value === 'approved';
        $isWaiting = $expense->state->value === 'submitted';
        $isOwed = $expense->isOwed();
        $mayStand = $expense->sending_state->mayStandInOdoo();
        $facts = [
            [translate('company'), StorefrontChoice::nameOf(country: $expense->country)],
            [translate('expense_category'), $expense->category->label()],
            [translate('what_it_is_to_the_books'), $expense->nature->label()],
            [translate('number_on_the_paper'), $expense->document_number],
            [translate('day_of_the_paper'), $day($expense->issued_on)],
            [translate('expense_field_served_on'), $day($expense->served_on)],
            [translate('due_on'), $day($expense->due_on)],
            [translate('the_period'), $expense->period_start ? $day($expense->period_start) . ' – ' . $day($expense->period_end) : null],
            [translate('who_paid'), $expense->isPaidByAnEmployee() ? $expense->employee?->name . ' (' . translate('to_be_repaid') . ')' : translate('the_company')],
            [translate('paid_from'), $expense->payment_source],
        ];
        foreach (['branch', 'department', 'channel', 'cost_centre', 'project', 'campaign', 'journal', 'account', 'order_id', 'shipment_reference', 'settlement_reference', 'cost_invoice_id'] as $name) {
            $facts[] = [translate('expense_field_' . $name), $expense->{$name}];
        }
        $facts[] = [translate('it_came_from'), $expense->source->label()];
        $marks = ['refused' => 'close', 'returned' => 'undo', 'approval_fell' => 'undo', 'approved' => 'check', 'paid' => 'cash', 'repaid' => 'cash', 'paid_in_odoo' => 'cash', 'paper_added' => 'file', 'sent' => 'send', 'held_back' => 'alert', 'cancelled' => 'close'];
        $undividedCost = $undivided->isPositive();
    @endphp
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="$expense->party_name" :subtitle="$expense->name()" :back="route('admin.odoo.expenses.index')" :back-label="translate('shop_expenses')">
            <x-slot:actions>
                @if ($mayChange)<a class="k-btn" href="{{ route('admin.odoo.expenses.edit', $expense->id) }}"><x-k.icon name="edit" :size="16" />{{ translate('edit') }}</a>@endif
                @if ($mayChange && !$isWaiting && !$isApproved)
                    <form method="POST" action="{{ route('admin.odoo.expenses.submit', $expense->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit"><x-k.icon name="send" :size="16" />{{ translate('hand_it_in') }}</button></form>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @if ($main)
            <x-k.word>{{ translate('kept_as_a_further_paper_of') }} <a href="{{ route('admin.odoo.expenses.show', $main->id) }}">{{ $main->name() }} <bdi>{{ $main->party_name }}</bdi></a>. {{ translate('it_counts_for_nothing_by_itself') }}</x-k.word>
        @endif
        @if ($expense->likeness->value === 'possible')
            <section class="k-exp-twin" role="alert" aria-label="{{ translate('may_be_a_second_one') }}">
                <div class="k-exp-twin__two" aria-hidden="true"><i></i><i></i></div>
                <div>
                    <h2>{{ translate('may_be_a_second_one') }}</h2>
                    <p>{{ translate('expense_like_' . $expense->likeness_reason) }} @if ($like)<a href="{{ route('admin.odoo.expenses.show', $like->id) }}">{{ $like->name() }} <bdi>{{ $like->party_name }}</bdi></a>: <span class="k-num">{{ CostFormat::amount($like->total, $like->currency) }}</span>@endif</p>
                    @if ($seesAll)
                        <div class="k-exp-ways">
                            @if ($like)<form method="POST" action="{{ route('admin.odoo.expenses.likeness', $expense->id) }}">@csrf<input type="hidden" name="answer" value="one"><input type="hidden" name="of" value="{{ $like->id }}"><button class="k-btn k-btn--primary" type="submit">{{ translate('the_same_expense_keep_the_paper_with_it') }}</button></form>@endif
                            <form method="POST" action="{{ route('admin.odoo.expenses.likeness', $expense->id) }}">@csrf<input type="hidden" name="answer" value="two"><button class="k-btn" type="submit">{{ translate('these_are_two_expenses') }}</button></form>
                        </div>
                    @endif
                </div>
            </section>
        @endif
        @if ($overBudget)
            <x-k.word tone="warning">{{ translate('this_takes_the_category_over_its_budget') }}: <span class="k-num">{{ CostFormat::amount($overBudget->amount, $overBudget->currency) }}</span></x-k.word>
        @endif

        <div class="k-exp-desk">
            <section class="k-exp-paper" aria-label="{{ translate('the_paper') }}">
                @forelse ($expense->papers as $paper)
                    @php $address = route('admin.odoo.expenses.papers.read', [$expense->id, $paper->id]); @endphp
                    <figure @class(['is-first' => $loop->first])>
                        <a href="{{ $address }}" target="_blank" rel="noopener">
                            @if (str_starts_with($paper->mime, 'image/'))<img src="{{ $address }}" alt="{{ $paper->name }}" loading="lazy">@else<span class="k-exp-paper__file"><x-k.icon name="file-text" :size="34" /><b>PDF</b></span>@endif
                        </a>
                        <figcaption>{{ translate('expense_paper_kind_' . $paper->kind) }} <bdi>{{ $paper->name }}</bdi></figcaption>
                    </figure>
                @empty
                    <div class="k-exp-paper__none"><x-k.icon name="file" :size="30" /><b>{{ translate('no_paper') }}</b><p>{{ translate('no_paper_help') }}</p></div>
                @endforelse
                <form method="POST" action="{{ route('admin.odoo.expenses.papers.add', $expense->id) }}" enctype="multipart/form-data" class="k-exp-add" data-k-exp-sends>
                    @csrf
                    <label class="k-btn" for="k-exp-further"><x-k.icon name="plus" :size="16" />{{ translate('add_a_paper') }}</label>
                    <input class="visually-hidden" type="file" id="k-exp-further" name="papers[]" data-picture="expense_paper" accept="image/jpeg,image/png,image/webp,application/pdf" multiple required>
                    <x-media-guide for="expense_paper" />
                    <noscript><button class="k-btn" type="submit">{{ translate('send') }}</button></noscript>
                </form>
                <p class="k-exp-stays"><x-k.icon name="lock" :size="15" />{{ translate('papers_stay_in_the_shop') }}</p>
            </section>

            <div class="k-exp-said">
                <section class="k-exp-slip" aria-label="{{ translate('the_amounts') }}">
                    <p class="k-exp-slip__sum"><b class="k-num">{{ $money($expense->total) }}</b><span>{{ $expense->document_type->label() }}</span></p>
                    <dl>
                        <div><dt>{{ translate('net_before_tax') }}</dt><dd class="k-num">{{ $money($expense->net) }}</dd></div>
                        @foreach (['discount' => 'discount', 'tax_recoverable' => 'expense_tax_recoverable', 'tax_not_recoverable' => 'expense_tax_not_recoverable'] as $column => $label)
                            @if (Money::of((string) $expense->{$column})->isPositive())<div><dt>{{ translate($label) }}</dt><dd class="k-num">{{ $column === 'discount' ? '−' : '' }}{{ $money($expense->{$column}) }}</dd></div>@endif
                        @endforeach
                        <div class="is-sum"><dt>{{ translate('of_it_a_cost') }}</dt><dd class="k-num">{{ $money($expense->cost()) }}</dd></div>
                        @if ($expense->currency !== $expense->company_currency)
                            <div><dt>{{ translate('in_the_companys_currency') }}</dt><dd class="k-num">{{ $expense->company_total === null ? translate('no_rate_yet') : CostFormat::amount($expense->company_total, $expense->company_currency) }}</dd></div>
                            @if ($expense->rate !== null)<div><dt>{{ translate('rate') }}</dt><dd><span class="k-num">{{ CostFormat::figure($expense->rate) }}</span> <small>{{ $expense->rate_source === 'shop' ? translate('rate_of_the_shop') : $expense->rate_source }}, {{ $day($expense->rate_on) }}</small></dd></div>@endif
                        @endif
                    </dl>
                    @if ($expense->lines->isNotEmpty())
                        <ol class="k-exp-slip__lines">@foreach ($expense->lines as $line)<li><span><bdi>{{ $line->description }}</bdi> <small class="k-num">{{ CostFormat::figure($line->quantity) }} × {{ $money($line->unit_price) }}</small></span><b class="k-num">{{ $money($line->net) }}</b></li>@endforeach</ol>
                    @endif
                </section>

                <section class="k-exp-share">
                    <h2>{{ translate('who_bears_it') }}</h2>
                    @if ($expense->shares->isEmpty())
                        <p class="k-note">{{ translate('nobody_was_given_to_bear_it') }}</p>
                    @else
                        <ol>
                            @foreach ($expense->shares as $share)
                                @php $isMine = in_array($share->country, $countries, true); $part = Money::of((string) $share->amount)->times(100)->dividedBy((string) $expense->total, 6)->toScale(1); @endphp
                                <li style="--k-share: {{ $part }}; --k-ink: var(--p-chart-{{ $loop->index % 6 + 1 }})">
                                    <i aria-hidden="true"></i>
                                    <span><b>@if (!$isMine){{ translate('another_company') }}@elseif ($share->target)<bdi>{{ $share->target }}</bdi>@else{{ StorefrontChoice::nameOf(country: $share->country) }}@endif</b> <small>{{ $share->kind->label() }}</small>
                                        @if ($isMine && $share->is_between_companies)
                                            @if ($share->paper_number)<small>{{ translate('paper_between_the_companies') }}: <bdi>{{ $share->paper_number }}</bdi></small>
                                            @else<small class="is-late">{{ translate('waits_for_a_paper_between_the_companies') }}</small>
                                                @if ($reckoned->has($share->id))<small>{{ translate('has_to_stand_on_the_paper') }}: <span class="k-num">{{ $money($reckoned[$share->id]->net) }}</span>, {{ translate('without_the_tax_the_accountants_add') }}</small>@endif
                                                @if ($isApproved && $reckonBy !== null && $reckoned->get($share->id)?->choice_id !== $reckonBy)<form method="POST" action="{{ route('admin.odoo.expenses.shares.reckon', [$expense->id, $share->id]) }}">@csrf<button type="submit" class="k-exp-mine">{{ translate('reckon_the_amount') }}</button></form>@endif
                                                @if ($isApproved && $mayHandOn)<button type="button" class="k-exp-mine" data-bs-toggle="modal" data-bs-target="#k-exp-between-{{ $share->id }}">{{ translate('write_the_paper_down') }}</button>@endif
                                            @endif
                                        @endif</span>
                                    @if ($isMine)<em class="k-num">{{ percentInFigures(figure: $part) }}</em><strong class="k-num">{{ $money($share->amount) }}</strong>@endif
                                </li>
                            @endforeach
                            @if ($undividedCost)<li class="is-nobodys"><i aria-hidden="true"></i><span>{{ translate('nobody_was_given_to_bear_it') }}</span><strong class="k-num">{{ $money($undivided) }}</strong></li>@endif
                        </ol>
                    @endif
                </section>

                @if ($orders !== null || $goodsParts->isNotEmpty())
                    <section class="k-exp-share">
                        <h2>{{ translate('what_the_goods_would_bear') }}</h2>
                        <p class="k-note">{{ translate('what_the_goods_would_bear_help') }}</p>
                        @if ($goodsParts->isNotEmpty())
                            <x-k.facts lines>
                                @foreach ($goodsParts as $part)<div><dt><bdi>{{ $productsOfTheParts[$part->product_id] ?? translate('product') . ' ' . $part->product_id }}</bdi> <small><bdi>{{ $orderOfTheParts }}</bdi>, {{ translate('quantity') }} <span class="k-num">{{ $part->quantity }}</span></small></dt><dd class="k-num">{{ CostFormat::amount($part->cost, $part->currency) }}</dd></div>@endforeach
                            </x-k.facts>
                            @if ($mayHandOn)<form method="POST" action="{{ route('admin.odoo.expenses.goods.take_back', $expense->id) }}">@csrf @method('DELETE')<button class="k-btn" type="submit">{{ translate('take_the_division_back') }}</button></form>@endif
                        @elseif ($orders->isNotEmpty())
                            <form method="POST" action="{{ route('admin.odoo.expenses.goods.divide', $expense->id) }}">@csrf
                                <x-k.field :label="translate('purchase_order_that_came')" for="k-goods-order" required><select class="k-select" id="k-goods-order" name="purchase_order" required>@foreach ($orders as $order)<option value="{{ $order->id }}">{{ $order->reference }}</option>@endforeach</select></x-k.field>
                                <button class="k-btn" type="submit">{{ translate('divide_it_over_the_goods') }}</button>
                            </form>
                        @else<p class="k-note">{{ translate('no_purchase_order_has_come') }}</p>@endif
                    </section>
                @endif

                @if ($expense->description || $expense->note)<p class="k-exp-text">{{ $expense->description }}@if ($expense->note)<small>{{ $expense->note }}</small>@endif</p>@endif
                <x-k.facts :items="$facts" class="k-exp-facts" />

                @if ($expense->evidence->isNotEmpty())
                    <p class="k-note">{{ translate('further_papers_of_the_same_expense') }}: @foreach ($expense->evidence as $further)<a href="{{ route('admin.odoo.expenses.show', $further->id) }}">{{ $further->name() }}</a> @endforeach</p>
                @endif
            </div>

            <aside class="k-exp-side">
                <section @class(['k-exp-verdict', 'k-pane' => $isWaiting, 'k-night k-stage' => $mayDecide]) aria-label="{{ translate('approval') }}">
                    <header><x-k.badge :tone="$expense->state->tone()">{{ $expense->state->label() }}</x-k.badge>
                        @if ($isWaiting)<p>{{ $mayDecide ? translate('waits_for_you') : translate('waits_for_another') }}</p>@endif</header>
                    @if ($isWaiting && $stillAsked->isNotEmpty())
                        <ul>@foreach ($stillAsked as $asked)<li>{{ $asked['role_id'] === null ? translate('anyone_who_may_approve') : ($roles[$asked['role_id']] ?? '') }}: <span class="k-num">{{ $asked['approvers'] }}</span></li>@endforeach</ul>
                    @endif
                    @if ($mayDecide)
                        <form method="POST" action="{{ route('admin.odoo.expenses.decide', $expense->id) }}">
                            @csrf
                            <input type="hidden" name="seal" value="{{ $seal }}">
                            <button class="k-btn k-btn--primary" type="submit" name="decision" value="approve"><x-k.icon name="check" :size="17" />{{ translate('approve') }} <span class="k-num">{{ $money($expense->total) }}</span></button>
                            <label for="k-exp-reason">{{ translate('or_say_what_is_wrong') }}</label>
                            <textarea class="k-input" id="k-exp-reason" name="reason" rows="2" maxlength="500"></textarea>
                            <p><button class="k-btn" type="submit" name="decision" value="send_back">{{ translate('send_back_to_be_corrected') }}</button><button class="k-btn k-btn--danger" type="submit" name="decision" value="refuse">{{ translate('refuse') }}</button></p>
                        </form>
                    @endif
                </section>

                <section class="k-exp-stands">
                    <h2>{{ translate('how_it_stands') }}</h2>
                    <dl>
                        <div><dt>{{ translate('payment') }}</dt><dd><x-k.badge :tone="$expense->payment_state->tone()">{{ $expense->payment_state->label() }}</x-k.badge></dd></div>
                        @if ($maySend || $expense->sending_state->value !== 'not_sent')
                            <div><dt>{{ translate('sent_to_odoo') }}</dt><dd><x-k.badge :tone="$expense->sending_state->tone()">{{ $expense->sending_state->label() }}</x-k.badge></dd></div>
                            <div><dt>{{ translate('entered_in_the_books') }}</dt><dd><x-k.badge :tone="$expense->posting_state->tone()">{{ $expense->posting_state->label() }}</x-k.badge></dd></div>
                            <div><dt>{{ translate('matched_with_odoo') }}</dt><dd><x-k.badge :tone="$expense->matching_state->tone()">{{ $expense->matching_state->label() }}</x-k.badge></dd></div>
                        @endif
                    </dl>
                    @if ($expense->sending_reason)<x-k.word tone="warning">{{ $heldBecause }}</x-k.word>@endif
                    @if ($expense->odoo_total !== null)
                        <p class="k-note">{{ translate('odoo_says') }}: <span class="k-num">{{ $money($expense->odoo_total) }}</span>{{ session('direction') === 'rtl' ? '،' : ',' }} {{ translate('open') }} <span class="k-num">{{ $money($expense->odoo_open_amount) }}</span></p>
                    @endif
                    @if ($isApproved && $expense->evidence_of_id === null)
                        <div class="k-exp-ways">
                            @if ($maySend && !$mayStand && $expense->sending_state->value !== 'waiting')
                                <form method="POST" action="{{ route('admin.odoo.expenses.send', $expense->id) }}">@csrf<button class="k-btn" type="submit"><x-k.icon name="send" :size="16" />{{ translate('send_to_odoo_as_a_draft') }}</button></form>
                                <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#k-exp-tie">{{ translate('it_stands_there_already') }}</button>
                            @endif
                            @if ($mayPost && $expense->sending_state->value === 'sent' && $expense->posting_state->value === 'not_posted')
                                <form method="POST" action="{{ route('admin.odoo.expenses.post', $expense->id) }}">@csrf<button class="k-btn" type="submit">{{ translate('enter_it_in_the_books') }}</button></form>
                            @endif
                        </div>
                    @endif
                </section>

                @if ($isOwed || $expense->payments->isNotEmpty())
                    <section class="k-exp-paid">
                        <h2>{{ $expense->isPaidByAnEmployee() ? translate('repayment') : translate('payment') }}</h2>
                        @if ($expense->payments->isNotEmpty())
                            <ol>@foreach ($expense->payments as $payment)<li><span><time datetime="{{ $payment->paid_on->toDateString() }}">{{ $day($payment->paid_on) }}</time> <bdi>{{ $payment->reference }}</bdi></span><b class="k-num">{{ $money($payment->amount) }}</b></li>@endforeach</ol>
                        @endif
                        <p class="k-exp-paid__open"><span>{{ translate('still_open') }}</span><b class="k-num">{{ $money($expense->open_amount) }}</b></p>
                        @if ($mayExport)<p class="k-exp-ways"><a class="k-btn" href="{{ route('admin.odoo.expenses.statement', $expense->id) }}"><x-k.icon name="download" :size="16" />{{ translate('statement_of_this_payee') }}</a></p>@endif
                        @if ($isOwed && $mayPay)
                            <details class="k-exp-more"><summary>{{ translate('write_a_payment_down') }}</summary>
                                <form method="POST" action="{{ route('admin.odoo.expenses.pay', $expense->id) }}">@csrf
                                    <x-k.field :label="translate('amount')" for="k-pay-amount" required><input class="k-input" id="k-pay-amount" name="amount" inputmode="decimal" dir="ltr" required></x-k.field>
                                    <x-k.field :label="translate('Date')" for="k-pay-day" required><input class="k-input" type="date" id="k-pay-day" name="paid_on" value="{{ today()->toDateString() }}" required></x-k.field>
                                    <x-k.field :label="translate('number_of_the_transfer')" for="k-pay-reference" required><input class="k-input" id="k-pay-reference" name="reference" maxlength="120" dir="ltr" required></x-k.field>
                                    <p class="k-note">{{ translate('no_money_moves_from_here') }}</p>
                                    <button class="k-btn k-btn--primary" type="submit">{{ translate('write_it_down') }}</button>
                                </form>
                            </details>
                        @endif
                    </section>
                @endif

                <section class="k-exp-past">
                    <h2>{{ translate('what_happened') }}</h2>
                    <x-k.story>
                        @foreach ($expense->moments->sortByDesc('id') as $moment)
                            <x-k.moment :name="translate('expense_moment_' . $moment->what)" :icon="$marks[$moment->what] ?? 'edit'" :state="$loop->first ? 'now' : (in_array($moment->what, ['refused', 'held_back'], true) ? 'bad' : null)"
                                        :when="mb_chr(0x2068) . ($names[$moment->admin_id] ?? ($moment->by_whom === 'odoo' ? 'Odoo' : translate('the_shop'))) . mb_chr(0x2069) . (session('direction') === 'rtl' ? '، ' : ', ') . dateForItsReaders($moment->created_at, 'j M Y, H:i')">
                                @if (filled($moment->said()))<bdi>{{ $moment->said() }}</bdi>@endif
                            </x-k.moment>
                        @endforeach
                    </x-k.story>
                </section>

                @if ($mayChange && $expense->state->value !== 'cancelled')
                    <details class="k-exp-more"><summary>{{ translate('cancel_this_expense') }}</summary>
                        <form method="POST" action="{{ route('admin.odoo.expenses.cancel', $expense->id) }}">@csrf
                            <x-k.field :label="translate('reason')" for="k-exp-why" required><input class="k-input" id="k-exp-why" name="reason" maxlength="500" required></x-k.field>
                            <button class="k-btn k-btn--danger" type="submit">{{ translate('cancel_this_expense') }}</button>
                        </form>
                    </details>
                @endif
            </aside>
        </div>

        @if ($maySend && $isApproved && !$mayStand)
            <x-k.dialog id="k-exp-tie" :title="translate('it_stands_there_already')" :lead="translate('it_stands_there_already_help')">
                <form method="POST" action="{{ route('admin.odoo.expenses.tie', $expense->id) }}">@csrf
                    <x-k.field :label="translate('id_of_the_bill_in_odoo')" for="k-exp-document" required><input class="k-input" type="number" min="1" id="k-exp-document" name="document" dir="ltr" required></x-k.field>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('tie_them') }}</button>
                </form>
            </x-k.dialog>
        @endif
        @foreach ($expense->shares->where('is_between_companies', true)->whereNull('paper_number')->whereIn('country', $countries) as $share)
            <x-k.dialog id="k-exp-between-{{ $share->id }}" :title="translate('paper_between_the_companies')" :of="StorefrontChoice::nameOf(country: $share->country)" :lead="translate('paper_between_the_companies_help')">
                <form method="POST" action="{{ route('admin.odoo.expenses.shares.paper', [$expense->id, $share->id]) }}">@csrf
                    <x-k.field :label="translate('number_on_the_paper')" for="k-between-number-{{ $share->id }}" required><input class="k-input" id="k-between-number-{{ $share->id }}" name="number" maxlength="120" dir="ltr" required></x-k.field>
                    <x-k.field :label="translate('day_of_the_paper')" for="k-between-day-{{ $share->id }}" required><input class="k-input" type="date" id="k-between-day-{{ $share->id }}" name="day" required></x-k.field>
                    <x-k.field :label="translate('amount')" for="k-between-amount-{{ $share->id }}" required><input class="k-input" id="k-between-amount-{{ $share->id }}" name="amount" inputmode="decimal" dir="ltr" required></x-k.field>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('write_it_down') }}</button>
                </form>
            </x-k.dialog>
        @endforeach
    </div>
@endsection
