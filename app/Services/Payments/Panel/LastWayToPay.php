<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\Data\SettingsContent;

/** Where a change would leave a customer with no way to pay at all, although there is one today. It asks the engine and no provider. */
final class LastWayToPay
{
    public function __construct(private readonly PaymentSettings $settings, private readonly MarketsOfTheShop $markets)
    {
    }

    /**
     * @param list<string>|null $among the markets a change is felt in, null for every one
     * @return list<array{market: string, channel: string}>
     */
    public function takenAwayBy(SettingsContent $before, SettingsContent $after, ?array $among = null): array
    {
        $gone = [];
        foreach ($this->markets->all() as $market) {
            if ($among !== null && !in_array($market->key, $among, true)) {
                continue;
            }
            foreach (PaymentChannel::cases() as $channel) {
                if ($this->offersOf(content: $after, market: $market, channel: $channel) === 0 && $this->offersOf(content: $before, market: $market, channel: $channel) > 0) {
                    $gone[] = ['market' => $market->key, 'channel' => $channel->value];
                }
            }
        }

        return $gone;
    }

    private function offersOf(SettingsContent $content, MarketCard $market, PaymentChannel $channel): int
    {
        return count($this->settings->decideWith(content: $content, context: new PaymentContext(
            market: $market->key,
            company: $market->companyId,
            currency: $market->currency,
            amount: null,
            channel: $channel,
        ))->offers);
    }
}
