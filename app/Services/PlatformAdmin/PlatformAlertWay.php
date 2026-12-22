<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertCondition;
use App\Enums\PlatformAdmin\AlertEntity;
use JsonSerializable;

/**
 * One place an alert leads to: the list that holds what it counted, under the condition it was raised for, or the market when there is no such list.
 *
 * The link is a request of this API written the way it is asked for (`products?market=KW&condition=oversold`), so whoever follows it is asked for
 * the grant, the market and the list's own capability again, and reads the same rows the alert counted. It says a kind and never an id: an id is
 * given by `alerts/{id}`, to a grant that holds the capability of that entity.
 */
final readonly class PlatformAlertWay implements JsonSerializable
{
    public function __construct(public AlertEntity $kind, public string $market, public ?AlertCondition $condition = null)
    {
    }

    /** The whole of what the alert counted of this kind, or one entity of it. */
    public function link(?int $id = null): string
    {
        $list = $this->kind->list();

        if ($list === null) {
            return "markets/{$this->market}";
        }

        return $list . '?' . http_build_query(['market' => $this->market] + array_filter(['condition' => $this->condition?->value, 'id' => $id]));
    }

    /** @return array{kind: string, id: ?int, market: string, link: string} one entity behind the alert; the market itself has no id of its own */
    public function entity(?int $id): array
    {
        return ['kind' => $this->kind->value, 'id' => $id, 'market' => $this->market, 'link' => $this->link(id: $id)];
    }

    /** @return array{kind: string, link: string} */
    public function jsonSerialize(): array
    {
        return ['kind' => $this->kind->value, 'link' => $this->link()];
    }
}
