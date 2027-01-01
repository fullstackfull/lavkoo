<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Enums\Payments\PaymentMethodKind;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

/** What somebody asked the page of settlements for. What is not understood is left out. */
final readonly class SettlementQuestion
{
    public const STATES = ['waiting', 'differs', 'on_the_way', 'arrived'];

    public function __construct(
        public ?string $market = null,
        public ?int $company = null,
        public ?string $gateway = null,
        public ?int $account = null,
        public ?string $currency = null,
        public ?string $from = null,
        public ?string $until = null,
        public ?string $state = null,
        public ?string $search = null,
        public bool $isOfATest = false,
        public ?string $way = null,
        public ?string $programme = null,
    ) {
    }

    public static function of(Request $request): self
    {
        $word = static fn (string $name, int $most = 100): ?string => is_string($said = $request->query($name)) && trim($said) !== '' ? mb_substr(trim($said), 0, $most) : null;
        $number = static fn (string $name): ?int => ctype_digit((string) $word($name)) ? (int) $word($name) : null;
        $state = $word('state');

        return new self(
            market: $word('market', 10), company: $number('company'), gateway: $word('gateway'), account: $number('account'), currency: $word('currency', 3), from: self::day($word('from')), until: self::day($word('until')),
            state: in_array($state, self::STATES, true) ? $state : null, search: $word('search', 191), isOfATest: $word('of') === 'test', way: PaymentMethodKind::tryFrom((string) $word('way'))?->value, programme: $word('programme', 64),
        );
    }

    private static function day(?string $said): ?string
    {
        try {
            return $said === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $said)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
