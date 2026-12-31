@use('App\Services\Storefront\StorefrontTaxApproval')
@use('App\Services\Storefront\StorefrontTaxWriter')
<x-k.part :title="translate('the_company_that_sells_there')" :lead="$mayPrepareItsCountry && $mayWriteTheLegalSide ? translate('it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry') : null">
    @if (!$mayPrepareItsCountry || !$mayWriteTheLegalSide)
        <p class="k-owned" data-company="{{ $company ? 'yes' : 'no' }}"><x-k.icon name="building" :size="24" /><b dir="auto">{{ $company?->legal_name ?? translate('no_company_is_registered_there') }}</b></p>
    @else
        <form method="POST" action="{{ route('admin.storefronts.markets.company', $code) }}" data-k-bench>@csrf
            {{-- The head of the invoices this company will write, with what is typed below. --}}
            <div class="k-letterhead" aria-hidden="true">
                <b dir="auto" data-k-mirror="legal_name" data-k-empty="{{ translate('legal_name_of_the_company') }}"></b>
                <span dir="auto" data-k-mirror="address" data-k-empty=""></span>
                <p><span><small>{{ translate('tax_registration_number') }}</small><bdi class="k-num" data-k-mirror="tax_registration_number" data-k-empty="…"></bdi></span><span><small>{{ translate('commercial_registration_number') }}</small><bdi class="k-num" data-k-mirror="commercial_registration_number" data-k-empty="…"></bdi></span></p>
            </div>
            <div class="k-askings">
                @foreach ([
                    'legal_name' => [translate('legal_name_of_the_company'), 191, true],
                    'trade_name' => [translate('trade_name'), 191, false],
                    'tax_registration_number' => [translate('tax_registration_number'), 64, false],
                    'commercial_registration_number' => [translate('commercial_registration_number'), 64, false],
                    'invoice_series_key' => [translate('letters_its_invoice_numbers_begin_with'), 16, false],
                    'invoice_number_format' => [translate('form_of_its_invoice_numbers'), 64, false],
                ] as $field => [$label, $longest, $isRequired])
                    <x-k.field :label="$label" :name="$field" :required="$isRequired">
                        <input class="form-control" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $longest }}" @required($isRequired) dir="auto" value="{{ old($field, $company?->{$field}) }}">
                    </x-k.field>
                @endforeach
                <x-k.field :label="translate('day_its_invoices_are_numbered_from')" name="invoices_numbered_from">
                    <label class="k-day k-day--field"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input id="invoices_numbered_from" name="invoices_numbered_from" type="date" aria-label="{{ translate('day_its_invoices_are_numbered_from') }}" value="{{ old('invoices_numbered_from', $company?->invoices_numbered_from?->format('Y-m-d')) }}"></label>
                </x-k.field>
                <x-k.field :label="translate('address')" name="address">
                    <textarea class="form-control" id="address" name="address" rows="2" maxlength="1000" dir="auto">{{ old('address', $company?->address) }}</textarea>
                </x-k.field>
            </div>
            <x-k.button type="submit" variant="primary">{{ translate('save_the_company') }}</x-k.button>
        </form>
    @endif
    @unless ($companies_are_read)
        <p class="k-toward__note"><x-k.icon name="info" :size="17" />{{ translate('the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet') }}</p>
    @endunless
</x-k.part>

