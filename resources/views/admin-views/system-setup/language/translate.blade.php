@php
    use App\Services\Localization\HowFarALanguageIs;

    $far = HowFarALanguageIs::of(code: $lang);
    $isEnglish = $lang === 'en';
    $itsName = languageNameForItsReaders(code: $lang, name: $languageName);
@endphp
@extends('layouts.admin.app')

@section('title', translate('the_texts_of') . ': ' . $itsName)

@push('css_or_js')
    <link href="{{dynamicAsset(path: 'public/assets/new/back-end/libs/datatables/datatables.min.css')}}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_texts_of') . ': ' . $itsName" :back="route('admin.system-setup.language.index')" :backLabel="translate('Back to Language Setup')">
            <x-slot:actions>
                @if(config('app.mode') != 'demo')
                    <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#warning-modal">
                        <x-k.icon name="sparkles" :size="16" /> {{ translate('translate_the_new_ones_automatically') }}
                    </button>
                @else
                    <button type="button" class="k-btn k-btn--secondary call-demo-alert">
                        <x-k.icon name="sparkles" :size="16" /> {{ translate('translate_the_new_ones_automatically') }}
                    </button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-lines__head">
            <div class="k-lines__letter" aria-hidden="true" style="--k-told: {{ $far['share'] }}">{{ HowFarALanguageIs::letterOf(code: $lang, name: $languageName) }}</div>
            <div class="k-lines__said">
                @if ($isEnglish)
                    <h2>{{ translate('this_is_the_wording_every_other_language_is_translated_from') }}</h2>
                @elseif ($far['english'] > 0)
                    <h2>{{ translate('texts_still_in_english') }}: <b class="k-num" data-k-lines-left>{{ number_format($far['english']) }}</b></h2>
                    <p>{{ translate('these_come_first_write_each_beside_its_english_text') }}</p>
                @else
                    <h2>{{ translate('everything_here_is_translated') }}</h2>
                @endif
                <p>{{ translate('a_line_that_was_changed_is_lit_until_it_is_saved') }}
                    @if ($far['unmet'] > 0){{ translate('more_texts_join_when_a_page_with_them_is_first_opened_in_this_language') }}: <span class="k-num">{{ number_format($far['unmet']) }}</span>.@endif</p>
            </div>
        </section>

        <div class="k-lines">
            <div class="k-lines__tools">
                <div class="k-search">
                    <x-k.icon name="search" :size="15" />
                    <input id="searchLanguage" type="search" class="k-input" placeholder="{{ translate('look_in_texts_and_their_names') }}" aria-label="{{ translate('look_in_texts_and_their_names') }}">
                </div>
                @unless ($isEnglish)
                    <div class="k-lines__which" role="group" aria-label="{{ translate('filter') }}">
                        <button type="button" class="k-quick" data-k-lines="" aria-current="true">{{ translate('all') }}</button>
                        <button type="button" class="k-quick" data-k-lines="1">{{ translate('still_in_english') }}</button>
                        <button type="button" class="k-quick" data-k-lines="0">{{ translate('already_translated') }}</button>
                    </div>
                @endunless
            </div>
            <table class="k-lines__table" id="dataTable" width="100%" cellspacing="0">
                <thead>
                <tr>
                    <th>{{ translate('SL') }}</th>
                    <th>{{ $isEnglish ? translate('the_original_text') : translate('english') }}</th>
                    <th>{{ $itsName }}</th>
                    <th><span class="visually-hidden">{{ translate('update') }}</span></th>
                </tr>
                </thead>
                <tbody>
                <tr><td colspan="4" class="k-lines__waits"><x-k.waiting /></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <x-k.dialog id="warning-modal" :title="translate('translate_the_new_ones_automatically')" :lead="translate('new_texts_are_sent_to_the_translation_service_and_what_it_answers_replaces_them') . ': ' . number_format($totalMessages)" scene="hourglass">
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
            @if(config('app.mode') != 'demo')
                <button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal" id="translating-modal-start">{{ translate('start_translating') }}</button>
            @else
                <button type="button" class="k-btn k-btn--primary call-demo-alert" data-bs-dismiss="modal">{{ translate('start_translating') }}</button>
            @endif
        </div>
    </x-k.dialog>

    <div class="modal fade language-complete-modal k-dialog k-dialog--narrow" id="translating-modal" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="translating-name" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content k-translating">
                <div class="progress-circle-container">
                    <svg class="progress-circle" viewBox="0 0 100 100" aria-hidden="true">
                        <circle class="bg" cx="50" cy="50" r="45" pathLength="100"></circle>
                        <circle class="progress translating-modal-success-bar" cx="50" cy="50" r="45" pathLength="100"></circle>
                    </svg>
                    <strong class="translating-modal-success-rate k-num">0%</strong>
                </div>
                <h2 id="translating-name">{{ translate('translating_now') }}</h2>
                <?php
                    $getDuration = isset($totalMessages) ? ((($totalMessages / 60) / 60) / 30) : 0;
                ?>
                @if($totalMessages <= 0)
                    <p>{{ translate('All_new_message_are_translated') }}</p>
                @else
                    <p>{{ translate('at_most_minutes') }}: <span class="k-num">{{ max(1, (int) ceil($getDuration * 60)) }}</span></p>
                @endif
                <p>{{ translate('please_do_not_close_the_browser_or_this_page') }}</p>
            </div>
        </div>
    </div>

    <x-k.dialog id="complete-modal" class="language-complete-modal" size="narrow" :title="translate('Your_file_has_been_successfully_translated')" scene="rings">
        <p class="translateCountSuccess modal-body"></p>
        <div class="modal-footer"><a class="k-btn k-btn--primary" href="{{ route('admin.system-setup.language.translate', ['lang' => $lang]) }}">{{ translate('done') }}</a></div>
    </x-k.dialog>

    <span id="total-messages-of-current-language"
          data-total="{{ $totalMessages }}"
          data-message-group="{{ $totalMessages > 0 ? $messageGroup : 1 }}"
          @if($totalMessages > 0)
            data-message="{{ strtr(translate(':words_were_translated'), [':words' => countOf(of: 'text', count: $totalMessages)]) }}"
          @else
              data-message="{{ translate('all_messages_are_in_translated') }}"
          @endif
    ></span>
    <span id="get-auto-translate-route-and-text" data-route="{{route('admin.system-setup.language.auto-translate', [$lang])}}"
          data-success-text="{{translate('key_translated_successfully')}}">
    </span>
    <span id="get-auto-translate-all-route-and-text" data-route="{{ route('admin.system-setup.language.auto-translate-all', [$lang]) }}"
          data-success-text="{{translate('all_translated_successfully')}}">
    </span>
    <span id="get-translate-route-and-text" data-route="{{route('admin.system-setup.language.translate-submit', [$lang])}}"
          data-success-text="{{translate('text_updated_successfully')}}">
    </span>
    <span id="get-data-table-route-and-text"
          data-save="{{ translate('save') }}"
          data-suggest="{{ translate('suggest') }}"
          data-english="{{ translate('still_in_english') }}"
          data-route="{{ route('admin.system-setup.language.translate.list', ['lang' => $lang]) }}"
          data-page-length="{{ \App\Enums\PagedList::sizeOrTheShopsDefault() }}"
          data-info="{{ translate('showing').' '.'_START_'.'–'.'_END_'.' '.translate('of').' '.'_TOTAL_' }}"
          data-info-empty=""
          data-info-filtered="{{ '' }}"
          data-empty-table="{{  translate('no_data_found') }}"
          data-zero-records="{{ translate('no_matching_data_found') }}"
          data-search="{{ translate('search').':' }}"
          data-length-menu="{{ '_MENU_' }}"
          data-paginate-first="{{translate('first')}}"
          data-paginate-last="{{translate('last')}}"
          data-paginate-next="{{translate('next')}}"
          data-paginate-previous="{{translate('previous')}}"
    ></span>
@endsection

@push('script')

    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/libs/datatables/datatables.min.js')}}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/translate.js')}}"></script>
@endpush
