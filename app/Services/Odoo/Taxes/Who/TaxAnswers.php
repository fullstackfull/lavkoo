<?php

namespace App\Services\Odoo\Taxes\Who;

use App\Models\Admin;
use App\Models\OdooTaxAnswer;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The answers of the owner about taxes, each from its day on. What nobody answered is null, and no reader may put a guess in its place. */
class TaxAnswers
{
    public const SELLING_COMPANY = 'selling_company';
    public const COLLECTOR = 'collector';
    public const SELLER_GOODS = 'seller_goods';
    public const SIDE = 'side';

    public const NOT_DECIDED = 'not_decided';

    /** The narrower place has no answer of its own any more, and the wider one is read again. */
    public const AS_THE_REST = 'as_the_rest';

    public const BY_THE_CHANNEL = 'channel';
    public const BY_OUR_COMPANY = 'company';
    public const BY_THE_SELLER = 'seller';
    public const SPLIT = 'split';
    public const BY_REGISTRATION = 'by_registration';

    public const COLLECTORS = [self::BY_THE_CHANNEL, self::BY_OUR_COMPANY, self::BY_THE_SELLER, self::SPLIT, self::NOT_DECIDED];
    public const DEBTORS = [self::BY_OUR_COMPANY, self::BY_THE_SELLER, self::BY_REGISTRATION, self::NOT_DECIDED];

    public const OWN_GOODS = 'own_goods';
    public const GOODS_OF_A_SELLER = 'goods_of_a_seller';
    public const CROSS_BORDER = 'cross_border';
    public const SHIPPING = 'shipping';
    public const FEES = 'fees';
    public const SALE_KINDS = [self::OWN_GOODS, self::GOODS_OF_A_SELLER, self::CROSS_BORDER, self::SHIPPING, self::FEES];

    public const WEBSITE = 'website';
    public const APP = 'app';
    public const OWN_CHANNELS = [self::WEBSITE, self::APP];

    /** The side whose amount goes into the documents. The other one only checks it. */
    public const SHOP = 'shop';
    public const ODOO = 'odoo';
    public const SIDES = [self::SHOP, self::ODOO];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param array{storefront?: string, channel?: string, sale_kind?: string, seller_id?: int} $of
     * @param CarbonInterface|null $knownAt leaves out what was written after that moment
     * @return string|null the answer as it was written, "not decided" and "as the rest" too
     */
    public function on(string $about, string $country, string $day, array $of = [], ?CarbonInterface $knownAt = null): ?string
    {
        return OdooTaxAnswer::query()
            ->where($this->place(about: $about, country: $country, of: $of))
            ->whereDate('begins_on', '<=', $day)
            ->when($knownAt !== null, static fn ($query) => $query->where('created_at', '<=', $knownAt))
            ->orderByDesc('begins_on')
            ->orderByDesc('id')
            ->value('answer');
    }

    /** The shop works the tax out, as the owner decided, until the other side is chosen for a country. A document keeps the side that stood when it was decided. */
    public function sideOn(string $country, string $day, ?CarbonInterface $knownAt = null): string
    {
        $answer = $this->on(about: self::SIDE, country: $country, day: $day, knownAt: $knownAt);

        return in_array($answer, self::SIDES, true) ? $answer : self::SHOP;
    }

    /**
     * Writes an answer that differs from the one that stands on its day, and nothing when it does not.
     *
     * @param array{storefront?: string, channel?: string, sale_kind?: string, seller_id?: int} $of
     */
    public function write(string $about, string $country, string $answer, string $day, Admin $by, array $of = [], ?string $reason = null): bool
    {
        return DB::transaction(function () use ($about, $country, $answer, $day, $by, $of, $reason): bool {
            $before = $this->on(about: $about, country: $country, day: $day, of: $of);
            if ($before === $answer || ($before === null && in_array($answer, [self::NOT_DECIDED, self::AS_THE_REST], true))) {
                return false;
            }
            $place = $this->place(about: $about, country: $country, of: $of);
            OdooTaxAnswer::query()->create($place + ['answer' => $answer, 'begins_on' => $day, 'reason' => $reason, 'confirmed_by' => $by->id]);
            $this->audit->recordOrFail(
                action: 'odoo.taxes.answer',
                subject: ['type' => 'odoo_tax_answer', 'id' => $about],
                before: ['answer' => $before],
                after: $place + ['answer' => $answer, 'begins_on' => $day],
                country: $country,
            );

            return true;
        });
    }

    /** @return Collection<int, OdooTaxAnswer> everything that was ever answered for a country, the newest first */
    public function history(string $country, int $limit): Collection
    {
        return OdooTaxAnswer::query()->where('country', $country)->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array<string, string|int> */
    private function place(string $about, string $country, array $of): array
    {
        return ['about' => $about, 'country' => $country] + $of + ['storefront' => '', 'channel' => '', 'sale_kind' => '', 'seller_id' => 0];
    }
}