<x-k.part :title="translate('tax')">
    <p class="k-rates" data-tax="{{ $tax['own'] ? 'own' : 'none' }}">
        @if (!$tax['own'])
            {{ translate('no_tax_is_charged_there') }}
        @elseif ($tax['type'] === StorefrontTaxWriter::PRODUCT_WISE)
            {{ translate('each_product_carries_its_own_rates') }}
        @else
            @foreach ($tax['rates'] as $rate)<span><b class="k-num" dir="ltr">{{ percentInFigures(figure: $rate['rate']) }}</b><bdi>{{ $rate['name'] }}</bdi></span>@endforeach
            <small>{{ $tax['included'] ? translate('included_in_the_prices') : translate('added_to_the_prices') }}</small>
        @endif
    </p>
    @if ($tax_approval['approved_by'])
        <p class="k-vouched__by" data-approved-tax><x-k.icon name="shield-check" :size="19" /><span>{{ translate('approval') }}: <b dir="auto">{{ $tax_approval['approved_by'] }}</b></span><bdi>{{ $tax_approval['reference'] }}</bdi>@if ($tax_approval['status'] === StorefrontTaxApproval::STALE)<span class="is-bad">{{ translate('the_tax_changed_after_it_was_approved') }}</span>@endif</p>
    @endif
    @if ($mayPrepareItsCountry && $mayWriteTheLegalSide)
        <details class="k-deed" @if (old('rates')) open @endif><summary><x-k.icon name="percent" :size="19" />{{ translate('how_the_tax_is_charged') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.markets.tax', $code) }}">@csrf
                <div class="k-askings">
                    <x-k.field :label="translate('how_the_tax_is_charged')" name="type">
                        <select class="form-select" id="type" name="type">
                            <option value="{{ StorefrontTaxWriter::ORDER_WISE }}" @selected(old('type', $tax['type']) === StorefrontTaxWriter::ORDER_WISE)>{{ translate('one_rate_on_the_whole_order') }}</option>
                            <option value="{{ StorefrontTaxWriter::PRODUCT_WISE }}" @selected(old('type', $tax['type']) === StorefrontTaxWriter::PRODUCT_WISE)>{{ translate('each_product_carries_its_own_rates') }}</option>
                        </select>
                    </x-k.field>
                    <div class="k-ticks is-low">
                        <input type="hidden" name="is_included" value="0">
                        <label class="k-ticked" for="is_included">
                            <input class="form-check-input" type="checkbox" id="is_included" name="is_included" value="1" @checked((bool) old('is_included', $tax['included']))>
                            {{ translate('the_prices_include_it') }}
                        </label>
                    </div>
                    @foreach ([0, 1] as $line)
                        <x-k.field :label="translate('name_of_the_tax')" :for="'rate-name-' . $line">
                            <input class="form-control" id="rate-name-{{ $line }}" name="rates[{{ $line }}][name]" maxlength="191" dir="auto" value="{{ old("rates.$line.name", $tax['rates'][$line]['name'] ?? '') }}">
                        </x-k.field>
                        <x-k.field :label="translate('rate_in_percent')" :for="'rate-' . $line">
                            <input class="form-control" id="rate-{{ $line }}" name="rates[{{ $line }}][rate]" maxlength="7" inputmode="decimal" dir="ltr" value="{{ old("rates.$line.rate", $tax['rates'][$line]['rate'] ?? '') }}">
                        </x-k.field>
                    @endforeach
                </div>
                <x-k.button type="submit" variant="primary">{{ translate('save_the_tax') }}</x-k.button>
            </form>
        </details>
    @endif
    @if ($mayPrepareItsCountry && $mayApproveTheLegalSide)
        <details class="k-deed"><summary><x-k.icon name="shield-check" :size="19" />{{ $tax['own'] ? translate('approve_the_tax_as_it_is') : translate('approve_that_no_tax_is_charged') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.markets.tax.approve', $code) }}">@csrf
                <input type="hidden" name="decision" value="{{ $tax['own'] ? StorefrontTaxApproval::DECISION_SETUP : StorefrontTaxApproval::DECISION_NO_TAX }}">
                @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'tax-approval', 'who' => translate('who_approved_the_tax'), 'withTheDay' => false])
                <x-k.step-up id="tax-approval" />
                <x-k.button type="submit" variant="primary">{{ $tax['own'] ? translate('approve_the_tax_as_it_is') : translate('approve_that_no_tax_is_charged') }}</x-k.button>
            </form>
        </details>
    @endif
</x-k.part>

<x-k.part :title="translate('legal_texts')" :lead="translate('the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards')">
    @if ($legal_review['reviewed_by'] ?? null)
        <p class="k-vouched__by" data-reviewed><x-k.icon name="scale" :size="19" /><span>{{ translate('reviewed_by') }}: <b dir="auto">{{ $legal_review['reviewed_by'] }}</b></span><bdi>{{ $legal_review['reference'] }}</bdi></p>
    @endif
    @if ($mayWriteTheLegalSide || $mayApproveTheLegalSide)
        <x-k.button icon="file-text" :href="route('admin.storefronts.legal-texts.index', $code)">{{ translate('legal_texts') }}</x-k.button>
    @endif
    @if ($mayPrepare && $mayApproveTheLegalSide)
        <details class="k-deed" @if (old('text_hashes')) open @endif><summary><x-k.icon name="scale" :size="19" />{{ translate('record_the_review') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.markets.legal-review', $code) }}">@csrf
                @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'legal-review', 'who' => translate('the_lawyer_or_the_office_that_read_the_texts')])
                <x-k.step-up id="legal-review" />
                <x-k.field :label="translate('marks_of_the_texts_that_were_read')" name="text_hashes" :hint="translate('asked_for_only_while_a_review_names_the_exact_texts')">
                    <input class="form-control" id="text_hashes" name="text_hashes" dir="ltr" maxlength="2000" value="{{ old('text_hashes') }}">
                </x-k.field>
                <x-k.button type="submit" variant="primary">{{ translate('record_the_review') }}</x-k.button>
            </form>
        </details>
    @endif
</x-k.part>
