@php use App\Services\Storefront\StorefrontChoice; @endphp
@extends('layouts.admin.app')

@section('title', $group->name)

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="wholesale" script />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="$group->name" :subtitle="collect([$group->storefront_country ? StorefrontChoice::nameOf(country: $group->storefront_country) : null, $group->is_active ? translate('group_is_on') : translate('group_is_off')])->filter()->implode(' · ')"
                         :back="route('admin.wholesale.index')" :backLabel="translate('wholesale_groups')" />
        @include('admin-views.wholesale._head', ['at' => 'groups'])

        @include('partials.wholesale._prices', [
            'sellerId' => null,
            'to' => static fn (string $door, array $with = []): string => route('admin.wholesale.prices.' . $door, ['group' => $group->id] + $with),
            'findsAt' => route('admin.wholesale.prices.find'),
        ])

        <x-k.pane class="k-trade__people" :title="translate('members')" :note="number_format($members->total())">
            <form method="post" action="{{ route('admin.wholesale.members.store', $group->id) }}" class="k-trade__add">
                @csrf
                <div class="k-field"><label for="customer_id">{{ translate('customer') }}</label><x-k.pick :url="route('admin.wholesale.members.find')" :says="translate('write_a_name_a_phone_or_a_number')" only><input type="number" class="form-control" id="customer_id" name="customer_id" required></x-k.pick></div>
                <div class="k-field"><label for="business_name">{{ translate('name_of_the_business') }}</label><input class="form-control" id="business_name" name="business_name" maxlength="191"></div>
                <div class="k-field"><label for="business_number">{{ translate('register_or_tax_number') }}</label><input class="form-control" id="business_number" name="business_number" maxlength="64" dir="ltr"></div>
                <button class="k-btn k-btn--primary">{{ translate('put_into_the_group') }}</button>
            </form>
            @if ($members->isEmpty())
                <x-k.empty icon="user" :title="translate('nobody_buys_in_this_group_yet')" />
            @else
                <ul class="k-trade__members">
                    @foreach ($members as $member)
                        <li>
                            <x-k.avatar :name="$member->business_name ?: ($member->customer?->f_name ?? '')" />
                            <span><b dir="auto">{{ $member->business_name ?: trim($member->customer?->f_name . ' ' . $member->customer?->l_name) }}</b><small>@if ($member->business_number)<bdi>{{ $member->business_number }}</bdi>@endif @if ($member->customer)<a href="{{ route('admin.customer.view', $member->user_id) }}"><bdi>{{ trim($member->customer->f_name . ' ' . $member->customer->l_name) }}</bdi></a>@endif<span>{{ translate('since') }} {{ dateForItsReaders($member->created_at, 'j F Y') }}</span></small></span>
                            <form method="post" action="{{ route('admin.wholesale.members.delete', [$group->id, $member->id]) }}">@csrf @method('delete')<button class="k-btn k-btn--ghost k-btn--sm" data-k-sure="{{ translate('this_customer_will_pay_what_everybody_pays_question') }}">{{ translate('take_out') }}</button></form>
                        </li>
                    @endforeach
                </ul>
                {!! $members->links() !!}
            @endif
        </x-k.pane>

        <form method="post" action="{{ route('admin.wholesale.groups.update', $group->id) }}" class="k-pane k-sheet">
            @csrf
            @include('admin-views.wholesale._group-form')
            <x-k.save><button class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
        </form>

        <form method="post" action="{{ route('admin.wholesale.groups.delete', $group->id) }}" class="k-trade__end">
            @csrf @method('delete')
            <button class="k-btn k-btn--danger" data-k-sure="{{ translate('the_group_and_its_prices_go_and_orders_keep_theirs_question') }}">{{ translate('delete_the_group') }}</button>
        </form>
    </div>
@endsection
