@use('App\Services\Storefront\StorefrontTaxApproval')
@use('App\Services\Storefront\StorefrontTaxWriter')
<x-k.card :title="translate('the_company_that_sells_there')" class="mb-3">
    @if (!$mayPrepareItsCountry || !$mayWriteTheLegalSide)
        <p class="mb-0" data-company="{{ $company ? 'yes' : 'no' }}">{{ $company?->legal_name ?? translate('no_company_is_registered_there') }}</p>
    @else
        <p class="fs-12 text-muted mb-3">{{ translate('it_is_the_company_of_the_whole_country_and_its_numbers_are_the_ones_its_invoices_carry') }}</p>
        <form method="POST" action="{{ route('admin.storefronts.markets.company', $code) }}">@csrf
            <div class="row g-3">
                @foreach ([
                    'legal_name' => [translate('legal_name_of_the_company'), 191, true],
                    'trade_name' => [translate('trade_name'), 191, false],
                    'tax_registration_number' => [translate('tax_registration_number'), 64, false],
                    'commercial_registration_number' => [translate('commercial_registration_number'), 64, false],
                    'invoice_series_key' => [translate('letters_its_invoice_numbers_begin_with'), 16, false],
                    'invoice_number_format' => [translate('form_of_its_invoice_numbers'), 64, false],
                ] as $field => [$label, $longest, $isRequired])
                    <div class="col-md-6">
                        <x-k.field :label="$label" :name="$field" :required="$isRequired">
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $longest }}" @required($isRequired) value="{{ old($field, $company?->{$field}) }}">
                        </x-k.field>
                    </div>
                @endforeach
                <div class="col-md-6">
                    <x-k.field :label="translate('day_its_invoices_are_numbered_from')" name="invoices_numbered_from">
                        <input class="form-control" id="invoices_numbered_from" name="invoices_numbered_from" type="date" dir="ltr" value="{{ old('invoices_numbered_from', $company?->invoices_numbered_from?->format('Y-m-d')) }}">
                    </x-k.field>
                </div>
                <div class="col-md-6">
                    <x-k.field :label="translate('address')" name="address">
                        <textarea class="form-control" id="address" name="address" rows="2" maxlength="1000">{{ old('address', $company?->address) }}</textarea>
                    </x-k.field>
                </div>
            </div>
            <button class="btn btn-primary btn-sm mt-3" type="submit">{{ translate('save_the_company') }}</button>
        </form>
    @endif
    @unless ($companies_are_read)
        <p class="fs-12 text-muted mt-3 mb-0">{{ translate('the_companies_of_the_countries_are_switched_off_so_nothing_reads_them_yet') }}</p>
    @endunless
</x-k.card>

