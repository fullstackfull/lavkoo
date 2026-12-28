{{-- One channel account: how the product stands there, how it is written here, and the four things a person can do, in their order. Expects $row, $productId, $variantKey, $labels. --}}
@php
    $account = $row['account'];
    $draft = $row['draft'];
    $listing = $row['listing'];
    $readyToSend = $row['readyToSend'];
    $waiting = $row['waiting'];
    $draftBag = $errors->getBag('draft_' . $account->id);
    $clearanceBag = $errors->getBag('clearance_' . ($draft->id ?? 0));
    $publishBag = $errors->getBag('publish_' . ($draft->id ?? 0));
    $catalog = (array) ($draft?->catalog_match ?? []);
    $listingKey = $listing->listing_key ?? $row['sku'];
@endphp
<section class="k-door" id="at-{{ $account->id }}">
    <header>
        <h2><bdi>{{ $account->name }}</bdi></h2>
        <x-k.badge :tone="$listing ? 'success' : ($readyToSend ? 'info' : 'neutral')">{{ $labels->state($row['state']) }}</x-k.badge>
        <span>{{ translate($row['writeState']->labelKey()) }}</span>
    </header>

    <div class="k-door__faces">
        <div class="k-door__there">
            <h3>{{ translate('on_the_channel') }}</h3>
            @if ($listingKey || $draft?->channel_status || $draft?->submission_id || $draft?->checked_at)
                <x-k.facts lines>
                    @if ($listingKey)<div><dt>{{ translate('listing_key') }}</dt><dd><bdi>{{ $listingKey }}</bdi></dd></div>@endif
                    @if ($draft?->channel_status)<div><dt>{{ translate('what_the_channel_said') }}</dt><dd><bdi>{{ $draft->channel_status }}</bdi></dd></div>@endif
                    @if ($draft?->submission_id)<div><dt>{{ translate('submission') }}</dt><dd><bdi>{{ $draft->submission_id }}</bdi></dd></div>@endif
                    @if ($draft?->checked_at)<div><dt>{{ translate('last_checked') }}</dt><dd>{{ dateForItsReaders(date: $draft->checked_at, format: 'j F Y, H:i') }}</dd></div>@endif
                    @if (($draft?->channel_listing_statuses ?? []) !== [])<div><dt>{{ translate('channel_listing_statuses') }}</dt><dd><bdi>{{ implode(', ', array_map('strval', $draft->channel_listing_statuses)) }}</bdi></dd></div>@endif
                    @if (($draft?->published_payload ?? []) !== [])<div><dt>{{ translate('the_channel_confirms_it_holds') }}</dt><dd><bdi>{{ implode(', ', array_keys($draft->published_payload)) }}</bdi></dd></div>@endif
                    @if (($draft?->submitted_payload ?? []) !== [])<div><dt>{{ translate('sent_and_not_yet_confirmed') }}</dt><dd><bdi>{{ implode(', ', array_keys($draft->submitted_payload)) }}</bdi></dd></div>@endif
                    @if (($draft?->withheld_attributes ?? []) !== [])<div><dt>{{ translate('withheld_from_the_channel') }}</dt><dd><bdi>{{ implode(', ', array_map('strval', $draft->withheld_attributes)) }}</bdi><small>{{ translate('no_offer_is_ever_sent_from_here') }}</small></dd></div>@endif
                </x-k.facts>
            @else
                <p>{{ translate('the_channel_holds_nothing_of_it_yet') }}</p>
            @endif
            @unless ($row['canCreate'])<x-k.word>{{ translate('channel_cannot_create_listings') }}</x-k.word>@endunless
            @if ($draft?->refusal_code)<x-k.word tone="warning"><b>{{ translate('nothing_was_sent_and_here_is_why') }}</b>: {{ $labels->refusal($draft->refusal_code) }}</x-k.word>@endif

            @if (($catalog['state'] ?? null) !== null)
                <h4>{{ translate('what_the_channels_catalogue_says') }}</h4>
                @if ($catalog['state'] === 'unknown')
                    {{-- The answer that must never be shown as an empty catalogue: it is why nobody may create a listing yet. --}}
                    <x-k.word tone="warning"><b>{{ translate('the_channels_catalogue_could_not_be_asked') }}</b> {{ $labels->refusal('catalog_' . ($catalog['reason'] ?? '')) }}</x-k.word>
                @elseif ($catalog['state'] === 'none')
                    <p>{{ translate('the_channels_catalogue_holds_nothing_for_this_barcode') }}</p>
                @else
                    @if ($catalog['state'] === 'several')
                        <p><b>{{ translate('the_channel_holds_more_than_one_product_with_this_barcode') }}</b> {{ translate('choose_the_right_one_before_sending_anything') }}</p>
                    @endif
                    <ul class="k-door__found">
                        @foreach ((array) ($catalog['candidates'] ?? []) as $candidate)
                            @php($chosen = (string) ($draft->catalog_external_id ?? '') === (string) ($candidate['external_id'] ?? ''))
                            <li @class(['is-chosen' => $chosen])>
                                @if (!empty($candidate['image_url']))<img src="{{ $candidate['image_url'] }}" alt="" width="56" height="56" loading="lazy">@else<x-k.icon name="image" :size="22" />@endif
                                <div><b><bdi>{{ $candidate['title'] ?? $candidate['external_id'] }}</bdi></b>
                                    <small><bdi>{{ $candidate['external_id'] }}</bdi>@if (!empty($candidate['brand'])), <bdi>{{ $candidate['brand'] }}</bdi>@endif
                                        {{-- The channel's own word for the kind of thing it is: shown as it came, never translated. --}}
                                        @if (!empty($candidate['product_type'])), <bdi>{{ $candidate['product_type'] }}</bdi>@endif</small></div>
                                @if ($chosen)
                                    <span class="k-door__this"><x-k.icon name="check" :size="17" />{{ translate('this_one') }}</span>
                                @else
                                    <form method="POST" action="{{ route('admin.sales-channels.listings.catalog-item', $draft) }}">@csrf
                                        <input type="hidden" name="external_id" value="{{ $candidate['external_id'] }}">
                                        <x-k.button type="submit" size="sm">{{ translate('it_is_this_one') }}</x-k.button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif

            @if ($row['channelTypesCanBeRead'])
                <h4>{{ translate('the_channels_product_types') }}</h4>
                @include('admin-views.sales-channels.partials._product-type-list', ['list' => $row['channelTypes']])
            @endif
        </div>

        <form method="POST" action="{{ route('admin.sales-channels.listings.draft', ['product' => $productId, 'account' => $account->id]) }}" class="k-door__here">@csrf
            <input type="hidden" name="variant_key" value="{{ $variantKey }}">
            <h3>{{ translate('in_our_draft') }}</h3>
            @if ($row['problems'] !== [])
                <x-k.word tone="warning"><b>{{ translate('what_is_still_missing_or_wrong') }}</b>
                    <ul>@foreach (array_slice($row['problems'], 0, 12) as $problem)<li><bdi>{{ $labels->problem($problem) }}</bdi></li>@endforeach</ul></x-k.word>
            @endif

            @php($chosenProductType = (string) old('product_type', $draft->product_type ?? ''))
            @php($typesAreListed = $row['productTypes'] !== [] || $row['channelTypes'] !== null)
            <x-k.field :label="translate('the_channels_product_type')" for="product-type-{{ $account->id }}" :help="translate($typesAreListed ? 'the_channels_product_type_from_the_list_help' : 'the_channels_product_type_help')">
                @if ($row['productTypes'] !== [] || $row['channelTypes'] !== null)
                    {{-- The channel's own list, recorded once for the store, in place of the same type typed again per draft (H2-10). --}}
                    <select class="form-select form-select-sm" id="product-type-{{ $account->id }}" name="product_type">
                        <option value="">{{ translate('choose_the_channels_product_type') }}</option>
                        @foreach ($row['productTypes'] as $remoteId => $label)
                            <option value="{{ $remoteId }}" @selected($chosenProductType === (string) $remoteId)>{{ $label }}</option>
                        @endforeach
                        @foreach ($row['channelTypes']?->types ?? [] as $remoteId => $label)
                            @continue(array_key_exists($remoteId, $row['productTypes']))
                            <option value="{{ $remoteId }}" @selected($chosenProductType === (string) $remoteId)>{{ $label }}</option>
                        @endforeach
                        @if ($chosenProductType !== '' && !array_key_exists($chosenProductType, $row['productTypes']) && !$row['channelTypes']?->has($chosenProductType))
                            {{-- What the draft already carries is kept on the list, so opening the screen cannot quietly drop it. --}}
                            <option value="{{ $chosenProductType }}" selected>{{ $chosenProductType }}</option>
                        @endif
                    </select>
                @else
                    <input class="form-control" id="product-type-{{ $account->id }}" name="product_type" maxlength="191" dir="auto" value="{{ $chosenProductType }}">
                @endif
                @if ($draftBag->has('product_type'))<p class="k-field__error" role="alert">{{ $draftBag->first('product_type') }}</p>@endif
            </x-k.field>

            <p>
                @if ($row['requirements'] !== [])
                    <b>{{ translate('what_the_channel_says_it_requires') }}</b>: <bdi>{{ implode(', ', $row['requirements']) }}</bdi>.
                    {{ $row['requirementsFromTheOwner'] ? translate('requirements_declared_by_the_owner') : translate('requirements_as_the_channel_gave_them') }}
                @else
                    {{ translate('the_channel_has_not_been_asked_what_it_requires_yet') }}
                @endif
            </p>

            <div class="k-door__fields">
                <p aria-hidden="true"><b>{{ translate('the_channels_field') }}</b><b>{{ translate('value') }}</b></p>
                @foreach ($row['fields'] as $index => $field)
                    <div @class(['is-needed' => $field['required']])>
                        <input class="form-control" name="fields[{{ $index }}][name]" maxlength="191" dir="auto" placeholder="{{ translate('the_channels_field') }}" value="{{ $field['name'] }}"
                               aria-label="{{ translate('the_channels_field') }}" @readonly($field['fixed'] && $field['name'] !== '')>
                        <input class="form-control" name="fields[{{ $index }}][value]" maxlength="2000" dir="auto" placeholder="{{ translate('value') }}" value="{{ $field['value'] }}" aria-label="{{ translate('value') }}">
                        @if ($field['required'])<small>{{ translate('required_by_the_channel') }}</small>@endif
                    </div>
                @endforeach
            </div>
            @if ($draftBag->isNotEmpty() && ! $draftBag->has('product_type'))<p class="k-field__error" role="alert">{{ $draftBag->first() }}</p>@endif
            <div class="k-door__save"><x-k.button type="submit" :variant="$draft === null ? 'primary' : 'secondary'">{{ translate('save_the_draft') }}</x-k.button><small>{{ translate('saving_the_draft_sends_nothing') }}</small></div>
        </form>
    </div>

    @if ($draft !== null)
        @if ($row['needsClearance'])
            <form method="POST" action="{{ route('admin.sales-channels.listings.clearance', $draft) }}" class="k-door__licence">@csrf
                <div>
                    <h3>{{ translate('this_is_a_regulated_product') }}</h3>
                    <p>{{ translate('regulated_product_clearance_help') }}</p>
                    @if ($draft->hasRecordedClearance())
                        <p><b>{{ translate('clearance_on_record') }}: <bdi>{{ $draft->regulatory_clearance['reference'] ?? '' }}</bdi></b>, {{ translate('recorded_by') }} #{{ $draft->regulatory_clearance['by'] ?? '' }}@if (! empty($draft->regulatory_clearance['at'])), {{ dateForItsReaders(date: $draft->regulatory_clearance['at'], format: 'j F Y, H:i') }}@endif</p>
                    @endif
                </div>
                <x-k.field :label="translate('licence_or_decision_reference')" for="clearance-{{ $draft->id }}" :error="$clearanceBag->first('reference') ?: null">
                    <input class="form-control" id="clearance-{{ $draft->id }}" name="reference" maxlength="190" value="">
                </x-k.field>
                <x-k.button type="submit" icon="shield-check">{{ translate('record_the_clearance') }}</x-k.button>
            </form>
        @endif

        <ol class="k-door__hands">
            <li @class(['is-done' => in_array($catalog['state'] ?? null, ['one', 'several', 'none'], true)])>
                <form method="POST" action="{{ route('admin.sales-channels.listings.identify', $draft) }}">@csrf
                    <x-k.button type="submit">{{ translate('ask_the_catalogue') }}</x-k.button>
                    <p>{{ translate('ask_the_catalogue_help') }}</p>
                </form>
            </li>
            <li @class(['is-done' => $readyToSend || $waiting])>
                <form method="POST" action="{{ route('admin.sales-channels.listings.check', $draft) }}">@csrf
                    <x-k.button type="submit" :variant="$readyToSend || $waiting ? 'secondary' : 'primary'">{{ translate('check_it') }}</x-k.button>
                    <p>{{ translate('check_it_help') }}</p>
                </form>
            </li>
            <li @class(['is-done' => $waiting])>
                <form method="POST" action="{{ route('admin.sales-channels.listings.publish', $draft) }}">@csrf
                    <x-k.button type="submit" :variant="$readyToSend ? 'primary' : 'secondary'" :disabled="! $readyToSend && ! $waiting">{{ translate('send_it') }}</x-k.button>
                    <p><b>{{ $listing ? translate('send_the_change_to_the_channel') : translate('send_it_to_the_channel') }}.</b> @unless ($readyToSend || $waiting){{ translate('check_it_first') }}@endunless {{ $listing ? translate('send_the_change_help') : translate('send_it_help') }}</p>
                    @if ($row['writeState']->sendsForReal() && $publishingEnabled)
                        @include('admin-views.sales-channels.partials._switch', [
                            'name' => 'confirm_live', 'id' => 'confirm-live-' . $draft->id,
                            'label' => translate('yes_send_this_to_the_channel_for_real'), 'checked' => false, 'help' => translate($row['writeState']->helpKey()),
                        ])
                        @if ($publishBag->has('confirm_live'))<p class="k-field__error" role="alert">{{ $publishBag->first('confirm_live') }}</p>@endif
                    @else
                        <p>{{ translate($row['writeState']->helpKey()) }}</p>
                    @endif
                </form>
            </li>
            <li @class(['is-done' => ($draft->published_payload ?? []) !== []])>
                <form method="POST" action="{{ route('admin.sales-channels.listings.follow', $draft) }}">@csrf
                    <x-k.button type="submit" :variant="$waiting ? 'primary' : 'secondary'" :disabled="! $waiting">{{ translate('ask_the_channel_what_it_holds') }}</x-k.button>
                    <p>{{ $waiting ? translate('ask_the_channel_what_it_holds_help') : translate('nothing_is_waiting_for_the_channel') }}</p>
                </form>
            </li>
        </ol>
        @unless ($row['withdrawn'])
            <form method="POST" action="{{ route('admin.sales-channels.listings.withdraw', $draft) }}" class="k-door__away" onsubmit="return confirm(@js(translate('withdraw_this_draft_confirm')))">@csrf
                <button type="submit">{{ translate('withdraw_the_draft') }}</button>
            </form>
        @endunless
    @endif
</section>
