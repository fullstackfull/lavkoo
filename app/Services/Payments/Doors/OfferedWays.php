<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\Setting;
use App\Services\Payments\Engine\Data\PaymentContext;
use Illuminate\Support\Collection;

/** What is offered at one place where somebody pays, in the order it is shown. An empty list is an answer: there is no way to pay here. */
final readonly class OfferedWays
{
    /**
     * @param list<WayToPay> $ways
     * @param list<string> $judged the shop's own ways the answer speaks of; one it does not know keeps to the rules it always had
     */
    public function __construct(public PaymentContext $context, public int $version, public array $ways, private array $judged)
    {
    }

    /** @return list<WayToPay> the ones a customer is sent to a provider for */
    public function online(): array
    {
        return array_values(array_filter($this->ways, static fn (WayToPay $way): bool => !WayToPay::isTheShopsOwn($way->key)));
    }

    /** For money that is put into the wallet: nothing but an order is ever paid later. */
    public function withoutPayingLater(): self
    {
        return new self(
            context: $this->context,
            version: $this->version,
            ways: array_values(array_filter($this->ways, static fn (WayToPay $way): bool => $way->kinds !== [PaymentMethodKind::PAY_LATER])),
            judged: $this->judged,
        );
    }

    /** A card is a card whoever takes it: a second gateway that takes nothing but what the first one does is not offered beside it. The first in the order stands. */
    public function eachOnce(): self
    {
        $kept = $taken = [];
        foreach ($this->ways as $way) {
            $isOfCards = $way->takesCardsAlone();
            if ($isOfCards && $taken !== [] && array_udiff($way->kinds, $taken, static fn (PaymentMethodKind $one, PaymentMethodKind $other): int => strcmp($one->value, $other->value)) === []) {
                $kept = $way->isDefault ? array_map(static fn (WayToPay $one): WayToPay => $one->key === $firstOfCards ? $one->asTheDefault() : $one, $kept) : $kept;
                continue;
            }
            if ($isOfCards) {
                $firstOfCards ??= $way->key;
                $taken = [...$taken, ...$way->kinds];
            }
            $kept[] = $way;
        }

        return new self(context: $this->context, version: $this->version, ways: $kept, judged: $this->judged);
    }

    /** @return list<string> the wallets that stand together under one heading; none where there is only one */
    public function wallets(): array
    {
        $wallets = array_column(array_filter($this->ways, static fn (WayToPay $way): bool => $way->isAWallet()), 'key');

        return count($wallets) > 1 ? $wallets : [];
    }

    public function named(string $key): ?WayToPay
    {
        return collect($this->ways)->firstWhere('key', $key);
    }

    public function meaningOf(string $key): ?string
    {
        return $this->named($key)?->meaning();
    }

    public function has(string $key): bool
    {
        return in_array($key, array_column($this->ways, 'key'), true);
    }

    /** @return list<string> every way by its key as it stands on the page; one of the shop's own the answer does not speak of comes after them */
    public function inOrder(): array
    {
        return [...array_column($this->ways, 'key'), ...array_diff(WayToPay::ownWays(), $this->judged)];
    }

    /** Whether a way that is the shop's own may stand here. Its own conditions, a balance or a courier who takes cash, are asked besides. */
    public function allowsOwnWay(string $key): bool
    {
        return $this->has($key) || !in_array($key, $this->judged, true);
    }

    public function chosenAtFirst(): ?string
    {
        foreach ($this->ways as $way) {
            if ($way->isDefault) {
                return $way->key;
            }
        }

        return null;
    }

    /**
     * The same ways as the rows every page of the shop draws. They are made here and never saved, and hold nothing of an account.
     *
     * @return Collection<int, Setting>
     */
    public function rows(): Collection
    {
        return collect($this->online())->map(static fn (WayToPay $way): Setting => new Setting([
            'key_name' => $way->key,
            'mode' => 'live',
            'is_active' => 1,
            'additional_data' => json_encode(['gateway_title' => $way->title, 'gateway_image' => $way->image, 'logo_url' => $way->logo]),
        ]));
    }

    /** What the customer has in front of them, to be sent back with their choice: a payment is not started for a sum they did not see. */
    public function seen(): string
    {
        return self::seal($this->context);
    }

    public static function seal(PaymentContext $context): string
    {
        return implode(':', [$context->market, $context->currency, (string) $context->amount]);
    }
}
