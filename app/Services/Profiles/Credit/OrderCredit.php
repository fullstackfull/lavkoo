<?php

namespace App\Services\Profiles\Credit;

use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Profiles\ProfileSettings;
use Closure;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Who brought an order: the owner of the coupon on it, or of the link its customer opened. One person, or two where the shop lets the first and the last of them share it, written once, with the order. It changes no price, no
 * total, no tax and nothing a seller is owed, and an order is placed as well where it cannot be written.
 *
 * An order that a gateway reports is credited by what was kept when its payment started. The request that brings the report belongs to the gateway, and says nothing.
 */
class OrderCredit
{
    use DetectsConcurrencyErrors;

    /** The name in `payment_requests.additional_data`. */
    public const KEPT_WITH_A_PAYMENT_AS = 'profile_credit';

    public const BY_CODE = 'code';
    public const BY_LINK = 'link';

    private const TABLE = 'profile_order_credits';

    /** Beside a credit, the one of the person whose link was opened first. */
    private const SHARED_WITH = 'shared_with';

    /** The last figures of a telephone number, which are the same however its country is written before them. */
    private const FIGURES_THAT_TELL = 8;

    public function __construct(private readonly ProfileSettings $settings, private readonly ProfileLinks $links, private readonly OpenedLink $opened)
    {
    }

    /** @return array<string, mixed> nothing where nobody is credited */
    public function toKeep(Request $request, ?string $couponCode): array
    {
        try {
            $credit = $this->decide($request, $couponCode);
        } catch (Throwable $failure) {
            Log::error('Who brought a payment could not be kept with it.', ['failure' => $failure->getMessage()]);
            $credit = null;
        }

        return $credit === null ? [] : [self::KEPT_WITH_A_PAYMENT_AS => $credit];
    }

    /** Called inside the transaction of the order. @return bool whether somebody brought it, so that nothing more is asked about an order that nobody did */
    public function write(int|string $orderId, ?string $couponCode): bool
    {
        try {
            $settlement = PaymentSettlementScope::current();
            $credit = $settlement === null ? $this->decide(request(), $couponCode) : $settlement->credit;
            if ($credit === null) {
                return false;
            }
            DB::transaction(function () use ($orderId, $credit): void {
                foreach (array_filter([$credit[self::SHARED_WITH] ?? null, array_diff_key($credit, [self::SHARED_WITH => 0])]) as $one) {
                    if (!$this->isTheirOwn($orderId, (int) $one['profile_id'])) {
                        DB::table(self::TABLE)->insertOrIgnore(['order_id' => $orderId, 'created_at' => now()] + $one);
                    }
                }
            });

            return true;
        } catch (Throwable $failure) {
            // The database has taken the whole order back here, so the order has to be written again; going on would leave a part of it.
            if ($this->causedByConcurrencyError($failure)) {
                throw $failure;
            }
            Log::error('Who brought an order could not be written.', ['order_id' => $orderId, 'failure' => $failure->getMessage()]);

            return false;
        }
    }

    /**
     * The person an order of this request would be credited to last, by the same rules and without writing anything; 0 for nobody.
     *
     * @param Closure(): array<array-key, mixed> $buyers whoever has an e-mail address or a telephone of the buyer, read only where somebody would be credited
     */
    public function wouldBeWrittenFor(Request $request, ?string $couponCode, Closure $buyers): int
    {
        $settlement = PaymentSettlementScope::current();
        $credit = $settlement === null ? $this->toKeep($request, $couponCode)[self::KEPT_WITH_A_PAYMENT_AS] ?? null : $settlement->credit;
        $people = $credit === null ? [] : array_column(array_filter([$credit, $credit[self::SHARED_WITH] ?? null]), 'profile_id');
        $buyers = $people === [] ? [] : $buyers();

        return (int) (array_find($people, fn (int|string $profileId): bool => !$this->isOneOf($buyers, (int) $profileId)) ?? 0);
    }

