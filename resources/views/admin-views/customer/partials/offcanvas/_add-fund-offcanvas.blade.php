{{-- Money is added to the wallet of a customer in two steps: what is added to whom, and then the same said back in one sentence before it is done. --}}
@use('App\Services\Storefront\StorefrontChoice')
<div class="offcanvas offcanvas-end" tabindex="-1" id="add-fund-modal" aria-labelledby="add-fund-name">
    <form action="{{ route('admin.customer.wallet.add-fund') }}" method="post"
          enctype="multipart/form-data" id="add-fund" class="k-own-filter k-adds" novalidate="novalidate" data-k-done="{{ translate('fund_added_successfully') }}" data-k-failed="{{ translate('failed_to_create_transaction') }}">
        @csrf
        <div class="offcanvas-header">
            <h3 id="add-fund-name">{{ translate('Add_Fund_to_Customer_Wallet') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part" data-k-step="ask">
                <x-k.field :label="translate('Select_Customer')" for="fund-customer" required>
                    <select name="customer_id" id="fund-customer" class="custom-select" data-choices="customers" data-choices-without="all" data-k-missing="{{ translate('choose_whose_wallet_the_money_goes_into') }}">
                        <option value="" disabled selected>{{ translate('Choose_customer_to_add_fund') }}</option>
                        @foreach(array_filter($customers, static fn (array $customer): bool => $customer['id'] !== 'all') as $customer)
                            <option value="{{ $customer['id'] }}"
                                {{ (request('customer_id', 'all') === (string) $customer['id']) ? 'selected' : '' }}>
                                {{ $customer['text'] }}
                            </option>
                        @endforeach
                    </select>
                </x-k.field>
                @if ($creditMarkets !== [])
                    <x-k.field :label="translate('country_of_the_wallet')" for="credit-market" required>
                        <select name="market" id="credit-market" class="custom-select" required data-k-missing="{{ translate('choose_the_country_whose_wallet_the_fund_goes_into') }}">
                            @if (count($creditMarkets) > 1)
                                <option value="" disabled selected>{{ translate('choose_the_country_whose_wallet_the_fund_goes_into') }}</option>
                            @endif
                            @foreach($creditMarkets as $country => $currencyCode)
                                <option value="{{ $country }}" data-currency="{{ $currencyCode }}">{{ StorefrontChoice::nameOf($country) }} ({{ $currencyCode }})</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
                <div class="k-adds__sum">
                    <label for="amount">{{ translate('Amount') }}</label>
                    <span dir="ltr">
                        <input type="number" class="k-adds__amount" name="amount" id="amount" min="0" inputmode="decimal"
                               step="{{ $creditMarkets === [] ? smallestUnitOfTheDefaultCurrency() : 'any' }}" placeholder="0" data-required-msg="{{ translate('amount_field_is_required')}}" data-k-missing="{{ translate('Amount_cannot_be_zero_or_negative') }}" required>
                        <bdi data-k-currency data-k-own="{{ getCurrencyCode(type: 'default') }}">@if ($creditMarkets === []){{ getCurrencyCode(type: 'default') }}@endif</bdi>
                    </span>
                </div>
                <x-k.field :label="translate('reference') . ' (' . translate('optional') . ')'" for="reference">
                    <input type="text" class="k-input" name="reference" placeholder="{{ translate('for_example_a_gift_or_a_correction') }}" id="reference" maxlength="30" data-maxlength="30">
                </x-k.field>
                <p class="k-adds__mistake" id="amount_error" role="alert" hidden></p>
            </div>
            <div class="k-slip" data-k-step="say" hidden>
                <x-k.scene name="receipt" :height="96" />
                <p class="k-slip__said" tabindex="-1">
                    {{ translate('you_are_adding') }}
                    <b class="k-num" dir="ltr"><span data-k-says="amount"></span> <span data-k-says="currency"></span></b>
                    {{ translate('to_the_wallet_of') }}
                    <b><bdi data-k-says="person"></bdi></b>
                </p>
                <dl>
                    @if ($creditMarkets !== [])<div><dt>{{ translate('country_of_the_wallet') }}</dt><dd data-k-says="market"></dd></div>@endif
                    <div data-k-if="reference"><dt>{{ translate('reference') }}</dt><dd><bdi data-k-says="reference"></bdi></dd></div>
                </dl>
                <p class="k-slip__told">{{ translate('the_customer_is_told_at_once_by_a_notification_and_by_email') }}</p>
            </div>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" data-k-step="ask" data-bs-dismiss="offcanvas">{{ translate('Cancel') }}</x-k.button>
            <x-k.button variant="primary" type="submit" data-k-step="ask">{{ translate('look_it_over') }}</x-k.button>
            <x-k.button variant="secondary" data-k-step="say" data-k-back hidden>{{ translate('back') }}</x-k.button>
            <x-k.button variant="primary" type="submit" data-k-step="say" hidden>{{ translate('Add_Fund') }}</x-k.button>
        </div>
    </form>
</div>
