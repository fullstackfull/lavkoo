@component('admin-views.kohl.partials._specimen', ['name' => 'field', 'says' => translate('one_question_its_help_and_what_is_wrong_with_the_answer'), 'use' => '&lt;x-k.field :label="…" for="price" :error="$errors->first(\'price\')">&lt;input id="price" class="k-input">&lt;/x-k.field>', 'wide' => true])
    <div class="k-fields">
        <x-k.field :label="translate('product_name')" for="k-demo-name" name="k-demo-name" :required="true" :hint="translate('shown_to_customers_on_the_storefront')"><input id="k-demo-name" class="k-input" type="text" value="{{ translate('night_serum') }}"></x-k.field>
        <x-k.field :label="translate('price')" for="k-demo-price" name="k-demo-price" :error="translate('enter_a_price_greater_than_zero')"><span class="k-unit"><input id="k-demo-price" class="k-input" type="text" inputmode="decimal" value="0"><span class="k-unit__of">SAR</span></span></x-k.field>
        <x-k.field :label="translate('category')" for="k-demo-cat"><select id="k-demo-cat" class="k-select"><option>{{ translate('skincare') }}</option><option>{{ translate('fragrance') }}</option></select></x-k.field>
        <x-k.field :label="translate('description')" for="k-demo-desc"><textarea id="k-demo-desc" class="k-textarea" rows="3">{{ translate('a_short_description') }}</textarea></x-k.field>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'part, line', 'says' => translate('a_chapter_of_settings_one_setting_on_one_line'), 'use' => '&lt;x-k.part :title="…">&lt;x-k.line :label="…" for="…" kind="switch">…&lt;/x-k.line>&lt;/x-k.part>'])
    <x-k.part :title="translate('delivery')" :lead="translate('how_a_parcel_reaches_the_customer')" scene="van" :level="4">
        <x-k.line :label="translate('free_delivery')" for="k-demo-free" kind="switch"><input id="k-demo-free" type="checkbox" class="k-switch" checked></x-k.line>
        <x-k.line :label="translate('from_an_amount_of')" for="k-demo-from" kind="middle"><span class="k-unit"><input id="k-demo-from" class="k-input" type="text" inputmode="decimal" value="200"><span class="k-unit__of">SAR</span></span></x-k.line>
    </x-k.part>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'choose, choice', 'says' => translate('few_answers_seen_instead_of_unfolded'), 'use' => '&lt;x-k.choose for="selectId">&lt;x-k.choice value="gift" scene="gift">…&lt;/x-k.choice>&lt;/x-k.choose>'])
    <select id="k-demo-kind" class="k-select" aria-label="{{ translate('kind') }}"><option value="ticket" selected>{{ translate('coupon') }}</option><option value="gift">{{ translate('gift') }}</option><option value="star">{{ translate('points') }}</option></select>
    <x-k.choose for="k-demo-kind" :label="translate('kind')">
        <x-k.choice value="ticket" scene="ticket">{{ translate('coupon') }}</x-k.choice>
        <x-k.choice value="gift" scene="gift">{{ translate('gift') }}</x-k.choice>
        <x-k.choice value="star" scene="star">{{ translate('points') }}</x-k.choice>
    </x-k.choose>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'drop', 'says' => translate('the_place_a_picture_is_laid_down_in'), 'use' => '&lt;x-k.drop shape="2/1" :src="…">&lt;input type="file" class="upload-file__input single_file_input" name="…">&lt;/x-k.drop>', 'on' => 'k-specimen__stage--drops'])
    <div>
        <x-k.drop><input type="file" data-picture="product" class="upload-file__input single_file_input" accept="image/*" aria-label="1"></x-k.drop>
        <x-media-guide for="product" />
    </div>
    <div>
        <x-k.drop shape="2/1" :src="dynamicAsset(path: 'public/assets/lavkoo/scenes/shelf.webp')" :can-be-removed="true"><input type="file" data-picture="notification" class="upload-file__input single_file_input" accept="image/*" aria-label="2"></x-k.drop>
        <x-media-guide for="notification" />
    </div>
    <div>
        <x-k.drop round><input type="file" data-picture="person" class="upload-file__input single_file_input" accept="image/*" aria-label="3"></x-k.drop>
        <x-media-guide for="person" />
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'languages, save', 'says' => translate('a_text_in_every_language_and_the_bar_that_names_what_was_changed'), 'use' => '&lt;x-k.languages>…&lt;/x-k.languages> … &lt;x-k.save>&lt;x-k.button variant="primary" type="submit">…&lt;/x-k.button>&lt;/x-k.save>'])
    <form data-k-of-no-address id="k-demo-form">
        <x-k.languages>
            @foreach (['ar' => 'العربية', 'en' => 'English', 'es' => 'Español'] as $code => $language)
                <button type="button" @class(['nav-link', 'active' => $code === 'ar']) data-bs-toggle="tab" data-bs-target="#k-demo-{{ $code }}">{{ $language }}</button>
            @endforeach
        </x-k.languages>
        <div class="tab-content">
            <div class="tab-pane active" id="k-demo-ar"><x-k.field :label="translate('product_name')" for="k-demo-ar-name"><input id="k-demo-ar-name" name="k-demo-ar-name" class="k-input" type="text" dir="rtl" value="سيروم الليل"></x-k.field></div>
            <div class="tab-pane" id="k-demo-en"><x-k.field :label="translate('product_name')" for="k-demo-en-name"><input id="k-demo-en-name" name="k-demo-en-name" class="k-input" type="text" dir="ltr" value="Night serum"></x-k.field></div>
            <div class="tab-pane" id="k-demo-es"><x-k.field :label="translate('product_name')" for="k-demo-es-name"><input id="k-demo-es-name" name="k-demo-es-name" class="k-input" type="text" dir="ltr"></x-k.field></div>
        </div>
        <x-k.save><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></x-k.save>
    </form>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'bench, look, room', 'says' => translate('the_thing_beside_its_form_follows_every_key'), 'use' => '&lt;x-k.bench>…&lt;x-slot:side>&lt;x-k.look>&lt;b data-k-mirror="name">&lt;/b>&lt;/x-k.look>&lt;/x-slot:side>&lt;/x-k.bench>', 'wide' => true, 'on' => 'k-specimen__stage--bare'])
    <form data-k-of-no-address>
        <x-k.bench>
            <x-k.part :title="translate('coupon')" :level="4">
                <x-k.line :label="translate('title')" for="k-demo-title" class="form-group"><x-slot:ask><x-k.room most="40" /></x-slot:ask><input id="k-demo-title" name="k-demo-title" class="k-input form-control" type="text" data-maxlength="40" maxlength="40" value="{{ translate('night_serum') }}"></x-k.line>
                <x-k.line :label="translate('from_an_amount_of')" for="k-demo-least" kind="middle"><span class="k-unit"><input id="k-demo-least" name="k-demo-least" class="k-input" type="text" inputmode="decimal" value="200"><span class="k-unit__of">SAR</span></span></x-k.line>
            </x-k.part>
            <x-slot:side>
                <x-k.look>
                    <x-k.ticket code="LAVKOO15">
                        <x-slot:head><strong class="k-ticket__off">15%</strong><span class="k-ticket__name" dir="auto" data-k-mirror="k-demo-title">{{ translate('night_serum') }}</span><span class="k-ticket__for">SAR <span data-k-mirror="k-demo-least">200</span></span></x-slot:head>
                    </x-k.ticket>
                </x-k.look>
            </x-slot:side>
        </x-k.bench>
    </form>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'counted', 'says' => translate('the_word_beside_a_number_follows_the_number'), 'use' => '&lt;span class="k-unit">&lt;input name="days">&lt;x-k.counted class="k-unit__of" of="day" field="days" :count="$days" />&lt;/span>'])
    <form class="k-specimen__row" onsubmit="return false">
        <label class="k-unit"><input class="k-input" name="k-demo-days" type="number" min="1" max="365" value="14" aria-label="{{ translate('days') }}"><x-k.counted class="k-unit__of" of="day" field="k-demo-days" :count="14" /></label>
    </form>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'day', 'says' => translate('a_day_is_written_in_the_language_of_the_reader'), 'use' => '&lt;label class="k-day">&lt;span>…&lt;/span>&lt;b class="k-day__said">&lt;/b>&lt;x-k.icon name="calendar" />&lt;input type="date">&lt;/label>'])
    <div class="k-specimen__row">
        <label class="k-day"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" value="2026-12-01" aria-label="{{ translate('Start_Date') }}"></label>
        <label class="k-day"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" aria-label="{{ translate('End_Date') }}"></label>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'contents', 'says' => translate('the_chapters_of_a_long_form_each_bead_fills_with_what_is_written'), 'use' => '&lt;x-k.contents of="formId" />', 'wide' => true])
    <x-k.contents of="k-demo-chapters" />
    <div id="k-demo-chapters" class="k-stack">
        <x-k.part :title="translate('product_name')"><x-k.field :label="translate('product_name')" for="k-demo-chapter-name"><input id="k-demo-chapter-name" class="k-input" type="text" value="{{ translate('night_serum') }}"></x-k.field></x-k.part>
        <x-k.part :title="translate('price')"><x-k.field :label="translate('price')" for="k-demo-chapter-price"><input id="k-demo-chapter-price" class="k-input" type="text" inputmode="decimal" value="120"></x-k.field></x-k.part>
        <x-k.part :title="translate('internal_note')"><x-k.field :label="translate('internal_note')" for="k-demo-chapter-note"><textarea id="k-demo-chapter-note" class="k-textarea" rows="2"></textarea></x-k.field></x-k.part>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'turn', 'says' => translate('a_switch_shows_what_it_will_do_before_it_is_answered'), 'use' => '&lt;input class="custom-modal-plugin" type="checkbox" data-modal-type="input-change-form" data-on-title="…" data-off-title="…" data-on-message="…">'])
    <div class="k-specimen__row">
        <x-k.turn id="k-demo-turn-on" />
        <x-k.turn id="k-demo-turn-off" data-k-turn="off" />
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'maker', 'says' => translate('what_makes_a_new_one_unfolds_at_the_head_of_the_list'), 'use' => '&lt;button data-k-make>…&lt;/button> &lt;x-k.maker>…&lt;/x-k.maker>'])
    <button type="button" class="k-btn k-btn--primary k-specimen__start" data-k-make><x-k.icon name="plus" :size="15" /> {{ translate('add_new') }}</button>
    <x-k.maker><x-k.field :label="translate('brand')" for="k-demo-brand"><input id="k-demo-brand" class="k-input" type="text"></x-k.field></x-k.maker>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'word', 'says' => translate('something_to_know_beside_a_chapter'), 'use' => '&lt;x-k.word tone="warning">…&lt;/x-k.word>'])
    <div class="k-stack">
        <x-k.word>{{ translate('only_staff_can_see_this') }}</x-k.word>
        <x-k.word tone="good">{{ translate('all_that_is_needed_is_there') }}</x-k.word>
        <x-k.word tone="warning">{{ translate('one_product_is_below_its_threshold') }}</x-k.word>
        <x-k.word tone="danger">{{ translate('enter_a_price_greater_than_zero') }}</x-k.word>
    </div>
@endcomponent
