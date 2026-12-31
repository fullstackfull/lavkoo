@extends('layouts.vendor.app')

@section('title', nameForItsReaders($page->title))

@section('content')
    <x-k.area name="shop-self" />
    <div class="content container-fluid">
        <x-k.page-header :title="nameForItsReaders($page->title)" :subtitle="$waits ? translate('the_words_you_sell_under_changed_read_them_and_agree_to_go_on') : translate('the_words_you_sell_under')" />

        <x-k.pane>
            <div class="k-agreement" tabindex="0" dir="{{ directionOfWords(words: strip_tags((string) $page->description)) }}">{!! $page->description !!}</div>
            @if ($waits)
                <form method="post" action="{{ route('vendor.agreement.agree') }}">
                    @csrf
                    <button class="k-btn k-btn--primary" name="version" value="{{ $version }}">{{ translate('i_read_them_and_i_agree') }}</button>
                </form>
            @endif
        </x-k.pane>
    </div>
@endsection
