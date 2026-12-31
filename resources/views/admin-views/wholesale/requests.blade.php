@php
    use App\Models\WholesaleRequest;
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Wholesale\WholesaleDoor;
    $__called = [WholesaleRequest::WAITING => translate('waits_for_an_answer'), WholesaleRequest::ACCEPTED => translate('let_in'), WholesaleRequest::REFUSED => translate('turned_down')];
@endphp
@extends('layouts.admin.app')

@section('title', translate('who_asks_to_come_in'))

@section('content')
    <x-k.area name="wholesale" />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="translate('who_asks_to_come_in')" :subtitle="translate('look_the_number_up_before_you_let_a_business_in')" />
        @include('admin-views.wholesale._head', ['at' => 'requests'])

        <nav class="k-view__quick" aria-label="{{ translate('Filter') }}">
            @foreach ($__called as $one => $name)<a class="k-quick" href="{{ route('admin.wholesale.requests.index', ['status' => $one]) }}" @if ($status === $one) aria-current="true" @endif>{{ $name }} <bdi>({{ $counts[$one] ?? 0 }})</bdi></a>@endforeach
        </nav>

        @if ($requests->isEmpty())
            <x-k.pane><x-k.empty icon="store" :title="translate('no_request_here')" :text="translate('customers_ask_from_their_account_and_you_can_put_anybody_into_a_group_yourself')" /></x-k.pane>
        @else
            <ul class="k-trade__asked">
                @foreach ($requests as $asked)
                    <li class="k-pane">
                        <header>
                            <h2 dir="auto">{{ $asked->business_name }}</h2>
                            <time datetime="{{ $asked->created_at?->toIso8601String() }}">{{ dateForItsReaders($asked->created_at, 'j F Y') }}</time>
                        </header>
                        <x-k.facts lines>
                            <div><dt>{{ translate('register_or_tax_number') }}</dt><dd><bdi class="k-num">{{ $asked->business_number }}</bdi></dd></div>
                            <div><dt>{{ translate('customer') }}</dt><dd>@if ($asked->customer)<a href="{{ route('admin.customer.view', $asked->user_id) }}"><bdi>{{ trim($asked->customer->f_name . ' ' . $asked->customer->l_name) }}</bdi></a>@else{{ translate('not_found') }}@endif</dd></div>
                            @if ($asked->storefront_country)<div><dt>{{ translate('country') }}</dt><dd>{{ StorefrontChoice::nameOf(country: $asked->storefront_country) }}</dd></div>@endif
                            @if ($asked->group)<div><dt>{{ translate('group') }}</dt><dd dir="auto">{{ $asked->group->name }}</dd></div>@endif
                            @if ($asked->note)<div><dt>{{ translate('what_they_wrote') }}</dt><dd dir="auto">{{ $asked->note }}</dd></div>@endif
                            @if ($asked->answer)<div><dt>{{ translate('your_answer') }}</dt><dd dir="auto">{{ $asked->answer }}</dd></div>@endif
                        </x-k.facts>
                        @if ($asked->status === WholesaleRequest::WAITING)
                            <form method="post" action="{{ route('admin.wholesale.requests.accept', $asked->id) }}">
                                @csrf
                                @if ($groups->isEmpty())
                                    <p class="k-note">{{ translate('make_a_group_first_then_let_them_in') }} <a href="{{ route('admin.wholesale.index') }}#new">{{ translate('a_new_group') }}</a></p>
                                @else
                                    <div class="k-field"><label for="group-{{ $asked->id }}">{{ translate('into_which_group') }}</label><select class="form-select" id="group-{{ $asked->id }}" name="group_id">@foreach ($groups as $group)<option value="{{ $group->id }}" @selected($group->storefront_country === $asked->storefront_country)>{{ $group->name }}@if ($group->storefront_country) · {{ StorefrontChoice::nameOf(country: $group->storefront_country) }}@endif</option>@endforeach</select></div>
                                @endif
                                <div class="k-field"><label for="answer-{{ $asked->id }}">{{ translate('a_word_to_the_customer') }}</label><input class="form-control" id="answer-{{ $asked->id }}" name="answer" maxlength="{{ WholesaleDoor::LONGEST_NOTE }}" placeholder="{{ translate('they_read_it_in_their_account') }}"></div>
                                <div class="k-trade__do">
                                    <button class="k-btn k-btn--ghost" formaction="{{ route('admin.wholesale.requests.refuse', $asked->id) }}" formnovalidate>{{ translate('turn_down') }}</button>
                                    @if ($groups->isNotEmpty())<button class="k-btn k-btn--primary">{{ translate('let_in_now') }}</button>@endif
                                </div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            {!! $requests->links() !!}
        @endif
    </div>
@endsection
