<?php

namespace App\Services\DiscountShares;

use App\Contracts\Repositories\DiscountAgreementRepositoryInterface;
use App\Models\DiscountAgreement;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * What the shops agreed to pay of the platform's discounts, and who pays for a discount as things stand.
 *
 * The platform pays for what it offers. A discount of the platform's that names the shop, or shares its cost with it, is the platform's all the same until the
 * shop agreed to those terms, and from the moment the shop ends its agreement. A discount the shop made itself is the shop's, and needs no agreement.
 */
class DiscountAgreements
{
    public const SETTING = 'gcc.discounts.shares.enabled';

    public function __construct(private readonly DiscountAgreementRepositoryInterface $agreements)
    {
    }

    /** False until the migration has run, and then every discount is borne and recorded as it was before. */
    public static function areKept(): bool
    {
        return config(self::SETTING, true) === true && Schema::hasTable('order_discount_shares') && Schema::hasTable('discount_agreements');
    }

    public function whoPaysNow(DiscountTerms $terms, string $sellerIs, int|string|null $sellerId): WhoPaysNow
    {
        if ($sellerIs !== 'seller' || !$terms->asksTheShopToPay()) {
            return WhoPaysNow::thePlatform(asked: $terms->whoPays);
        }

        if ($terms->madeByTheShop) {
            return new WhoPaysNow(asked: $terms->whoPays, whoPays: $terms->whoPays, shopPercent: $terms->shopPercent);
        }

        $agreement = $this->inForce(terms: $terms, sellerId: (int) $sellerId);

        return $agreement === null
            ? WhoPaysNow::thePlatform(asked: $terms->whoPays)
            : new WhoPaysNow(asked: $terms->whoPays, whoPays: $terms->whoPays, shopPercent: $terms->shopPercent, agreementId: $agreement->id);
    }

    /** What the shop said of these terms, and where it said nothing, what it agreed to beforehand for offers like them. */
    public function inForce(DiscountTerms $terms, int $sellerId): ?DiscountAgreement
    {
        $said = $this->agreements->lastOnTheTerms(sellerId: $sellerId, termsHash: $terms->hash());
        if ($said !== null) {
            return $said->decision === DiscountAgreement::ACCEPTED ? $said : null;
        }

        $standing = $this->standingOf(sellerId: $sellerId);

        return $standing !== null && self::covers(standing: $standing, terms: $terms) ? $standing : null;
    }

    /** Saying again what was said last changes nothing, and leaves on record who said it first. */
    public function decide(DiscountTerms $terms, int $sellerId, string $decision, DecidedBy $by): DiscountAgreement
    {
        $said = $this->agreements->lastOnTheTerms(sellerId: $sellerId, termsHash: $terms->hash());

        return $said?->decision === $decision ? $said : $this->agreements->add([
            'seller_id' => $sellerId,
            'source' => $terms->source,
            'reference' => $terms->reference,
            'terms_hash' => $terms->hash(),
            'terms' => $terms->toArray(),
            'who_pays' => $terms->whoPays,
            'shop_percent' => $terms->shopPercent,
            'decision' => $decision,
        ] + $by->toArray());
    }

    /** The agreement a shop gave beforehand, while it lasts. */
    public function standingOf(int $sellerId): ?DiscountAgreement
    {
        $last = $this->agreements->lastFromTheSource(sellerId: $sellerId, source: DiscountTerms::STANDING);

        return $last?->decision === DiscountAgreement::ACCEPTED && Carbon::parse($last->terms['until'])->endOfDay()->isFuture() ? $last : null;
    }

    /** @param array{shop_percent_up_to: float, discount_percent_up_to: float, until: string} $bounds */
    public function agreeBeforehand(int $sellerId, array $bounds, DecidedBy $by): DiscountAgreement
    {
        return $this->writeTheStanding(sellerId: $sellerId, bounds: $bounds, decision: DiscountAgreement::ACCEPTED, by: $by);
    }

    public function endTheStandingOf(int $sellerId, DecidedBy $by): void
    {
        $standing = $this->standingOf(sellerId: $sellerId);
        if ($standing !== null) {
            $this->writeTheStanding(sellerId: $sellerId, bounds: $standing->terms, decision: DiscountAgreement::ENDED, by: $by);
        }
    }

    /** @param int|null $page the page of the request itself when none is named */
    public function historyOf(int $sellerId, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->agreements->historyOf(sellerId: $sellerId, perPage: $perPage, page: $page);
    }

    /**
     * An amount off, and a free delivery, have no per cent to hold against what the shop allowed, so they are always asked for by themselves.
     */
    public static function covers(DiscountAgreement $standing, DiscountTerms $terms): bool
    {
        return $terms->percentOff !== null
            && $terms->percentOff <= (float) $standing->terms['discount_percent_up_to']
            && $terms->shopPercent <= (float) $standing->terms['shop_percent_up_to'];
    }

    /** @param array<string, mixed> $bounds */
    private function writeTheStanding(int $sellerId, array $bounds, string $decision, DecidedBy $by): DiscountAgreement
    {
        return $this->agreements->add([
            'seller_id' => $sellerId,
            'source' => DiscountTerms::STANDING,
            'terms_hash' => hash('sha256', (string) json_encode([DiscountTerms::STANDING, $bounds])),
            'terms' => $bounds,
            'who_pays' => DiscountTerms::SHARED,
            'shop_percent' => $bounds['shop_percent_up_to'],
            'decision' => $decision,
        ] + $by->toArray());
    }
}
