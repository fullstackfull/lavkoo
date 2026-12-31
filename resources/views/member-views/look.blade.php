@extends('layouts.member.app')

@section('title', translate('the_look'))

@section('content')
    <form method="post" action="{{ route('member.look.save') }}" class="k-pane k-sheet">
        @csrf
        <x-k.part :title="translate('the_look')" :lead="translate('leave_it_as_the_shop_has_it_or_choose_your_own')">
            @foreach ($keys as $key => $rule)
                @include('admin-views.profiles._setting', ['above' => $above($key), 'value' => old('settings', $values)[$key] ?? null, 'step' => 'profile'])
            @endforeach
        </x-k.part>
        <x-k.save><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
    </form>
@endsection
