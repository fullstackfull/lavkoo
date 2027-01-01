<?php

namespace App\Services\Odoo\Taxes\Who;

use App\Enums\Odoo\TaxRegistrationState;
use App\Enums\SalesChannels\SalesChannel;
use App\Models\Admin;
use App\Models\LegalEntity;
use App\Models\OdooTaxAnswer;
use App\Models\OdooTaxPartyRegistration;
use App\Models\OdooTaxSellingCompany;
use App\Models\Seller;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the page of one country shows about who sells and who pays, and what is written from it. */
class WhoSellsAndOwes
{
    /** The most sellers and older answers a page lists. */
    public const SHOWN = 100;

    public function __construct(
        private readonly TaxAnswers $answers,
        private readonly WhoOwesTheTax $who,
        private readonly TaxShops $shops,
        private readonly WhoPaysSuggestions $suggestions,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('odoo_tax_answers') && Schema::hasTable('odoo_tax_selling_companies') && Schema::hasTable('odoo_tax_party_registrations') && Schema::hasTable('legal_entities');
    }

    /** @return array<string, mixed> */
    public function pageOf(string $country, string $day): array
    {
        $shops = array_map(fn (string $shop): array => $this->shop(storefront: $shop, country: $country, day: $day), $this->shops->shopsOf($country));
        $channels = array_map(fn (string $channel): array => $this->channel(channel: $channel, country: $country, day: $day), $this->channelsOf($country));
        $ofSellers = $this->ofSellers(country: $country, day: $day, shops: array_column($shops, 'key'));

        return [
            'country' => $country,
            'day' => $day,
            'shops' => $shops,
            'channels' => $channels,
            'sellers' => $ofSellers,
            'side' => $this->answers->sideOn(country: $country, day: $day),
            'open' => count(array_filter($shops, static fn (array $shop): bool => $shop['chosen'] === null))
                + count(array_filter($channels, static fn (array $channel): bool => !$channel['isAnswered']))
                + ($shops !== [] && in_array($ofSellers['answer'], [null, TaxAnswers::NOT_DECIDED], true) ? 1 : 0),
            'booksCompanies' => LegalEntity::query()->where('country', $country)->orderBy('id')->get(['id', 'legal_name']),
            'history' => $this->answers->history(country: $country, limit: self::SHOWN),
            'companyNames' => OdooTaxSellingCompany::query()->where('country', $country)->pluck('legal_name', 'id'),
        ];
    }

    /** @param array<string, mixed> $values */
    public function addCompany(string $country, array $values, Admin $by): OdooTaxSellingCompany
    {
        return DB::transaction(function () use ($country, $values, $by): OdooTaxSellingCompany {
            $company = OdooTaxSellingCompany::query()->create($values + ['country' => $country, 'written_by' => $by->id]);
            $this->audit->recordOrFail(action: 'odoo.taxes.selling_company', subject: ['type' => 'odoo_tax_selling_company', 'id' => (string) $company->id], after: $values, country: $country);

            return $company;
        });
    }

    /** @param array<string, mixed> $values */
    public function register(string $country, array $values, Admin $by): void
    {
        DB::transaction(function () use ($country, $values, $by): void {
            OdooTaxPartyRegistration::query()->create($values + ['country' => $country, 'confirmed_by' => $by->id]);
            $this->audit->recordOrFail(
                action: 'odoo.taxes.party_registration',
                subject: ['type' => $values['party'], 'id' => (string) $values['party_id']],
                after: array_diff_key($values, ['number' => null]),
                country: $country,
            );
        });
    }

    /** @param array<string, string|null> $parts by kind of sale, when the channel is split */
    public function answerForAChannel(string $country, string $channel, string $answer, array $parts, string $day, ?string $reason, Admin $by): bool
    {
        return DB::transaction(function () use ($country, $channel, $answer, $parts, $day, $reason, $by): bool {
            $isChanged = $this->answers->write(about: TaxAnswers::COLLECTOR, country: $country, answer: $answer, day: $day, by: $by, of: ['channel' => $channel], reason: $reason);
            foreach ($parts as $kind => $who) {
                $isPartChanged = $this->answers->write(
                    about: TaxAnswers::COLLECTOR,
                    country: $country,
                    answer: $who ?? TaxAnswers::NOT_DECIDED,
                    day: $day,
                    by: $by,
                    of: ['channel' => $channel, 'sale_kind' => $kind],
                    reason: $reason,
                );
                $isChanged = $isPartChanged || $isChanged;
            }

            return $isChanged;
        });
    }

    /** @return list<string> the kinds of sale a split channel is asked about; the goods of sellers in our own shop have a question of their own */
    public static function partsOf(string $channel): array
    {
        return in_array($channel, TaxAnswers::OWN_CHANNELS, true)
            ? [TaxAnswers::OWN_GOODS, TaxAnswers::CROSS_BORDER, TaxAnswers::SHIPPING]
            : TaxAnswers::SALE_KINDS;
    }

    /** @return array{key: string, companies: Collection<int, OdooTaxSellingCompany>, chosen: OdooTaxSellingCompany|null} */
    private function shop(string $storefront, string $country, string $day): array
    {
        $companies = OdooTaxSellingCompany::query()->with('registrations')->where('country', $country)->where('storefront', $storefront)->orderBy('id')->get();
        $chosen = $this->answers->on(about: TaxAnswers::SELLING_COMPANY, country: $country, day: $day, of: ['storefront' => $storefront]);

        return ['key' => $storefront, 'companies' => $companies, 'chosen' => $companies->firstWhere('id', (int) $chosen)];
    }

