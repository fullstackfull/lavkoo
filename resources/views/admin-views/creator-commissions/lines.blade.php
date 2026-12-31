@php use App\Models\Profile\ProfileCommissionLine; use App\Services\Profiles\Commission\CommissionWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('what_each_order_earned'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('what_each_order_earned')" :subtitle="translate('one_line_for_each_product_of_an_order_and_each_person')">
            <x-slot:actions><form method="post" action="{{ route('admin.creator-commissions.lines.export', request()->only(['state', 'person', 'trial'])) }}" class="m-0">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" /> {{ translate('these_lines_as_a_file') }}</button></form></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.creator-commissions._head', ['at' => 'lines'])
        @if ($isTrial)@include('admin-views.creator-commissions._trial')@endif

        <nav class="k-view__quick k-earned__ask" aria-label="{{ translate('Filter') }}">
            <a class="k-quick" href="{{ request()->fullUrlWithQuery(['state' => null, 'page' => null]) }}" @if ($state === null) aria-current="true" @endif>{{ translate('all') }} <bdi>({{ array_sum($counts) }})</bdi></a>
            @foreach (ProfileCommissionLine::STATES as $one)
                @if (isset($counts[$one]) || $state === $one)<a class="k-quick" href="{{ request()->fullUrlWithQuery(['state' => $one, 'page' => null]) }}" @if ($state === $one) aria-current="true" @endif>{{ CommissionWords::state($one) }} <bdi>({{ $counts[$one] ?? 0 }})</bdi></a>@endif
            @endforeach
            <form method="get"><input type="hidden" name="state" value="{{ $state }}"><label class="visually-hidden" for="person">{{ translate('person') }}</label><select class="form-select" id="person" name="person" data-k-goes><option value="">{{ translate('everybody') }}</option>@foreach ($people as $id => $name)<option value="{{ $id }}" @selected($person === $id)>{{ $name }}</option>@endforeach</select><noscript><button class="k-btn k-btn--secondary">{{ translate('show') }}</button></noscript></form>
        </nav>

        <x-k.pane class="k-people__room">
            @if ($lines->isEmpty())
                <x-k.empty icon="cart" :title="translate('no_line_here')" :text="translate('a_line_stands_here_when_an_order_comes_by_somebody_an_agreement_holds_for')" />
            @else
                @if ($mayApprove)<form method="post" action="{{ route('admin.creator-commissions.lines.approve') }}" id="approve-lines">@csrf</form>@endif
                <ul class="k-lines">
                    @foreach ($lines as $line)
                        <li @class(['is-lost' => $line->left() <= 0])>
                            @if ($mayApprove)<span class="k-lines__pick">@if ($line->status === ProfileCommissionLine::READY)<input class="form-check-input" type="checkbox" form="approve-lines" name="lines[]" value="{{ $line->id }}" aria-label="{{ translate('line_can_be_approved') }}: {{ $line->order_id }}" checked>@endif</span>@endif
                            <details>
                                <summary>
                                    <span class="k-lines__what"><b dir="auto">{{ $line->product?->nameForItsReader() ?? translate('a_product_that_is_gone') }}</b><small><bdi>{{ $people[$line->profile_id] ?? $line->profile_id }}</bdi> <span>{{ dateForItsReaders($line->judged_at, 'j F Y') }}</span></small></span>
                                    <span @class(['k-people__state', 'is-shown' => in_array($line->status, [ProfileCommissionLine::APPROVED, ProfileCommissionLine::ON_A_STATEMENT, ProfileCommissionLine::PAID], true)])>{{ CommissionWords::state($line->status) }}</span>
                                    <span class="k-num k-lines__left">{{ amountWithCode(amount: $line->left(), currencyCode: $line->currency) }}</span>
                                </summary>
                                <div class="k-lines__open">
                                    <x-k.facts>
                                        <div><dt>{{ translate('order') }}</dt><dd><a href="{{ route('admin.orders.details', $line->order_id) }}"><bdi>{{ $line->order_id }}</bdi></a></dd></div>
                                        <div><dt>{{ translate('taken_of') }}</dt><dd class="k-num">{{ amountWithCode(amount: $line->base_amount, currencyCode: $line->currency) }}</dd></div>
                                        <div><dt>{{ translate('earned') }}</dt><dd class="k-num">{{ amountWithCode(amount: $line->amount, currencyCode: $line->currency) }}</dd></div>
                                        @if ($line->amount_reversed > 0)<div><dt>{{ translate('taken_back') }}</dt><dd class="k-num">{{ amountWithCode(amount: $line->amount_reversed, currencyCode: $line->currency) }}</dd></div>@endif
                                        @if ($line->share_percent < 100)<div><dt>{{ translate('their_share_of_the_order') }}</dt><dd class="k-num">{{ percentInFigures(figure: $line->share_percent) }}</dd></div>@endif
                                        @if ($line->available_at)<div><dt>{{ translate('can_be_approved_from') }}</dt><dd>{{ dateForItsReaders($line->available_at, 'j F Y') }}</dd></div>@endif
                                        @if ($__why = CommissionWords::why($line))<div><dt>{{ translate('why') }}</dt><dd>{{ $__why }}</dd></div>@endif
                                    </x-k.facts>
                                    <ol class="k-lines__story">@foreach ($line->movements as $movement)<li><span>{{ CommissionWords::movement($movement->kind) }}@if ($movement->reason) <bdi>{{ $movement->reason }}</bdi>@endif</span><small>{{ dateForItsReaders($movement->created_at, 'j F Y g:i A') }}</small>@if ($movement->amount_change != 0)<b class="k-num">{{ amountWithCode(amount: $movement->amount_change, currencyCode: $line->currency) }}</b>@endif</li>@endforeach</ol>
                                    @if (in_array($line->status, ProfileCommissionLine::EXPECTED, true))
                                        <form method="post" action="{{ route('admin.creator-commissions.lines.one', $line->id) }}" class="k-lines__do">
                                            @csrf
                                            @if ($line->held_for === ProfileCommissionLine::BY_HAND)<button class="k-btn k-btn--secondary" name="do" value="let_go" formnovalidate>{{ translate('let_it_go') }}</button>
                                            @else<input class="form-control" name="reason" maxlength="300" required placeholder="{{ translate('why') }}" aria-label="{{ translate('why') }}">@if ($line->status !== ProfileCommissionLine::HELD)<button class="k-btn k-btn--secondary" name="do" value="hold">{{ translate('hold_it') }}</button>@endif<button class="k-btn k-btn--ghost" name="do" value="refuse">{{ translate('refuse_it') }}</button>@endif
                                        </form>
                                    @endif
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ul>
                @if ($mayApprove && $lines->contains('status', ProfileCommissionLine::READY))
                    <div class="k-people__do"><button class="k-btn k-btn--primary" form="approve-lines" data-k-sure="{{ translate('the_shop_owes_what_you_approve_question') }}"><x-k.icon name="check" :size="16" /> {{ translate('approve_the_chosen_lines') }}</button></div>
                @endif
                {!! $lines->links() !!}
            @endif
        </x-k.pane>
    </div>
@endsection
