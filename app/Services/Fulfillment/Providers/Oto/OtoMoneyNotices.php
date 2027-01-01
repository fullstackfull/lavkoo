<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoNotification;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\NotDone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * A message of OTO about money says only that there is something to read: its signature does not cover the amount. So its lists are read, once for all the
 * messages that wait, and the messages are done with when that reading came to its end.
 */
class OtoMoneyNotices
{
    public const WAITS = 'for_the_money';
    public const READ = 'money_read';

    /** OTO's lists are read for three months at most, like on the page of the money. */
    private const MOST_DAYS = 92;

    /** Many messages come together, and one that could not be answered is not asked again at once. */
    private const REST_MINUTES = 15;

    public function __construct(private readonly CarrierDesks $desks, private readonly MoneyOfACarrier $money)
    {
    }

    /** @return Builder<OtoNotification> */
    public static function waiting(): Builder
    {
        return OtoNotification::query()->where('kind', 'walletTransaction')->where('outcome', self::WAITS)->where('happened_at', '>=', now()->subDays(self::MOST_DAYS));
    }

    /** @return int how many messages were answered */
    public function work(): int
    {
        return CarrierDesks::isReady() ? self::waiting()->distinct()->pluck('oto_account_id')->sum(fn (mixed $account): int => $this->readFor((int) $account)) : 0;
    }

    private function readFor(int $account): int
    {
        if (!$this->desks->isOn(OtoAccounts::CODE, (string) $account, 'reads_money') || !Cache::add('oto_money_notices_' . $account, true, now()->addMinutes(self::REST_MINUTES))) {
            return 0;
        }
        $waiting = self::waiting()->where('oto_account_id', $account)->get(['id', 'happened_at']);
        try {
            // The day before too: OTO writes no zone beside its days.
            $this->money->read(provider: OtoAccounts::CODE, accountKey: (string) $account, from: $waiting->min('happened_at')->copy()->subDay(), until: now()->addDay());
        } catch (NotDone|DeskDidNotAnswer) {
            return 0;
        }

        return OtoNotification::whereIn('id', $waiting->pluck('id'))->where('outcome', self::WAITS)->update(['outcome' => self::READ]);
    }
}
