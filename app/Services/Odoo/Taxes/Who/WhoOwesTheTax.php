<?php

namespace App\Services\Odoo\Taxes\Who;

use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxRegistrationState;
use App\Models\OdooTaxPartyRegistration;
use App\Models\OdooTaxSellingCompany;
use App\Services\Odoo\Taxes\Data\TaxQuestion;

/** From the answers of the owner to who owes the tax of one line on its day. What was not answered comes back as the thing that is missing. */
class WhoOwesTheTax
{
    private const OF_THE_QUESTION = [
        TaxAnswers::BY_THE_CHANNEL => TaxQuestion::BY_THE_PLATFORM,
        TaxAnswers::BY_OUR_COMPANY => TaxQuestion::BY_THE_COMPANY,
        TaxAnswers::BY_THE_SELLER => TaxQuestion::BY_THE_SELLER,
    ];

    public function __construct(private readonly TaxAnswers $answers)
    {
    }

    /** What keeps a sale of a shop from being that of the company in whose books it stands, or null when the answer names that company. */
    public function gapOfTheCompany(string $storefront, string $country, int $legalEntityId, ?string $day): ?TaxGap
    {
        if ($day === null) {
            return null;
        }
        $chosen = $this->answers->on(about: TaxAnswers::SELLING_COMPANY, country: $country, day: $day, of: ['storefront' => $storefront]);
        $company = ctype_digit((string) $chosen) ? OdooTaxSellingCompany::query()->where('storefront', $storefront)->find((int) $chosen) : null;

        return match (true) {
            $company === null => TaxGap::SellingCompanyUnknown,
            $company->legal_entity_id !== $legalEntityId => TaxGap::SellingCompanyNotInTheBooks,
            default => null,
        };
    }

    /**
     * A sale of the company's own website or app. An order does not say which of the two it came by, so they have to agree.
     *
     * @return array{0: string|null, 1: TaxGap|null}
     */
    public function onOurOwn(string $country, string $saleKind, ?bool $goesAbroad, ?string $day): array
    {
        if ($day === null) {
            return [null, null];
        }
        [$website, $app] = array_map(
            fn (string $channel): array => $this->ofAChannel(channel: $channel, country: $country, saleKind: $saleKind, goesAbroad: $goesAbroad, day: $day),
            TaxAnswers::OWN_CHANNELS,
        );

        return match (true) {
            $website[1] !== null => $website,
            $app[1] !== null => $app,
            $website[0] !== $app[0] => [null, TaxGap::WebsiteOrAppUnknown],
            default => $website,
        };
    }

    /** @return array{0: string|null, 1: TaxGap|null} */
    public function onAChannel(string $channel, string $country, string $saleKind, ?bool $goesAbroad, ?string $day): array
    {
        return $day === null ? [null, null] : $this->ofAChannel(channel: $channel, country: $country, saleKind: $saleKind, goesAbroad: $goesAbroad, day: $day);
    }

    /**
     * Goods a seller sells in our shop. The narrowest answer wins: this seller in this shop, this seller, this shop, the country.
     *
     * @return array{0: string|null, 1: TaxGap|null} `unsettled` while nobody answered, so that a rule that names the role can still decide
     */
    public function ofASellersGoods(string $country, string $storefront, int $sellerId, ?string $day): array
    {
        if ($day === null) {
            return [TaxQuestion::UNSETTLED, null];
        }
        $answer = $this->debtorOn(country: $country, storefront: $storefront, sellerId: $sellerId, day: $day);

        return match (true) {
            $answer === TaxAnswers::BY_REGISTRATION => $this->byTheRegistrationOf(sellerId: $sellerId, country: $country, day: $day),
            isset(self::OF_THE_QUESTION[$answer ?? '']) => [self::OF_THE_QUESTION[$answer], null],
            default => [TaxQuestion::UNSETTLED, null],
        };
    }

    public function debtorOn(string $country, string $storefront, int $sellerId, string $day): ?string
    {
        foreach ([[$storefront, $sellerId], ['', $sellerId], [$storefront, 0], ['', 0]] as [$shop, $seller]) {
            $answer = $this->answers->on(about: TaxAnswers::SELLER_GOODS, country: $country, day: $day, of: ['storefront' => $shop, 'seller_id' => $seller]);
            if ($answer !== null && $answer !== TaxAnswers::AS_THE_REST) {
                return $answer;
            }
        }

        return null;
    }

    public function registrationOf(string $party, int $partyId, string $country, string $day): ?OdooTaxPartyRegistration
    {
        return OdooTaxPartyRegistration::query()
            ->where(['party' => $party, 'party_id' => $partyId, 'country' => $country])
            ->whereDate('begins_on', '<=', $day)
            ->where(static fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->orderByDesc('begins_on')
            ->orderByDesc('id')
            ->first();
    }

    /** @return array{0: string|null, 1: TaxGap|null} */
    private function byTheRegistrationOf(int $sellerId, string $country, string $day): array
    {
        return match ($this->registrationOf(party: OdooTaxPartyRegistration::SELLER, partyId: $sellerId, country: $country, day: $day)?->state) {
            TaxRegistrationState::Registered => [TaxQuestion::BY_THE_SELLER, null],
            TaxRegistrationState::NotRegistered => [TaxQuestion::BY_THE_COMPANY, null],
            default => [null, TaxGap::SellerRegistrationUnknown],
        };
    }

    /** @return array{0: string|null, 1: TaxGap|null} */
    private function ofAChannel(string $channel, string $country, string $saleKind, ?bool $goesAbroad, string $day): array
    {
        $ask = fn (string $kind): ?string => $this->answers->on(about: TaxAnswers::COLLECTOR, country: $country, day: $day, of: ['channel' => $channel, 'sale_kind' => $kind]);
        $answer = $ask('');
        if ($answer === TaxAnswers::SPLIT) {
            $abroad = $ask(TaxAnswers::CROSS_BORDER);
            $answer = $ask($saleKind);
            if ($goesAbroad === null && $abroad !== $answer) {
                return [null, TaxGap::BuyerPlaceUnknown];
            }
            $answer = $goesAbroad === true ? $abroad : $answer;
        }
        $who = self::OF_THE_QUESTION[$answer ?? ''] ?? null;

        return [$who, $who === null ? TaxGap::CollectorUnknown : null];
    }
}
