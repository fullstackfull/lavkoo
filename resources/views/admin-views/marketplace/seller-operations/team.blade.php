@extends('layouts.admin.app')

@section('title', translate('seller_staff'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_staff')" :subtitle="translate('who_can_act_as_a_shop_besides_its_owner')" />
        @include('admin-views.marketplace.seller-operations._nav')
        @include('admin-views.marketplace.seller-operations._seller-filter')

        @if ($staff === null)
            <x-k.empty scene="rings_link" :title="translate('not_installed')" />
        @elseif ($staff->isEmpty())
            <x-k.empty scene="door_open" :title="translate(requestString('seller_id') !== '' ? 'nobody_works_there_but_its_owner' : 'no_seller_has_added_staff_yet')" :text="translate('every_shop_is_run_by_its_owner_alone')" />
        @else
            <div class="k-crew">
                @foreach (collect($staff->items())->groupBy('seller_id') as $sellerId => $people)
                    <section>
                        @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$sellerId] ?? null, 'id' => $sellerId])
                        <ul>
                            @foreach ($people as $member)
                                <li @class(['is-out' => $member->status !== 'active'])>
                                    <span class="k-crew__face" aria-hidden="true">{{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}@if (! empty($member->auth_token))<i></i>@endif</span>
                                    <div>
                                        <h2><bdi>{{ $member->name }}</bdi></h2>
                                        {{-- An active account with no role can sign in and do nothing, which is worth seeing. --}}
                                        @if ($member->role)<p><bdi>{{ $member->role->name }}</bdi></p>@else<p class="is-soon">{{ translate('no_role_so_it_can_do_nothing') }}</p>@endif
                                        <p class="k-crew__mail"><bdi>{{ $member->email }}</bdi></p>
                                        <p class="k-crew__seen">
                                            @if ($member->status !== 'active')<b>{{ translate($member->status) }}</b>@endif
                                            {{-- Whether a token exists, never its value. --}}
                                            @if (! empty($member->auth_token)){{ translate('is_signed_in') }}@elseif ($member->last_login_at === null){{ translate('never_signed_in') }}@endif
                                            @if ($member->last_login_at)<span>{{ translate('last_login') }}: {{ dateForItsReaders($member->last_login_at, 'j M Y') }}</span>@endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            {{ $staff->links() }}
        @endif
    </div>
@endsection
