<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\Coupon;
use App\Services\Coupon\CouponFigures;
use App\Services\CouponService;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The platform's coupons of one market (F-048): read whole, changed, and switched on or off, by the rules and the services of the panel's own screen.
 *
 * Every coupon of the platform can be switched. What a coupon gives is changed here only for the kind the phone makes, a discount for everybody that the
 * platform bears; the others name a seller or a customer, and are looked after on the web. An order that used a coupon keeps the discount it was given.
 */
final class PlatformCoupons
{
    public const STATES = ['active', 'draft'];

    public const ANOTHER_KIND = 'coupon_is_changed_on_the_web';

    public const NO_MONEY_OF_ITS_OWN = 'coupon_market_has_no_active_currency';

    public const ENDED = 'coupon_has_ended';

    private const PERCENT_DECIMALS = 2;

    public function __construct(
        private readonly PlatformCouponDrafts $drafts,
        private readonly CouponRepositoryInterface $couponRepo,
        private readonly CouponService $couponService,
        private readonly StorefrontCurrency $currency,
    ) {
    }

    /** @return array{coupons: list<array<string, mixed>>, total: int} */
    public function ofMarket(string $market, ?string $state, int $offset, int $limit): array
    {
        $coupons = $this->drafts->ofThePlatformIn(market: $market)
            ->when($state !== null, static fn ($query) => $query->where('status', $state === 'active' ? 1 : 0));

        return [
            'total' => (clone $coupons)->count(),
            'coupons' => $coupons->orderByDesc('id')->offset($offset)->limit($limit)->get()->map($this->described(...))->all(),
        ];
    }

    /** @return array<string, mixed> the panel's rules for the fields a coupon from the phone has */
    public function rulesOfAChange(int $couponId): array
    {
        return ['code' => ['required', 'string', 'max:15', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($couponId)]] + $this->drafts->rulesOfANewOne();
    }

    /**
     * @param array<string, mixed> $new the validated answer of {@see rulesOfAChange()}
     *
     * @return array{coupon: array<string, mixed>, before: array<string, int|string|null>, after: array<string, int|string|null>}
     */
    public function change(string $market, int $couponId, string $stamp, array $new): array
    {
        $coupon = $this->held(market: $market, couponId: $couponId);

        if (!self::isOfThePhonesKind(coupon: $coupon)) {
            throw PlatformAdminApiException::notPossible(reason: self::ANOTHER_KIND);
        }

        if (!CouponCountry::isInItsOwnMoney(couponId: $couponId)) {
            throw PlatformAdminApiException::notPossible(reason: self::NO_MONEY_OF_ITS_OWN);
        }

        $refusal = CouponFigures::refusalFor(discountType: $new['discount_type'], discount: $new['discount'], minimumPurchase: $new['min_purchase']);
        if ($refusal !== null) {
            throw PlatformAdminApiException::notPossible(reason: $refusal);
        }

        $stands = $this->figuresOf(coupon: $coupon);
        $wanted = $this->asFigures(coupon: $coupon, new: $new);

        if (PlatformRowStamp::hasSomethingToChange(what: 'coupon', stamp: $stamp, stands: $stands, wanted: $wanted, current: $this->described(coupon: $coupon))) {
            $form = new Request($wanted + [
                'coupon_type' => $coupon->coupon_type,
                'coupon_bearer' => $coupon->coupon_bearer,
                'seller_id' => $coupon->seller_id ?? 'inhouse',
                'customer_id' => $coupon->customer_id,
            ]);
            $this->couponRepo->update(id: (string) $couponId, data: CouponCountry::inMoneyOf(coupon: $coupon, callback: fn (): array => $this->couponService->getUpdateData(request: $form)));
        }

        $changed = array_diff_assoc($wanted, $stands);

        return ['coupon' => $this->described(coupon: $coupon->refresh()), 'before' => array_intersect_key($stands, $changed), 'after' => $changed];
    }

    /** @return array{coupon: array<string, mixed>, from: string, to: string} */
    public function switch(string $market, int $couponId, string $stamp, string $state): array
    {
        $coupon = $this->held(market: $market, couponId: $couponId);
        $stands = $this->figuresOf(coupon: $coupon);

        if (PlatformRowStamp::hasSomethingToChange(what: 'coupon', stamp: $stamp, stands: $stands, wanted: ['state' => $state], current: $this->described(coupon: $coupon))) {
            if ($state === 'active' && $stands['expire_date'] < now()->toDateString()) {
                throw PlatformAdminApiException::notPossible(reason: self::ENDED);
            }

            $this->couponRepo->update(id: (string) $couponId, data: ['status' => (int) ($state === 'active')]);
        }

        return ['coupon' => $this->described(coupon: $coupon->refresh()), 'from' => $stands['state'], 'to' => $state];
    }