    /** @return array{key: string, isOurs: bool, answer: string|null, parts: array<string, string|null>, isAnswered: bool, offered: string|null, suggestions: list<array<string, string|null>>} */
    private function channel(string $channel, string $country, string $day): array
    {
        $ask = fn (string $kind): ?string => $this->answers->on(about: TaxAnswers::COLLECTOR, country: $country, day: $day, of: ['channel' => $channel, 'sale_kind' => $kind]);
        $answer = $ask('');
        $parts = [];
        foreach (self::partsOf($channel) as $kind) {
            $parts[$kind] = $ask($kind);
        }
        $isOurs = in_array($channel, TaxAnswers::OWN_CHANNELS, true);

        return [
            'key' => $channel,
            'isOurs' => $isOurs,
            'answer' => $answer,
            'parts' => $parts,
            'isAnswered' => $answer === TaxAnswers::SPLIT
                ? array_filter($parts, static fn (?string $part): bool => $part === null || $part === TaxAnswers::NOT_DECIDED) === []
                : $answer !== null && $answer !== TaxAnswers::NOT_DECIDED,
            'offered' => $isOurs ? TaxAnswers::BY_OUR_COMPANY : null,
            'suggestions' => $this->suggestions->ofAChannel(country: $country, channel: $channel),
        ];
    }

    /** @return list<string> our own two, the marketplaces the shop can be connected to, and any other that was named here */
    private function channelsOf(string $country): array
    {
        $named = OdooTaxAnswer::query()->where('about', TaxAnswers::COLLECTOR)->where('country', $country)->distinct()->orderBy('channel')->pluck('channel')->all();
        $connectable = array_map(static fn (SalesChannel $channel): string => $channel->value, array_filter(SalesChannel::cases(), static fn (SalesChannel $channel): bool => $channel->isExternal()));
        $ours = $this->shops->shopsOf($country) === [] ? [] : TaxAnswers::OWN_CHANNELS;

        return array_values(array_unique([...$ours, ...$connectable, ...$named]));
    }

    /**
     * @param list<string> $shops
     * @return array<string, mixed>
     */
    private function ofSellers(string $country, string $day, array $shops): array
    {
        $own = OdooTaxAnswer::query()->where('about', TaxAnswers::SELLER_GOODS)->where('country', $country)->get();
        $exceptions = $own->unique(static fn (OdooTaxAnswer $row): string => $row->storefront . '|' . $row->seller_id)
            ->reject(static fn (OdooTaxAnswer $row): bool => $row->storefront === '' && $row->seller_id === 0)
            ->map(fn (OdooTaxAnswer $row): array => [
                'storefront' => $row->storefront,
                'seller_id' => $row->seller_id,
                'answer' => $this->answers->on(about: TaxAnswers::SELLER_GOODS, country: $country, day: $day, of: ['storefront' => $row->storefront, 'seller_id' => $row->seller_id]),
            ])
            ->reject(static fn (array $row): bool => $row['answer'] === null || $row['answer'] === TaxAnswers::AS_THE_REST)
            ->values();
        $isByRegistration = $own->contains('answer', TaxAnswers::BY_REGISTRATION);

        return [
            'answer' => $this->answers->on(about: TaxAnswers::SELLER_GOODS, country: $country, day: $day),
            'exceptions' => $exceptions,
            'suggestions' => $this->suggestions->of(about: TaxAnswers::SELLER_GOODS, country: $country),
            'asksForRegistrations' => $isByRegistration,
            'missing' => $isByRegistration ? $this->sellersWithoutARegistration(country: $country, day: $day, shops: $shops) : collect(),
            'names' => $this->namesOf($exceptions->pluck('seller_id')->filter()->all()),
        ];
    }

    /**
     * The sellers whose goods cannot be decided because nobody wrote down whether they are registered.
     *
     * @param list<string> $shops
     * @return Collection<int, array{id: int, name: string}>
     */
    private function sellersWithoutARegistration(string $country, string $day, array $shops): Collection
    {
        $known = OdooTaxPartyRegistration::query()
            ->where(['party' => OdooTaxPartyRegistration::SELLER, 'country' => $country])
            ->whereIn('state', [TaxRegistrationState::Registered->value, TaxRegistrationState::NotRegistered->value])
            ->whereDate('begins_on', '<=', $day)
            ->where(static fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->select('party_id');
        $sellers = Seller::query()->withoutGlobalScopes()->with('shop')->where('status', 'approved')->whereNotIn('id', $known)->orderBy('id')->lazy(self::SHOWN)
            ->filter(fn (Seller $seller): bool => collect($shops)->contains(
                fn (string $shop): bool => $this->who->debtorOn(country: $country, storefront: $shop, sellerId: $seller->id, day: $day) === TaxAnswers::BY_REGISTRATION,
            ))
            ->take(self::SHOWN)
            ->collect();

        return $sellers->map(static fn (Seller $seller): array => ['id' => $seller->id, 'name' => (string) ($seller->shop?->name ?? $seller->id)])->values();
    }

    /** @param list<int> $sellerIds @return Collection<int, string> */
    private function namesOf(array $sellerIds): Collection
    {
        return $sellerIds === [] ? collect() : DB::table('shops')->whereIn('seller_id', $sellerIds)->pluck('name', 'seller_id');
    }
}
