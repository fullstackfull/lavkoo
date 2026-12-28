@extends('layouts.admin.app')

@section('title', translate('FAQ'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('FAQ')" :subtitle="translate('customers_read_them_in_this_order_in_the_shop_and_in_the_app')">
            <x-slot:actions>
                <form action="{{ route('admin.helpTopic.list') }}" method="get" class="k-search" role="search">
                    <x-k.icon name="search" :size="16" />
                    <input type="search" name="searchValue" class="k-input" placeholder="{{ translate('Search_by_question_or_answer') }}" aria-label="{{ translate('Search_by_question_or_answer') }}" value="{{ requestString('searchValue') }}">
                    <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
                </form>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_Question') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.pages-and-media._pages-and-media-inline-menu')

        <div class="k-qas">
            <x-k.maker :open="$errors->any()">
                <form action="{{ route('admin.helpTopic.add-new') }}" method="post" id="addForm" class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                    @csrf
                    <x-k.part :title="translate('a_new_question')" :lead="translate('write_it_in_the_words_customers_use_and_answer_it_in_two_or_three_lines')">
                        @include('admin-views.pages-and-media.help-topics.partials._words', ['help' => null])
                        <x-k.line :label="translate('customers_see_it_at_once')" for="faq-status" kind="switch">
                            <label class="switcher" for="faq-status"><input type="checkbox" class="switcher_input" id="faq-status" name="status" value="1" checked><span class="switcher_control"></span></label>
                        </x-k.line>
                    </x-k.part>
                    <x-k.save making>
                        <button type="reset" class="btn btn-secondary">{{ translate('Reset') }}</button>
                        <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
                    </x-k.save>
                </form>
            </x-k.maker>

            @if(count($helps)==0)
                <section class="k-pane">
                    @if(requestString('searchValue') !== '')
                        <x-k.empty scene="search_none" :title="translate('no_question_or_answer_holds_these_words')">
                            <x-slot:action><x-k.button :href="route('admin.helpTopic.list')">{{ translate('show_all_questions') }}</x-k.button></x-slot:action>
                        </x-k.empty>
                    @else
                        <x-k.empty scene="chat" :title="translate('no_question_is_answered_yet')" :text="translate('begin_with_what_customers_ask_most_where_is_my_order_and_how_do_i_return_it')">
                            <x-slot:action><x-k.button variant="primary" data-k-make>{{ translate('Add_Question') }}</x-k.button></x-slot:action>
                        </x-k.empty>
                    @endif
                </section>
            @else
                <ol class="k-qas__list">
                    @foreach($helps as $key => $help)
                        @include("admin-views.pages-and-media.help-topics.partials._question", ['help' => $help, 'place' => $helps->firstItem() + $loop->index, 'open' => $loop->first])
                    @endforeach
                </ol>
                <div class="k-pager">{{ $helps->links() }}</div>
            @endif
        </div>
    </div>

    @foreach($helps as $key=> $help)
        @include("admin-views.pages-and-media.help-topics.partials._leaving", ['help' => $help])
    @endforeach

    @include("layouts.admin.partials.offcanvas._faq-setup")
@endsection