    private function held(string $market, int $couponId): Coupon
    {
        return $this->drafts->ofThePlatformIn(market: $market)->lockForUpdate()->find($couponId) ?? throw PlatformAdminApiException::notFound(what: 'coupon');
    }

    private static function isOfThePhonesKind(Coupon $coupon): bool
    {
        return $coupon->coupon_type === 'discount_on_purchase' && $coupon->coupon_bearer === 'inhouse' && (int) $coupon->customer_id === 0 && (int) $coupon->seller_id === 0;
    }

    /** @return array<string, mixed> */
    private function described(Coupon $coupon): array
    {
        $figures = $this->figuresOf(coupon: $coupon);

        return ['id' => (int) $coupon->id] + $figures + [
            'kind' => (string) $coupon->coupon_type,
            'currency' => $this->currencyOf(coupon: $coupon),
            'may_change' => self::isOfThePhonesKind(coupon: $coupon),
            'stamp' => PlatformRowStamp::of(figures: $figures),
        ];
    }

    /** @return array<string, int|string|null> the coupon as the panel's form shows it, in the money of its market */
    private function figuresOf(Coupon $coupon): array
    {
        $isPercentage = $coupon->discount_type === 'percentage';

        return [
            'title' => (string) $coupon->title,
            'code' => (string) $coupon->code,
            'state' => (int) $coupon->status === 1 ? 'active' : 'draft',
            'discount_type' => (string) $coupon->discount_type,
            'discount' => $isPercentage ? self::percent(value: $coupon->discount) : $this->inABox(coupon: $coupon, stored: $coupon->discount),
            'min_purchase' => $this->inABox(coupon: $coupon, stored: $coupon->min_purchase),
            'max_discount' => $isPercentage ? $this->inABox(coupon: $coupon, stored: $coupon->max_discount) : null,
            'limit' => $coupon->limit === null ? null : (int) $coupon->limit,
            'start_date' => substr((string) $coupon->getRawOriginal('start_date'), 0, 10),
            'expire_date' => substr((string) $coupon->getRawOriginal('expire_date'), 0, 10),
        ];
    }

    /**
     * @param array<string, mixed> $new
     *
     * @return array<string, int|string|null>
     */
    private function asFigures(Coupon $coupon, array $new): array
    {
        $isPercentage = $new['discount_type'] === 'percentage';
        $decimals = $this->decimalsOf(coupon: $coupon);
        $amount = static fn (mixed $typed): string => number_format((float) $typed, $decimals, '.', '');

        return [
            'title' => (string) $new['title'],
            'code' => (string) $new['code'],
            'discount_type' => (string) $new['discount_type'],
            'discount' => $isPercentage ? self::percent(value: $new['discount']) : $amount($new['discount']),
            'min_purchase' => $amount($new['min_purchase']),
            'max_discount' => $isPercentage ? $amount($new['max_discount']) : null,
            'limit' => (int) $new['limit'],
            'start_date' => (string) $new['start_date'],
            'expire_date' => (string) $new['expire_date'],
        ];
    }

    private function inABox(Coupon $coupon, mixed $stored): string
    {
        return number_format((float) CouponCountry::inMoneyOf(coupon: $coupon, callback: static fn (): float|int => usdToDefaultCurrency(amount: (float) $stored)), $this->decimalsOf(coupon: $coupon), '.', '');
    }

    private static function percent(mixed $value): string
    {
        return number_format((float) $value, self::PERCENT_DECIMALS, '.', '');
    }

    private function decimalsOf(Coupon $coupon): int
    {
        return $this->currency->decimalsOf(currencyCode: $this->currencyOf(coupon: $coupon));
    }

    private function currencyOf(Coupon $coupon): string
    {
        $market = CouponCountry::storeOf(couponId: $coupon->id);

        return $market === null ? strtoupper(getCurrencyCode()) : StorefrontResolver::fromConfig()->currencyOf(countryCode: $market);
    }
}
