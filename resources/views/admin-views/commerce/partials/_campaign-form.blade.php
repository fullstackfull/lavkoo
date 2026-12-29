{{-- A campaign: its name, its days, its shops, and what it hangs in each of the four places of the page. areas/campaigns.js gathers the places into the one field the server reads. --}}
@php
    use App\Services\Commerce\CommerceWords;

    $fieldsOf = [
        'hero_banner' => ['title', 'subtitle', 'image', 'link', 'button_text'],
        'promotional_banner' => ['title', 'subtitle', 'image', 'link', 'button_text'],
        'banner_strip' => ['title', 'image', 'link'],
        'product_slider' => ['title', 'source', 'collection_id', 'limit'],
        'flash_deal' => ['title'],
        'spacer' => ['height'],
    ];
    $sources = ['featured', 'best_selling', 'new_arrival', 'top_rated', 'collection'];
@endphp
<form action="{{ route('admin.commerce.campaigns.store') }}" method="post" id="cp-form" class="k-pane k-sheet" data-k-campaign>
    @csrf
    <h2 class="k-hanging-form__title" id="cp-form-title" data-k-new="{{ translate('new_campaign') }}" data-k-change="{{ translate('edit_the_campaign') }}">{{ translate('new_campaign') }}</h2>
    <x-k.part :title="translate('its_name_and_its_page')">
        <div class="k-fields k-part__fields">
            <x-k.field class="is-whole" :label="translate('campaign_name')" for="cp-name" required :hint="translate('only_you_see_this_name')">
                <input type="text" name="name" id="cp-name" class="form-control" required maxlength="120" placeholder="{{ translate('ramadan_sale') }}">
            </x-k.field>
            <x-k.field :label="translate('page')" for="cp-page">
                <div class="select-wrapper">
                    <select name="page" id="cp-page" class="form-select">
                        @foreach ($pages as $pageSlug)
                            <option value="{{ $pageSlug }}">{{ $nameOfThePage($pageSlug) }}</option>
                        @endforeach
                    </select>
                </div>
            </x-k.field>
            <x-k.field :label="translate('priority')" for="cp-priority" :hint="translate('from_1_to_100_the_higher_one_is_seen_when_two_want_the_same_place')">
                <input type="number" name="priority" id="cp-priority" class="form-control" min="1" max="100" value="30">
            </x-k.field>
        </div>
    </x-k.part>

    <x-k.part :title="translate('from_when_to_when')" :lead="translate('leave_a_day_open_and_it_runs_from_the_moment_you_put_it_up_until_you_take_it_down')">
        <div class="k-fields k-part__fields">
            <x-k.field :label="translate('starts')" for="cp-starts">
                <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" name="starts_at" id="cp-starts" class="form-control"></span>
            </x-k.field>
            <x-k.field :label="translate('ends')" for="cp-ends">
                <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" name="ends_at" id="cp-ends" class="form-control"></span>
            </x-k.field>
        </div>
    </x-k.part>

    @if (count($campaignMarkets->choices()) > 0)
        <x-k.part class="k-markets" data-k-markets :title="translate('markets_this_campaign_runs_in')">
            <div class="k-part__fields">
                @include('admin-views.partials._promotion-markets-field', [
                    'promotionMarkets' => $campaignMarkets, 'promotion' => null, 'fieldId' => 'cp-markets',
                    'label' => translate('markets_this_campaign_runs_in'), 'boxClass' => 'k-field',
                ])
            </div>
        </x-k.part>
    @endif

    <x-k.part :title="translate('what_it_hangs_in_the_page')" :lead="translate('the_page_has_four_places_leave_empty_what_stays_as_it_is')">
        <div class="k-places" id="cp-overrides">
            @foreach ($slots as $slot)
                <fieldset class="k-place cp-override" data-k-place="{{ $slot }}">
                    <legend class="visually-hidden">{{ CommerceWords::of(word: $slot) }}</legend>
                    <div class="k-place__head">
                        <span class="k-place__where" aria-hidden="true">@foreach ($slots as $other)<i class="{{ $other === $slot ? 'is-here' : '' }}"></i>@endforeach</span>
                        <label for="cp-type-{{ $slot }}">{{ CommerceWords::of(word: $slot) }}</label>
                        <div class="select-wrapper">
                            <select class="form-select" id="cp-type-{{ $slot }}" data-k-type data-k-name="{{ CommerceWords::of(word: $slot) }}">
                                <option value="">{{ translate('nothing_here') }}</option>
                                @foreach ($types as $type)
                                    <option value="{{ $type }}">{{ CommerceWords::of(word: $type) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="k-fields k-place__fields">
                        @foreach (['title', 'subtitle', 'image', 'link', 'button_text', 'source', 'collection_id', 'limit', 'height'] as $key)
                            <x-k.field :label="CommerceWords::of(word: $key)" :for="'cp-' . $slot . '-' . $key" data-k-for="{{ implode(' ', array_keys(array_filter($fieldsOf, static fn (array $keys): bool => in_array($key, $keys, true)))) }}" hidden>
                                @if ($key === 'source')
                                    <div class="select-wrapper"><select class="form-select" id="cp-{{ $slot }}-{{ $key }}" data-setting-key="{{ $key }}">
                                        @foreach ($sources as $source)<option value="{{ $source }}">{{ CommerceWords::of(word: $source) }}</option>@endforeach
                                    </select></div>
                                @elseif ($key === 'collection_id')
                                    <div class="select-wrapper"><select class="form-select" id="cp-{{ $slot }}-{{ $key }}" data-setting-key="{{ $key }}">
                                        <option value="">{{ translate('choose_a_collection') }}</option>
                                        @foreach ($collectionNames as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                    </select></div>
                                @else
                                    <input type="{{ in_array($key, ['limit', 'height'], true) ? 'number' : 'text' }}" class="form-control" id="cp-{{ $slot }}-{{ $key }}" data-setting-key="{{ $key }}" @if (in_array($key, ['image', 'link'], true)) dir="ltr" @endif>
                                @endif
                            </x-k.field>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <input type="hidden" name="overrides" id="cp-overrides-json" value="[]">
    </x-k.part>

    <input type="hidden" name="id" id="cp-editing-id" value="" disabled>
    <x-k.save :making="true">
        <button type="button" class="btn btn-secondary px-4" id="cp-cancel-edit" hidden>{{ translate('stop_editing_and_make_a_new_one') }}</button>
        <button type="submit" class="btn btn-primary px-4" id="cp-submit"
                data-store="{{ route('admin.commerce.campaigns.store') }}"
                data-update="{{ route('admin.commerce.campaigns.update') }}"
                data-create-label="{{ translate('create_campaign') }}"
                data-update-label="{{ translate('save_Changes') }}">{{ translate('create_campaign') }}</button>
    </x-k.save>
</form>
