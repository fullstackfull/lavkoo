<?php

namespace App\Services\Coupon;

use App\Models\Coupon;
use App\Services\Audience\Audiences;
use App\Services\Platform\Policy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * A coupon for a group of customers.
 *
 * The switch decides whether the form offers a group. A coupon that has one stays that group's while the switch is off: turning it off must not open the coupon to
 * everybody. Where nobody is named as the customer, no such coupon is shown.
 */
final class CouponsOfAGroup
{
    public const SWITCH = 'coupons_for_a_group';
    public const COLUMN = 'audience';

    public static function areOffered(): bool
    {
        return self::columnReady() && (bool) app(Policy::class)->get(self::SWITCH);
    }

    /**
     * The coupons for everybody, and those of the groups this customer stands in.
     *
     * @param Builder<Coupon> $coupons
     * @return Builder<Coupon>
     */
    public static function narrow(Builder $coupons, ?int $customerId): Builder
    {
        if (!self::columnReady()) {
            return $coupons;
        }
        $column = $coupons->getModel()->qualifyColumn(self::COLUMN);
        $groups = app(Audiences::class)->segmentsOf(customerId: $customerId);

        return $coupons->where(static fn (Builder $either): Builder => $either->whereNull($column)->when($groups !== [], static fn (Builder $theirs): Builder => $theirs->orWhereIn($column, $groups)));
    }

    public static function mayBeUsedBy(Coupon $coupon, int|string|null $customerId): bool
    {
        $audience = $coupon->getAttribute(self::COLUMN);

        return $audience === null || app(Audiences::class)->holds(audience: $audience, customerId: (int) $customerId);
    }

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return self::areOffered() ? [self::COLUMN => ['nullable', 'string', 'max:150', 'starts_with:' . Audiences::SEGMENT]] : [];
    }

    /** @return array{audience?: string|null} what a form that offered the group says about it */
    public static function attributesFrom(object $request): array
    {
        return self::areOffered() && $request->has(self::COLUMN) ? [self::COLUMN => $request->input(self::COLUMN) ?: null] : [];
    }

    private static function columnReady(): bool
    {
        return once(static fn (): bool => Schema::hasColumn('coupons', self::COLUMN));
    }
}
