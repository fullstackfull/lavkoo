<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Contracts\KnowsItsNumbers;
use App\Services\Payments\Engine\Contracts\MakesPaymentLinks;
use App\Services\Payments\Engine\Contracts\SaysWhatItCanOpen;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use DateTimeInterface;

/** The invented connector whose accounts hold a number for each way, and which makes links. */
final class FakeConnectorWithNumbers extends FakeConnectorOfManyWays implements KnowsItsNumbers, MakesPaymentLinks, SaysWhatItCanOpen
{
    public const NO_NUMBER = 'digital_payment';

    /** @var array{list<string>, list<string>} what it was last asked about, open and closed */
    public array $asked = [[], []];

    /** @var array<string, list<ChosenWay>> by currency */
    public array $numbers = [];

    public function ways(AccountInUse $account, string $currency): array
    {
        return $this->numbers[$currency] ?? [];
    }

    public function link(AccountInUse $account, Attempt $attempt, DateTimeInterface $endsAt, string $notifyAt): ProviderAnswer
    {
        $this->provider->answer('link');
        $this->shows = new ShownToPay(as: ShownToPay::LINK, text: 'https://fake.test/link', endsAt: $endsAt->format(DATE_ATOM));

        return $this->start(account: $account, attempt: $attempt, returnTo: '', notifyAt: $notifyAt);
    }

    public function whyNotOpen(AccountInUse $account, string $currency, array $open, array $closed = []): array
    {
        $this->asked = [array_map(static fn (ChosenWay $one): string => $one->name(), $open), array_map(static fn (ChosenWay $one): string => $one->name(), $closed)];
        $numbers = array_column(array_map(static fn (ChosenWay $one): array => [$one->name(), $one->integration], $this->ways(account: $account, currency: $currency)), 1, 0);
        $reasons = [];
        foreach ($open as $way) {
            $number = $numbers[$way->name()] ?? null;
            if ($way->kind !== PaymentMethodKind::HOSTED_PAGE && ($number === null || !in_array($way->integration, [null, $number], true))) {
                $reasons[$way->name()] = self::NO_NUMBER;
            }
        }

        return $reasons;
    }
}
