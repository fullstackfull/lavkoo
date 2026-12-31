@extends('layouts.member.app')

@section('title', translate('products_i_recommend'))

@section('content')
    @foreach ($lists as $list)
        @include('admin-views.profiles._goods', ['action' => route('member.goods.save', $list->id), 'find' => route('member.goods.find'), 'remove' => route('member.goods.delete', $list->id)])
    @endforeach
    @unless ($isLocked)
        <details class="k-people__new" @if ($lists->isEmpty() || $begun->isNotEmpty()) open @endif>
            <summary><x-k.icon name="plus" :size="17" /> {{ translate('a_new_list_of_products') }}</summary>
            @include('admin-views.profiles._goods', ['list' => null, 'action' => route('member.goods.save'), 'find' => route('member.goods.find'), 'remove' => null])
        </details>
    @endunless
@endsection
