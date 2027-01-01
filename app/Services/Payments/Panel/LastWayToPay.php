<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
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
        $asked = [];
        foreach ($this->markets->all() as $market) {
            foreach ($among === null || in_array($market->key, $among, true) ? PaymentChannel::cases() : [] as $channel) {
                $asked[] = new PaymentContext(market: $market->key, company: $market->companyId, currency: $market->currency, amount: null, channel: $channel);
            }
        }

        $empty = $this->withoutAWay(content: $after, contexts: $asked);
        $wereEmpty = $empty === [] ? [] : $this->withoutAWay(content: $before, contexts: $empty);

        return array_values(array_map(
            static fn (PaymentContext $context): array => ['market' => $context->market, 'channel' => $context->channel->value],
            array_filter($empty, static fn (PaymentContext $context): bool => !in_array($context, $wereEmpty, true)),
        ));
    }

    /** @param list<PaymentContext> $contexts @return list<PaymentContext> those a customer could not pay in */
    private function withoutAWay(SettingsContent $content, array $contexts): array
    {
        $decisions = $this->settings->decideEach(content: $content, contexts: $contexts);

        return array_values(array_filter($contexts, static fn (int $place): bool => $decisions[$place]->offers === [], ARRAY_FILTER_USE_KEY));
    }
}