<x-k.card :title="translate('tax')" class="mb-3">
    <p class="mb-3" data-tax="{{ $tax['own'] ? 'own' : 'none' }}">
        @if (!$tax['own'])
            {{ translate('no_tax_is_charged_there') }}
        @elseif ($tax['type'] === StorefrontTaxWriter::PRODUCT_WISE)
            {{ translate('each_product_carries_its_own_rates') }}
        @else
            @foreach ($tax['rates'] as $rate)<x-k.badge tone="neutral" :dot="false">{{ $rate['name'] }} <span dir="ltr">{{ $rate['rate'] }}%</span></x-k.badge> @endforeach
            {{ $tax['included'] ? translate('included_in_the_prices') : translate('added_to_the_prices') }}
        @endif
    </p>
    @if ($mayPrepareItsCountry && $mayWriteTheLegalSide)
        <form method="POST" action="{{ route('admin.storefronts.markets.tax', $code) }}">@csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <x-k.field :label="translate('how_the_tax_is_charged')" name="type">
                        <select class="form-select" id="type" name="type">
                            <option value="{{ StorefrontTaxWriter::ORDER_WISE }}" @selected(old('type', $tax['type']) === StorefrontTaxWriter::ORDER_WISE)>{{ translate('one_rate_on_the_whole_order') }}</option>
                            <option value="{{ StorefrontTaxWriter::PRODUCT_WISE }}" @selected(old('type', $tax['type']) === StorefrontTaxWriter::PRODUCT_WISE)>{{ translate('each_product_carries_its_own_rates') }}</option>
                        </select>
                    </x-k.field>
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <input type="hidden" name="is_included" value="0">
                    <label class="d-inline-flex align-items-center gap-2 mb-2" for="is_included">
                        <input class="form-check-input m-0" type="checkbox" id="is_included" name="is_included" value="1" @checked((bool) old('is_included', $tax['included']))>
                        {{ translate('the_prices_include_it') }}
                    </label>
                </div>
                @foreach ([0, 1] as $line)
                    <div class="col-md-6">
                        <x-k.field :label="translate('name_of_the_tax')" :name="'rate-name-' . $line">
                            <input class="form-control" id="rate-name-{{ $line }}" name="rates[{{ $line }}][name]" maxlength="191" value="{{ old("rates.$line.name", $tax['rates'][$line]['name'] ?? '') }}">
                        </x-k.field>
                    </div>
                    <div class="col-md-6">
                        <x-k.field :label="translate('rate_in_percent')" :name="'rate-' . $line">
                            <input class="form-control" id="rate-{{ $line }}" name="rates[{{ $line }}][rate]" maxlength="7" inputmode="decimal" dir="ltr" value="{{ old("rates.$line.rate", $tax['rates'][$line]['rate'] ?? '') }}">
                        </x-k.field>
                    </div>
                @endforeach
            </div>
            <button class="btn btn-primary btn-sm mt-3" type="submit">{{ translate('save_the_tax') }}</button>
        </form>
    @endif
    @if ($tax_approval['approved_by'])
        <p class="fs-12 text-muted mt-3 mb-0" data-approved-tax>{{ translate('approval') }}: {{ $tax_approval['approved_by'] }}, {{ $tax_approval['reference'] }}@if ($tax_approval['status'] === StorefrontTaxApproval::STALE) · {{ translate('the_tax_changed_after_it_was_approved') }}@endif</p>
    @endif
    @if ($mayPrepareItsCountry && $mayApproveTheLegalSide)
        <form class="border-top pt-3 mt-3" method="POST" action="{{ route('admin.storefronts.markets.tax.approve', $code) }}">@csrf
            <input type="hidden" name="decision" value="{{ $tax['own'] ? StorefrontTaxApproval::DECISION_SETUP : StorefrontTaxApproval::DECISION_NO_TAX }}">
            @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'tax-approval', 'who' => translate('who_approved_the_tax'), 'withTheDay' => false])
            <x-k.step-up id="tax-approval" />
            <button class="btn btn-outline-primary btn-sm" type="submit">{{ $tax['own'] ? translate('approve_the_tax_as_it_is') : translate('approve_that_no_tax_is_charged') }}</button>
        </form>
    @endif
</x-k.card>

<x-k.card :title="translate('legal_texts')" class="mb-3">
    <p class="fs-12 text-muted mb-3">{{ translate('the_texts_are_written_approved_and_published_on_their_own_page_and_a_lawyer_reviews_them_afterwards') }}</p>
    @if ($mayWriteTheLegalSide || $mayApproveTheLegalSide)
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.legal-texts.index', $code) }}">{{ translate('legal_texts') }}</a>
    @endif
    @if ($legal_review['reviewed_by'] ?? null)
        <p class="fs-12 text-muted mt-3 mb-0" data-reviewed>{{ translate('reviewed_by') }}: {{ $legal_review['reviewed_by'] }}, {{ $legal_review['reference'] }}</p>
    @endif
    @if ($mayPrepare && $mayApproveTheLegalSide)
        <form class="border-top pt-3 mt-3" method="POST" action="{{ route('admin.storefronts.markets.legal-review', $code) }}">@csrf
            @include('admin-views.storefronts.markets.partials._confirmation-fields', ['prefix' => 'legal-review', 'who' => translate('the_lawyer_or_the_office_that_read_the_texts')])
            <x-k.step-up id="legal-review" />
            <x-k.field class="mb-2" :label="translate('marks_of_the_texts_that_were_read')" name="text_hashes" :hint="translate('asked_for_only_while_a_review_names_the_exact_texts')">
                <input class="form-control form-control-sm" id="text_hashes" name="text_hashes" dir="ltr" maxlength="2000" value="{{ old('text_hashes') }}">
            </x-k.field>
            <button class="btn btn-outline-primary btn-sm" type="submit">{{ translate('record_the_review') }}</button>
        </form>
    @endif
</x-k.card>
