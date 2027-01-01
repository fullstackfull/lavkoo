<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Contracts\TellsAboutAGateway;
use App\Services\Payments\Panel\Data\GatewayNews;

/** Puts together what the other parts know of a gateway. */
final class NewsOfTheGateways
{
    public const TAG = 'payments.panel.news';

    /** @param iterable<TellsAboutAGateway> $tellers */
    public function __construct(private readonly iterable $tellers)
    {
    }

    /** @param list<string>|null $markets the markets the reader may see, null for all of them */
    public function of(string $gateway, ?array $markets): GatewayNews
    {
        $news = new GatewayNews();
        foreach ($this->tellers as $teller) {
            $news = $news->filledWith(other: $teller->newsOf(gateway: $gateway, markets: $markets));
        }

        return $news;
    }
}
