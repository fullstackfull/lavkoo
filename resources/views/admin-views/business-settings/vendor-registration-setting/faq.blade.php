@extends('layouts.admin.app')

@section('title', translate('vendor_registration'))
@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid k-invite">
        @include('admin-views.business-settings.vendor-registration-setting.partial.inline-menu')

        <div class="k-invite__sheet">
            <header class="k-invite__head">
                <div>
                    <h2>{{ translate('FAQs_Section') }}</h2>
                    <p>{{ translate('what_sellers_ask_before_they_register_in_the_order_they_read_it') }}</p>
                </div>
                <form action="{{ route('admin.helpTopic.feature-status-update') }}" method="post"
                      id="vendor-registration-faq-status-form" class="no-reload-form reload-true">
                    @csrf
                    <label class="k-invite__shown" for="vendor-registration-faq-status">
                        <span>{{ translate('it_stands_on_the_page') }}</span>
                        <span class="switcher">
                            <input
                                class="switcher_input custom-modal-plugin"
                                type="checkbox" value="1" name="status"
                                id="vendor-registration-faq-status"
                                {{ getWebConfig('vendor_registration_faq_status') == 1 ? 'checked' : ''  }}
                                data-modal-type="input-change-form"
                                data-modal-form="#vendor-registration-faq-status-form"
                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/faq-on.png') }}"
                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/faq-off.png') }}"
                                data-on-title="{{ translate('show_this_part_on_the_page') }}"
                                data-off-title="{{ translate('take_this_part_off_the_page') }}"
                                data-on-message="<p>{{ translate('sellers_read_it_on_the_page_where_they_register') }}</p>"
                                data-off-message="<p>{{ translate('it_leaves_the_page_where_sellers_register_and_stays_here') }}</p>"
                                data-on-button-text="{{ translate('turn_on') }}"
                                data-off-button-text="{{ translate('turn_off') }}">
                            <span class="switcher_control"></span>
                        </span>
                    </label>
                </form>
            </header>
            <div class="k-invite__do">
                <form action="{{ route('admin.pages-and-media.vendor-registration-settings.faq') }}" method="get" class="k-search" role="search">
                    <x-k.icon name="search" :size="16" />
                    <input type="search" name="searchValue" class="k-input" placeholder="{{ translate('Search_by_question_or_answer') }}" aria-label="{{ translate('Search_by_question_or_answer') }}" value="{{ requestString('searchValue') }}">
                    <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
                </form>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_Question') }}</x-k.button>
            </div>

            <div class="k-qas">
                <x-k.maker :open="$errors->any()">
                    <form action="{{ route('admin.helpTopic.add-new') }}" method="post" enctype="multipart/form-data" class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                        @csrf
                        <input hidden name="type" value="vendor_registration">
                        <x-k.part :title="translate('a_new_question')" :lead="translate('answer_it_as_you_would_on_the_telephone_in_two_or_three_lines')">
                            @include('admin-views.pages-and-media.help-topics.partials._words', ['help' => null, 'ofSellers' => true])
                            <x-k.line :label="translate('sellers_see_it_at_once')" for="faq-status" kind="switch">
                                <label class="switcher" for="faq-status"><input type="checkbox" class="switcher_input" id="faq-status" name="status" value="1" checked><span class="switcher_control"></span></label>
                            </x-k.line>
                        </x-k.part>
                        <x-k.save making>
                            <button type="reset" class="btn btn-secondary">{{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
                        </x-k.save>
                    </form>
                </x-k.maker>

                @if(count($helps) == 0)
                    <section class="k-pane">
                        @if(requestString('searchValue') !== '')
                            <x-k.empty scene="search_none" :title="translate('no_question_or_answer_holds_these_words')">
                                <x-slot:action><x-k.button :href="route('admin.pages-and-media.vendor-registration-settings.faq')">{{ translate('show_all_questions') }}</x-k.button></x-slot:action>
                            </x-k.empty>
                        @else
                            <x-k.empty scene="chat" :title="translate('no_question_is_answered_yet')" :text="translate('begin_with_what_every_seller_asks_what_does_it_cost_and_when_do_i_get_my_money')">
                                <x-slot:action><x-k.button variant="primary" data-k-make>{{ translate('Add_Question') }}</x-k.button></x-slot:action>
                            </x-k.empty>
                        @endif
                    </section>
                @else
                    <ol class="k-qas__list">
                        @foreach($helps as $key => $help)
                            @include('admin-views.pages-and-media.help-topics.partials._question', ['help' => $help, 'ofSellers' => true, 'place' => $helps->firstItem() + $loop->index, 'open' => $loop->first])
                        @endforeach
                    </ol>
                    <div class="k-pager">{{ $helps->links() }}</div>
                @endif
            </div>
        </div>
    </div>
    @foreach($helps as $key=> $help)
        @include('admin-views.pages-and-media.help-topics.partials._leaving', ['help' => $help])
    @endforeach

    @include("layouts.admin.partials.offcanvas._vendor-reg-faq")
@endsection
