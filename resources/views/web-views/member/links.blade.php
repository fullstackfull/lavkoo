@extends('layouts.member.app')

@section('title', translate('my_links_and_figures'))

@section('content')
    @include('admin-views.profiles._brought', ['address' => route('member.links')])

    <x-k.pane class="k-people__room" :title="translate('my_links')">
        @include('admin-views.profiles._links')
    </x-k.pane>
    @if ($choices)@include('admin-views.profiles._link-new', ['action' => route('member.links.make')])@endif

    @if ($coupons->isNotEmpty())
        <x-k.pane class="k-people__room" :title="translate('my_coupons')">
            <ul class="k-people__shared">
                @foreach ($coupons->whereNotNull('coupon') as $given)
                    @php $__used = $figures['coupons'][$given->coupon_id] ?? 'few'; @endphp
                    <li>
                        <div class="k-people__code">
                            <span><b><bdi dir="ltr">{{ $given->coupon->code }}</bdi></b><small>{{ translate('valid_until') }} <bdi>{{ dateForItsReaders($given->coupon->expire_date, 'j F Y') }}</bdi></small></span>
                            <dl><div><dt>{{ translate('orders') }}</dt><dd>{{ match (true) { $__used === 'kept' => translate('kept_back'), $__used === 'few' => translate('fewer_than') . ' ' . $figures['least'], default => number_format($__used) } }}</dd></div></dl>
                        </div>
                        <button type="button" class="k-btn k-btn--secondary" data-k-copy="{{ $given->coupon->code }}" data-k-copied="{{ translate('copied_successfully') }}" aria-label="{{ translate('copy') }}: {{ $given->coupon->code }}"><x-k.icon name="copy" :size="16" /> <span>{{ translate('copy') }}</span></button>
                    </li>
                @endforeach
            </ul>
        </x-k.pane>
    @endif

    <p class="k-people__how">{{ translate('who_the_customers_are_is_not_shown_and_a_small_figure_is_hidden_until_it_is_large_enough') }}</p>
@endsection