    /** @return array{profile_id: int, basis: string, link_id: int|null, coupon_id: int|null, touched_at: string|null, days: int, share_percent?: int, shared_with?: array<string, mixed>}|null */
    private function decide(Request $request, ?string $couponCode): ?array
    {
        $code = in_array($couponCode = trim((string) $couponCode), ['', '0'], true) ? null : $couponCode;
        $hasOpened = OpenedLink::isCarriedBy($request);
        if (($code === null && !$hasOpened) || !$this->links->areOn()) {
            return null;
        }
        $byCode = $code === null || !$this->settings->get('links.coupons') ? null : $this->byCode($code);
        $byLink = $hasOpened && ($byCode === null || $this->settings->get('links.wins') === self::BY_LINK) ? $this->byLink($request) : null;

        return $byLink ?? $byCode;
    }

    private function byCode(string $code): ?array
    {
        $coupon = DB::table('profile_coupons as whose')->join('coupons', 'coupons.id', '=', 'whose.coupon_id')->join('public_profiles as profile', 'profile.id', '=', 'whose.profile_id')
            ->where(['coupons.code' => $code, 'profile.status' => PublicProfile::ACTIVE])->first(['whose.profile_id', 'whose.coupon_id']);

        return $coupon === null ? null : ['profile_id' => (int) $coupon->profile_id, 'basis' => self::BY_CODE, 'link_id' => null, 'coupon_id' => (int) $coupon->coupon_id, 'touched_at' => null] + $this->days();
    }

    private function byLink(Request $request): ?array
    {
        $opened = $this->settings->get('links.several') === 'shared' ? $this->opened->allOf($request) : array_filter([$this->opened->of($request)]);
        $credits = array_map(fn (array $one): array => [
            'profile_id' => $one['link']->profile_id, 'basis' => self::BY_LINK, 'link_id' => $one['link']->id, 'coupon_id' => null, 'touched_at' => $one['at']->toDateTimeString(),
        ] + $this->days(), $opened);
        if (count($credits) < 2) {
            return $credits[0] ?? null;
        }
        $first = $this->settings->get('links.share_of_the_first');

        return $credits[1] + ['share_percent' => 100 - $first, self::SHARED_WITH => $credits[0] + ['share_percent' => $first]];
    }

    /** @return array{days: int} */
    private function days(): array
    {
        return ['days' => $this->settings->get('links.days')];
    }

    /** Whether the person bought it: the same e-mail address or telephone on the order and on their account. Nothing of it is kept. */
    private function isTheirOwn(int|string $orderId, int $profileId): bool
    {
        $order = DB::table('orders')->where('id', $orderId)->first(['customer_id', 'is_guest', 'shipping_address_data', 'billing_address_data']);

        return $this->isOneOf([
            json_decode((string) $order->shipping_address_data, true), json_decode((string) $order->billing_address_data, true),
            (array) ($order->is_guest ? [] : DB::table('users')->where('id', $order->customer_id)->first(['email', 'phone'])),
        ], $profileId);
    }

    /** @param array<array-key, mixed> $buyers */
    private function isOneOf(array $buyers, int $profileId): bool
    {
        $accounts = DB::table('sellers')->whereIn('id', array_filter([PublicProfile::query()->whereKey($profileId)->value('seller_id'), ProfileMember::query()->where('profile_id', $profileId)->value('seller_id')]))->get(['email', 'phone']);

        return $accounts->isNotEmpty() && array_intersect(self::waysToReach($accounts->all()), self::waysToReach($buyers)) !== [];
    }

    /**
     * @param array<array-key, mixed> $people
     * @return list<string>
     */
    private static function waysToReach(array $people): array
    {
        $ways = [];
        foreach ($people as $person) {
            $figures = preg_replace('/\D/', '', (string) data_get($person, 'phone'));
            $ways[] = strlen($figures) < self::FIGURES_THAT_TELL ? '' : substr($figures, -self::FIGURES_THAT_TELL);
            $ways[] = mb_strtolower(trim((string) data_get($person, 'email')));
        }

        return array_values(array_filter($ways));
    }
}
