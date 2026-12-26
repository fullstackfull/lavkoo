<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\Coupon;
use App\Services\Coupon\CouponFigures;
use App\Services\CouponService;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Coupons prepared from the phone (F-036): one kind, a discount for everybody that the platform bears, stored SWITCHED OFF.
 *
 * Nothing here switches a coupon on, so what is made here gives no discount to anybody until somebody looked at its figures and switched it on: at the
 * panel, or through {@see PlatformCoupons} with a capability of its own. The rules of the figures are the panel's ({@see CouponFigures}, {@see CouponService}), read in the money of the coupon's own market.
 */
final class PlatformCouponDrafts
{
    public const DISCOUNT_TYPES = ['percentage', 'amount'];

    public const MARKETS_ARE_NOT_APART = 'markets_do_not_have_coupons_of_their_own';

    private const OWN = 'admin';

    private const EVERY_CUSTOMER = 0;

    public function __construct(
        private readonly CouponRepositoryInterface $couponRepo,
        private readonly CouponService $couponService,
        private readonly PlatformMarkets $markets,
        private readonly StorefrontCurrency $currency,
    ) {
    }

    /** @return array{coupons: list<array<string, mixed>>, total: int} the platform's coupons of one market that are switched off, newest first */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $coupons = $this->ofThePlatformIn(market: $market)->where('status', 0);

        return [
            'total' => (clone $coupons)->count(),
            'coupons' => $coupons->orderByDesc('id')->offset($offset)->limit($limit)->get()->map(self::described(...))->all(),
        ];
    }

    /** @return array<string, mixed> the panel's rules for the fields a draft from here has */
    public function rulesOfANewOne(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:15', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:coupons,code'],
            'discount_type' => ['required', Rule::in(self::DISCOUNT_TYPES)],
            'discount' => ['required', 'numeric', 'gt:0'],
            'min_purchase' => ['required', ...Coupon::MONEY_FIGURE_RULES],
            'max_discount' => ['required_if:discount_type,percentage', ...Coupon::MONEY_FIGURE_RULES],
            'limit' => ['required', 'min:1', ...array_diff(Coupon::USES_PER_CUSTOMER_RULES, ['min:0', 'nullable'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'expire_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @param array<string, mixed> $new the validated answer of {@see rulesOfANewOne()}
     *
     * @return array<string, mixed>
     */
    public function draft(string $market, array $new): array
    {
        if (!CouponCountry::isTracked() && $market !== $this->markets->defaultCountry()) {
            throw PlatformAdminApiException::notPossible(reason: self::MARKETS_ARE_NOT_APART);
        }

        $refusal = CouponFigures::refusalFor(discountType: $new['discount_type'], discount: $new['discount'], minimumPurchase: $new['min_purchase']);

        if ($refusal !== null) {
            throw PlatformAdminApiException::notPossible(reason: $refusal);
        }

        $form = new Request($new + [
            'max_discount' => null,
            'coupon_type' => 'discount_on_purchase',
            'coupon_bearer' => 'inhouse',
            'seller_id' => 'inhouse',
            'customer_id' => self::EVERY_CUSTOMER,
            'storefront_country' => $market,
        ]);
        $coupon = $this->couponRepo->add(data: $this->currency->within(country: $market, callback: fn (): array => $this->couponService->getAddData(request: $form)));
        $coupon->forceFill(['status' => 0])->save();

        return self::described(coupon: $coupon->refresh());
    }

    /** The platform's own coupons of one market, whatever became of them. */
    public function ofThePlatformIn(string $market): Builder
    {
        return $this->inMarket(market: $market)->where('added_by', self::OWN);
    }

    private function inMarket(string $market): Builder
    {
        $coupons = Coupon::query();

        return CouponCountry::isTracked() || $market === $this->markets->defaultCountry()
            ? CouponCountry::belongingTo(query: $coupons, country: $market)
            : $coupons->whereRaw('1 = 0');
    }

    /** @return array<string, mixed> */
    private static function described(Coupon $coupon): array
    {
        return [
            'id' => (int) $coupon->id,
            'title' => (string) $coupon->title,
            'code' => (string) $coupon->code,
            'state' => (int) $coupon->status === 1 ? 'active' : 'draft',
            'discount_type' => (string) $coupon->discount_type,
            'start_date' => substr((string) $coupon->getRawOriginal('start_date'), 0, 10),
            'expire_date' => substr((string) $coupon->getRawOriginal('expire_date'), 0, 10),
        ];
    }
}
