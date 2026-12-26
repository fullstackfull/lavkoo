<?php

namespace App\Services\Markets;

use App\Contracts\Repositories\MarketRepositoryInterface;
use App\Models\Market;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontDecisionRecord;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The one writer of the register: adds a market, changes what may be changed about one, retires it, takes it back, and deletes one that nothing ever named. Each
 * act is written in one transaction with its audit line, by a person and never by a tool.
 *
 * It opens nothing. A market that is added has no lifecycle record, which makes it a draft, and only {@see StorefrontLifecycle} takes it further.
 */
final class MarketRegisterWriter
{
    /** What decides whose money, addresses and customers a row of another table is: it stands once any table names the market. */
    private const FIXED_ONCE_NAMED = ['country', 'path', 'currency', 'decimals'];

    public function __construct(
        private readonly MarketRepositoryInterface $markets,
        private readonly MarketRegister $register,
        private readonly MarketRules $rules,
        private readonly MarketHistory $history,
        private readonly ShippedMarkets $shipped,
        private readonly StorefrontLifecycle $lifecycle,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes
     * @throws InvalidArgumentException with the reason, when the market cannot be added
     */
    public function add(array $attributes, string $by): Market
    {
        $market = new Market($attributes);
        $code = (string) $market->code;

        $this->refuse($this->refusalToWriteAtAll(by: $by) ?? match (true) {
            isset($this->shipped->all()[$code]) => "{$code} is a market the configuration describes: change it, there is nothing to add.",
            $this->markets->ofCode(code: $code) !== null => "{$code} is in the register already" . ($this->markets->ofCode(code: $code)->isRetired() ? ', retired: take it back instead of adding it again.' : '.'),
            MarketRegister::isRetired((string) $market->country) => "{$market->country} is retired: a second shop stands beside a market that is in use.",
            default => $this->refusalOf(market: $market, isShipped: false),
        });

        return $this->write(market: $market, by: $by, action: 'added', before: null);
    }

    /**
     * Changes a market. One the configuration file describes gets its row with its first change.
     *
     * @param array<string, mixed> $changes the attributes that change; the others stay
     * @throws InvalidArgumentException with the reason, when the change cannot be made
     */
    public function change(string $code, array $changes, string $by): Market
    {
        $code = strtoupper(trim($code));
        $this->refuse($this->refusalToWriteAtAll(by: $by));

        return DB::transaction(function () use ($code, $changes, $by): Market {
            $isShipped = isset($this->shipped->all()[$code]);
            $market = $this->markets->heldOfCode(code: $code) ?? ($isShipped ? new Market($this->shipped->rowOf(code: $code)) : null);

            if ($market === null) {
                throw new InvalidArgumentException("{$code} is not a market of this platform.");
            }

            $before = $market->exists ? $this->described($market) : null;
            $this->refuse($market->isRetired() ? "{$code} is retired: take it back before changing it." : null);
            $given = clone $market;
            $market->fill($changes);
            $this->refuse($this->refusalToChange(from: $given, to: $market, isShipped: $isShipped) ?? $this->refusalOf(market: $market, isShipped: $isShipped));

            return $this->write(market: $market, by: $by, action: 'changed', before: $before);
        });
    }

    /**
     * Takes a market out of use and keeps everything it ever was: its orders, balances and invoices go on being read in its currency and under its name, and
     * nobody can reach it or open it again until it is taken back.
     *
     * @throws InvalidArgumentException with the reason, when it cannot be retired
     */
    public function retire(string $code, string $by, string $reason): Market
    {
        $code = strtoupper(trim($code));
        $this->refuse($this->refusalToWriteAtAll(by: $by) ?? $this->refusalOfTheReason($reason) ?? $this->refusalToRetire($code));

        return DB::transaction(function () use ($code, $by, $reason): Market {
            $market = $this->markets->heldOfCode(code: $code) ?? new Market($this->shipped->rowOf(code: $code));
            $this->refuse($market->isRetired() ? "{$code} is retired already." : null);
            $before = $market->exists ? $this->described($market) : null;
            $market->fill(['retired_at' => now(), 'retired_by' => trim($by), 'retired_reason' => trim($reason)]);

            return $this->write(market: $market, by: $by, action: 'retired', before: $before, reason: $reason);
        });
    }

    /**
     * Takes a retired market back, in whatever state its lifecycle was left. It opens nothing.
     *
     * @throws InvalidArgumentException with the reason, when it cannot be taken back
     */
    public function restore(string $code, string $by, string $reason): Market
    {
        $code = strtoupper(trim($code));
        $this->refuse($this->refusalToWriteAtAll(by: $by) ?? $this->refusalOfTheReason($reason));

        return DB::transaction(function () use ($code, $by, $reason): Market {
            $market = $this->markets->heldOfCode(code: $code);

            if ($market === null || !$market->isRetired()) {
                throw new InvalidArgumentException("{$code} is not a retired market.");
            }

            $before = $this->described($market);
            $market->fill(['retired_at' => null, 'retired_by' => null, 'retired_reason' => null]);

            return $this->write(market: $market, by: $by, action: 'restored', before: $before, reason: $reason);
        });
    }

    /**
     * Deletes a market nothing ever named: one that was added by mistake. Its audit lines stay.
     *
     * @throws InvalidArgumentException naming the tables that name it
     */
    public function delete(string $code, string $by, string $reason): void
    {
        $code = strtoupper(trim($code));
        $this->refuse($this->refusalToWriteAtAll(by: $by) ?? $this->refusalOfTheReason($reason));

        DB::transaction(function () use ($code, $by, $reason): void {
            $market = $this->markets->heldOfCode(code: $code);
            $named = $this->history->of(code: $code);

            $this->refuse(match (true) {
                isset($this->shipped->all()[$code]) => "{$code} is a market the configuration describes: it is retired and never deleted.",
                $market === null => "{$code} is not a market of the register.",
                $named !== [] => "{$code} is named by " . implode(', ', array_keys($named)) . ': it is retired and not deleted, so that what names it can still be read.',
                default => null,
            });

            $this->markets->delete(market: $market);
            $this->trace(action: 'deleted', code: $code, before: $this->described($market), after: null, by: $by, reason: $reason);
        });

        $this->register->applyToConfig();
    }

    /** Writes the row of a market the configuration describes, as the configuration describes it. The row that is there is left alone. */
    public function import(string $code, string $by): Market
    {
        $this->refuse($this->refusalToWriteAtAll(by: $by));

        return $this->markets->ofCode(code: $code)
            ?? $this->write(market: new Market($this->shipped->rowOf(code: $code)), by: $by, action: 'imported', before: null);
    }

    /** @param array<string, mixed>|null $before */
    private function write(Market $market, string $by, string $action, ?array $before, ?string $reason = null): Market
    {
        $market->updated_by = trim($by);
        $market->created_by ??= trim($by);

        DB::transaction(function () use ($market, $by, $action, $before, $reason): void {
            $this->markets->save(market: $market);
            $this->trace(action: $action, code: (string) $market->code, before: $before, after: $this->described($market), by: $by, reason: $reason);
        });

        $this->register->applyToConfig();

        return $market;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function trace(string $action, string $code, ?array $before, ?array $after, string $by, ?string $reason): void
    {
        $this->audit->recordOrFail(
            action: MarketHistory::ACTIONS_OF_THE_REGISTER . $action,
            subject: ['type' => 'storefront', 'id' => $code],
            before: $before,
            after: $after,
            context: array_filter(['by' => trim($by), 'reason' => $reason === null ? null : trim($reason)]),
            country: $code,
        );
    }

    /** @return array<string, mixed> */
    private function described(Market $market): array
    {
        return collect($market->attributesToArray())->except(['id', 'created_at', 'updated_at'])->all();
    }

    private function refusalToChange(Market $from, Market $to, bool $isShipped): ?string
    {
        $changed = array_values(array_filter(
            ['code', ...self::FIXED_ONCE_NAMED],
            static fn (string $field): bool => $from->{$field} !== $to->{$field},
        ));

        foreach (['country_code', 'national_length', 'trunk_zero'] as $part) {
            if ($from->phone !== null && ($from->phone[$part] ?? null) !== ($to->phone[$part] ?? null)) {
                $changed[] = "phone.{$part}";
            }
        }

        return match (true) {
            $changed === [] => null,
            $isShipped => "{$from->code} is described by the configuration, and its " . implode(', ', $changed) . ' cannot be changed here.',
            in_array('code', $changed, true) => 'The code of a market is never changed: every record that belongs to it carries it.',
            $this->history->has(code: (string) $from->code) => "{$from->code} is named by records already, so its " . implode(', ', $changed) . ' cannot be changed any more: what was sold there would change its currency, its address or its customers.',
            default => null,
        };
    }

    private function refusalOf(Market $market, bool $isShipped): ?string
    {
        $others = static fn (array $entries): array => array_diff_key($entries, [$market->code => true]);
        $refusal = $this->rules->refusalToWrite(
            market: $market,
            isShipped: $isShipped,
            storefronts: $others((array) config('gcc.storefronts.countries')),
            decimals: $this->decimalsOfTheOthers(market: $market),
            phones: $others((array) config('gcc.storefronts.phone')),
        );

        return $refusal === null || str_ends_with($refusal, '.') ? $refusal : "{$market->code} cannot be written: {$refusal}.";
    }

    /** What the other markets say of the decimals: a count that only this market's own row named is this row's to change. @return array<string, int> */
    private function decimalsOfTheOthers(Market $market): array
    {
        $named = $this->register->withoutTheRegister(static fn (): array => (array) config('gcc.storefronts.currency.decimals'));

        foreach ($this->markets->all() as $other) {
            if ($other->code !== $market->code) {
                $named += [$other->currency => $other->decimals];
            }
        }

        return $named;
    }

    private function refusalToRetire(string $code): ?string
    {
        $resolver = StorefrontResolver::fromConfig();
        $shopsBesideIt = array_filter(
            $resolver->configuredCountries(),
            static fn (string $other): bool => $other !== $code && $resolver->countryOf($other) === $code && !MarketRegister::isRetired($other),
        );

        return match (true) {
            !in_array($code, $resolver->configuredCountries(), true) => "{$code} is not a market of this platform.",
            $code === $resolver->defaultCountry() => "{$code} is the market the platform started in: every record that names no market is its own, so it is never retired.",
            $code === $resolver->landingStorefront() => "{$code} is the storefront visitors are served first: make another one the default before retiring it.",
            ($this->shipped->all()[$code]['active'] ?? false) === true => "{$code} is opened by the configuration of this installation: close it there first.",
            $this->lifecycle->isOpenForSale($code) => "{$code} is selling: pause it before retiring it.",
            $shopsBesideIt !== [] => implode(', ', $shopsBesideIt) . " stands in {$code}: retire it first.",
            default => null,
        };
    }

    private function refusalToWriteAtAll(string $by): ?string
    {
        $person = trim($by);

        return match (true) {
            !MarketRegister::isEnabled() => 'The register of markets is switched off (GCC_DYNAMIC_MARKETS), so nothing would read what is written.',
            !$this->markets->tableExists() => 'The markets table is not there yet: run the migrations first.',
            $person === '' || mb_strlen($person) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => 'Say who makes the change, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.',
            StorefrontDecisionRecord::namesATool($person) => 'A change of the register is made by a person with the authority, not by a tool or an assistant.',
            default => null,
        };
    }

    private function refusalOfTheReason(string $reason): ?string
    {
        $why = trim($reason);

        return $why === '' || mb_strlen($why) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH
            ? 'Say why, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.'
            : null;
    }

    private function refuse(?string $refusal): void
    {
        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }
    }
}
