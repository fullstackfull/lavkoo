{{-- What a page borrows from others (the list with a search, the picture that fills the screen, the calendar, the field of a telephone number) speaks English until it is lent these words. --}}
<script src="{{ dynamicAsset(path: 'public/assets/backend/words-of-borrowed-parts.js') }}"
        data-nothing="{{ translate('No_such_data_found!') }}" data-choose="{{ translate('choose') }}" data-loading="{{ translate('Loading') }}" data-search="{{ translate('search') }}"
        data-remove="{{ translate('remove') }}" data-clear="{{ translate('clear_all') }}"
        data-photo="{{ strtr(translate(':some_of_:all'), [':some' => '%1', ':all' => '%2']) }}" data-previous="{{ translate('previous_photo') }}" data-next="{{ translate('next_photo') }}"
        data-apply="{{ translate('apply') }}" data-cancel="{{ translate('cancel') }}" data-empty="{{ translate('clear') }}" data-chosen="{{ translate('custom_range') }}"
        data-today="{{ translate('today') }}" data-yesterday="{{ translate('yesterday') }}" data-week="{{ translate('last_7_days') }}" data-days="{{ translate('last_30_days') }}"
        data-month="{{ translate('this_month') }}" data-before="{{ translate('last_month') }}"
        data-countries="{{ translate('countries') }}" data-country="{{ translate('country_code') }}"></script>
