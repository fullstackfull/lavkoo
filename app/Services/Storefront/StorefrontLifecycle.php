<?php

namespace App\Services\Storefront;

use App\Services\BusinessSettingService;
use App\Services\Markets\MarketRegister;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * I2-11 to I2-17: the state a storefront is in, kept for each country in the database. A storefront nobody has prepared is a draft. It becomes ready when its prerequisites
 * are met and a person says so (StorefrontPreflight: the texts, their independent review, the currency, the tax decision), and active when a person approves it, and only
 * an active storefront sells. An active storefront can be paused by a person in one of three modes: browse only (it is shown and cannot sell), maintenance (the apps are told,
 * and the requests that browse it are refused), or redirect (its customers are sent to the default storefront). Every change is written with its audit line, who, from, to and why,
 * in the same transaction, so a change whose trace cannot be written is not made.
 *
 * The storefront the platform started with has always been selling, so it is active without a record and needs none, whichever storefront visitors are served first. The one
 * they are served first, which an administrator moves ({@see StorefrontDefault}), can only be paused browse-only, because a maintenance or a redirect of
 * the storefront everybody falls back to would strand its own visitors. This records what a person tells it and checks what it can: it approves nothing by itself, and a tool or
 * an assistant is refused as the person. Nothing reads any of it while storefronts are off (GCC_STOREFRONTS_ENABLED).
 *
 * The record also remembers the periods in which the storefront did not sell ({@see self::stopsOf()}). `changed_at` alone cannot say since when
 * a storefront is stopped: a paused one that is paused in another mode has a later `changed_at` and the same stop, and one that was resumed
 * and paused again has had two.
 */
final class StorefrontLifecycle
{
    public const DRAFT = 'draft';

    public const READY = 'ready';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const BROWSE_ONLY = 'browse_only';

    public const MAINTENANCE = 'maintenance';

    public const REDIRECT = 'redirect';

    /** @var list<string> */
    public const MODES = [self::BROWSE_ONLY, self::MAINTENANCE, self::REDIRECT];

    public const MAXIMUM_MESSAGE_LENGTH = 500;

    private const SETTING_PREFIX = 'storefront_lifecycle_';

    /** How many stops a record remembers one by one. Beyond that the two oldest are joined, so what is forgotten is the time between them. */
    private const STOPS_REMEMBERED = 20;

    /** The states a record can hold: a storefront with no record is a draft, or active when it is the default one. */
    private const RECORDED_STATES = [self::READY, self::ACTIVE, self::PAUSED];

    private ?bool $settingsTableExists = null;

    public function __construct(
        private readonly StorefrontPreflight $preflight,
        private readonly StorefrontDecisionRecord $decisions,
    ) {
    }

    /** The name of the business setting that holds the state of one storefront. */
    public static function settingName(string $country): string
    {
        return self::SETTING_PREFIX . strtolower(trim($country));
    }

    /** Whether the storefront is allowed to sell as far as its lifecycle goes: it is active. */
    public function isOpenForSale(string $country): bool
    {
        return $this->statusOf($country)['state'] === self::ACTIVE;
    }

    /** The mode a paused storefront is stopped in, or null when it is not paused. */
    public function stopModeOf(string $country): ?string
    {
        return $this->statusOf($country)['mode'];
    }

    /** What the customers of a paused storefront are told, or null when it is not paused or no message was given. */
    public function customerMessageOf(string $country): ?string
    {
        return $this->statusOf($country)['message'];
    }

    /**
     * @return array{state: string, mode: ?string, reason: ?string, message: ?string, until: ?string, changed_by: ?string, reference: ?string, changed_at: ?string, implicit: bool}
     */
    /**
     * Which markets are paused, for the apps (K-V4).
     *
     * The platform has had ONE maintenance switch since it had one market, and that is what both apps are still told: `maintenance_mode`
     * with no country in it. With six markets a seller whose market is paused and a seller whose market is selling are told the same thing,
     * and a seller who works in both cannot tell which of them stopped -- the maintenance screen of the seller app has no market in it at
     * all. This is the per-market answer BESIDE that one and not instead of it: the global block is unchanged, so an app build that reads
     * only it behaves exactly as before.
     *
     * Keyed by country, and every paused market at once, because `/api/v1/config` deliberately resolves NO storefront
     * (`ResolveStorefrontMiddlewareTest` pins that: the config answer must not depend on which market asked for it, so that it stays one
     * cacheable answer). An app knows which market it is working in and reads its own entry; a seller who works in two can be told about
     * both without asking twice.
     *
     * Absent entirely while storefronts are off, like `StorefrontCurrency::apiMoney()`, and a market that is selling is simply not in the
     * map: a key that is there and empty would have an app draw a pause with no reason in it.
     *
     * Five fields per market and no more. `reason`, `changed_by` and `reference` are the operator's own record of WHY a market was stopped
     * and who stopped it -- the minutes of a meeting, a person's name -- and an app has no business holding any of it. `message` is the text
     * written for the people who will read it.
     *
     * @return array{storefront_pause?: array<string, array{country: string, state: string, mode: string|null, message: string|null, until: string|null}>}
     */
    public function apiPause(): array
    {
        $resolver = StorefrontResolver::fromConfig();

        if (!$resolver->isEnabled()) {
            return [];
        }

        $paused = [];

        foreach ($resolver->configuredCountries() as $country) {
            $code = $this->codeOf((string) $country);
            $status = $this->statusOf($code);

            if (($status['state'] ?? null) !== self::PAUSED || MarketRegister::isRetired($code)) {
                continue;
            }

            $paused[$code] = [
                'country' => $code,
                'state' => (string) $status['state'],
                'mode' => $status['mode'] ?? null,
                'message' => $status['message'] ?? null,
                'until' => $status['until'] ?? null,
            ];
        }

        return $paused === [] ? [] : ['storefront_pause' => $paused];
    }

    public function statusOf(string $country): array
    {
        $code = $this->codeOf($country);
        $record = $this->settingsTableExists() ? $this->decisions->of(setting: self::settingName($code)) : null;
        $state = is_array($record) ? ($record['state'] ?? null) : null;

        if (!in_array($state, self::RECORDED_STATES, true)) {
            return $this->status(state: $this->isWhereThePlatformStarted($code) ? self::ACTIVE : self::DRAFT);
        }

        $isPaused = $state === self::PAUSED;

        return [
            'state' => $state,
            'mode' => $isPaused ? $this->modeOf($record['mode'] ?? null) : null,
            'reason' => $this->textOf($record['reason'] ?? null),
            'message' => $isPaused ? $this->textOf($record['message'] ?? null) : null,
            'until' => $isPaused ? $this->textOf($record['until'] ?? null) : null,
            'changed_by' => $this->textOf($record['changed_by'] ?? null),
            'reference' => $this->textOf($record['reference'] ?? null),
            'changed_at' => $this->textOf($record['changed_at'] ?? null),
            'implicit' => false,
        ];
    }

    /**
     * The periods in which this storefront did not sell, oldest first: what tells an order a buyer placed while the storefront was stopped from
     * one placed before it (I2-09, {@see \App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop}).
     *
     * A period without `from` began at a time nobody recorded, and one without `to` is still going on. What is not known is never read as "it was
     * selling": a storefront that was never opened has one stop without a beginning, and so has one whose record was written before it remembered
     * any, up to the moment it was last opened.
     *
     * @return list<array{from: ?string, to: ?string}>
     */
    public function stopsOf(string $country): array
    {
        $code = $this->codeOf($country);
        $status = $this->statusOf($code);

        if ($status['implicit']) {
            return $status['state'] === self::ACTIVE ? [] : [['from' => null, 'to' => null]];
        }

        $remembered = $this->decisions->of(setting: self::settingName($code))['stops'] ?? null;

        if (!is_array($remembered)) {
            return [['from' => null, 'to' => $status['state'] === self::ACTIVE ? $this->momentOf($status['changed_at']) : null]];
        }

        return array_map(
            fn (mixed $stop): array => ['from' => $this->momentOf($stop['from'] ?? null), 'to' => $this->momentOf($stop['to'] ?? null)],
            array_values($remembered),
        );
    }

    /**
     * A draft becomes ready: its prerequisites are met and a person says so.
     *
     * @return array<string, mixed> the record that was written
     * @throws InvalidArgumentException with the reason, when the change cannot be made
     */
    public function markReady(string $country, string $by, string $reason): array
    {
        $code = $this->codeOf($country);
        $this->refuse($this->refusalOfAnUnknownStorefront($code));
        $from = $this->statusOf($code)['state'];

        $this->refuse(match (true) {
            $this->isWhereThePlatformStarted($code) => "{$code} is the storefront the platform started with: it is active already, so there is nothing to prepare.",
            $from !== self::DRAFT => "{$code} is {$from}: only a draft storefront can be marked ready.",
            default => $this->refusalOfAnUnsafePlatform() ?? $this->refusalOfThePerson(code: $code, by: $by, reason: $reason) ?? $this->refusalOfThePreflight($code),
        });

        return $this->change(code: $code, from: $from, state: self::READY, by: $by, reason: $reason, action: 'storefront.lifecycle.ready');
    }

    /**
     * A ready storefront becomes active: a person approves it and says where the approval is written. The prerequisites are asked again, because they can change after it was marked ready.
     *
     * @return array<string, mixed> the record that was written
     * @throws InvalidArgumentException with the reason, when the change cannot be made
     */
    public function activate(string $country, string $by, string $reference, string $reason): array
    {
        $code = $this->codeOf($country);
        $this->refuse($this->refusalOfAnUnknownStorefront($code));
        $from = $this->statusOf($code)['state'];

        $this->refuse(match (true) {
            $this->isWhereThePlatformStarted($code) => "{$code} is the storefront the platform started with: it is active already.",
            $from !== self::READY => "{$code} is {$from}: only a ready storefront can be activated" . ($from === self::PAUSED ? ' (resume a paused one).' : ' (mark it ready first).'),
            default => $this->refusalOfAnUnsafePlatform() ?? $this->refusalOfThePerson(code: $code, by: $by, reason: $reason) ?? $this->refusalOfTheReference($reference) ?? $this->refusalOfThePreflight($code),
        });

        return $this->change(code: $code, from: $from, state: self::ACTIVE, by: $by, reason: $reason, action: 'storefront.lifecycle.activated', reference: trim($reference));
    }

    /**
     * An active storefront is paused in a mode, or a paused one is paused in another.
     *
     * @return array<string, mixed> the record that was written
     * @throws InvalidArgumentException with the reason, when the change cannot be made
     */
    public function pause(string $country, string $mode, string $by, string $reason, ?string $message = null, ?string $until = null): array
    {
        $code = $this->codeOf($country);
        $this->refuse($this->refusalOfAnUnknownStorefront($code));
        $from = $this->statusOf($code)['state'];
        $message = $message === null || trim($message) === '' ? null : trim($message);
        $until = $until === null || trim($until) === '' ? null : trim($until);

        $this->refuse(match (true) {
            !in_array($from, [self::ACTIVE, self::PAUSED], true) => "{$code} is {$from}: only an active storefront can be paused.",
            !in_array($mode, self::MODES, true) => 'Choose a stop mode: ' . implode(', ', self::MODES) . '.',
            $code === StorefrontResolver::fromConfig()->landingStorefront() && $mode !== self::BROWSE_ONLY => "{$code} is the default storefront: stopping it in {$mode} mode would strand its own visitors, so only " . self::BROWSE_ONLY . ' is allowed.',
            $message !== null && mb_strlen($message) > self::MAXIMUM_MESSAGE_LENGTH => 'The message for the customers is at most ' . self::MAXIMUM_MESSAGE_LENGTH . ' characters.',
            $until !== null && !$this->isAFutureMoment($until) => 'Give the end of the stop as YYYY-MM-DD HH:MM (UTC), in the future.',
            default => $this->refusalOfThePerson(code: $code, by: $by, reason: $reason),
        });

        return $this->change(code: $code, from: $from, state: self::PAUSED, by: $by, reason: $reason, action: 'storefront.lifecycle.paused', mode: $mode, message: $message, until: $until);
    }

    /**
     * A paused storefront sells again. Its prerequisites are asked again, because a decision can have been withdrawn while it was paused.
     *
     * @return array<string, mixed> the record that was written
     * @throws InvalidArgumentException with the reason, when the change cannot be made
     */
    public function resume(string $country, string $by, string $reason): array
    {
        $code = $this->codeOf($country);
        $this->refuse($this->refusalOfAnUnknownStorefront($code));
        $from = $this->statusOf($code)['state'];

        $this->refuse(match (true) {
            $from !== self::PAUSED => "{$code} is {$from}: only a paused storefront can be resumed.",
            default => $this->refusalOfAnUnsafePlatform()
                ?? $this->refusalOfThePerson(code: $code, by: $by, reason: $reason)
                ?? ($this->isWhereThePlatformStarted($code) ? null : $this->refusalOfThePreflight($code)),
        });

        return $this->change(code: $code, from: $from, state: self::ACTIVE, by: $by, reason: $reason, action: 'storefront.lifecycle.resumed');
    }

    /**
     * @return array<string, mixed>
     */
    private function change(string $code, string $from, string $state, string $by, string $reason, string $action, ?string $reference = null, ?string $mode = null, ?string $message = null, ?string $until = null): array
    {
        $wasInMaintenance = $this->statusOf($code)['mode'] === self::MAINTENANCE;
        $now = CarbonImmutable::now()->toIso8601String();

        $record = [
            'state' => $state,
            'mode' => $mode,
            'reason' => trim($reason),
            'message' => $message,
            'until' => $until,
            'changed_by' => trim($by),
            'reference' => $reference ?? $this->statusOf($code)['reference'],
            'changed_at' => $now,
            'stops' => $this->stopsAfter(code: $code, state: $state, now: $now),
        ];

        $this->decisions->write(
            setting: self::settingName($code),
            record: $record,
            action: $action,
            country: $code,
            context: ['from' => $from, 'to' => $state, 'mode' => $mode, 'reason' => $record['reason'], 'by' => $record['changed_by'], 'reference' => $record['reference']],
        );

        app(MarketsAnOperatorHasOpened::class)->forget();

        $this->tellThisMarketItsMaintenanceBeganOrEnded(code: $code, wasInMaintenance: $wasInMaintenance, isInMaintenance: $mode === self::MAINTENANCE);

        return $record;
    }

    /**
     * The stops of a storefront once it is put into this state: opening it ends the stop that was going on, and pausing it begins one unless one is
     * going on already, because another mode of the same pause is the same stop. A storefront whose prerequisites had lapsed before it was paused
     * had stopped selling at a time nobody recorded.
     *
     * @return list<array{from: ?string, to: ?string}>
     */
    private function stopsAfter(string $code, string $state, string $now): array
    {
        $stops = $this->stopsOf($code);
        $last = array_key_last($stops);
        $isGoingOn = $last !== null && $stops[$last]['to'] === null;

        if ($state === self::ACTIVE && $isGoingOn) {
            $stops[$last]['to'] = $now;
        }

        if ($state === self::PAUSED && !$isGoingOn) {
            $wasSelling = $this->preflight->isMet(country: $code, currencyCode: StorefrontResolver::fromConfig()->currencyOf($code));
            $stops[] = ['from' => $wasSelling ? $now : null, 'to' => null];
        }

        if (count($stops) > self::STOPS_REMEMBERED) {
            $oldest = array_shift($stops);
            $stops[0]['from'] = $oldest['from'];
        }

        return $stops;
    }

    /**
     * Tells THIS market -- its sellers AND its customers -- that its maintenance has begun or ended (K-11, K-V4).
     *
     * A maintenance of one market is not news for the others: the platform-wide topics would tell every seller of every market to stop
     * working and every customer of every market that the shop is closed, and somebody who deals with the paused market as well as another
     * would be told the same thing whichever market they were looking at. So the message goes to that market's own topics, and only on the
     * EDGE -- when maintenance begins and when it ends. Every other lifecycle change writes its record and sends nothing, which is what they
     * did before this existed.
     *
     * **BOTH AUDIENCES, because a market in maintenance is not a sellers-only fact.** Until 2026-12-04 only the sellers were told: a Kuwaiti
     * seller got a maintenance notice on `maintenance_mode_start_vendor_KW` while a Kuwaiti customer got nothing, and the customer topic this
     * platform builds -- `maintenance_mode_start_user_app_KW` -- had no publisher at all. The platform-wide customer topic that the customer
     * app has always subscribed to at start-up, `maintenance_mode_start_user_app`, is NOT replaced and not removed: it still carries what is
     * true of the whole platform, so a customer build older than the market topics is not cut off.
     *
     * Pausing a market that is already in maintenance into another stop mode ENDS the maintenance, and is told as such to both audiences: a
     * seller whose app is showing a maintenance screen has to be let back in even though the market is still stopped, and so does a
     * customer whose shop is showing one.
     *
     * Each topic is told inside its own try, so a push that fails for one audience still reaches the other. It is best effort and last,
     * after the decision is written: a push that cannot be sent must never undo a lifecycle change a person made. While storefronts are off
     * there are no market topics at all and nothing is sent.
     */
    private function tellThisMarketItsMaintenanceBeganOrEnded(string $code, bool $wasInMaintenance, bool $isInMaintenance): void
    {
        if ($wasInMaintenance === $isInMaintenance) {
            return;
        }

        $status = $isInMaintenance ? 'on' : 'off';

        $topics = [
            StorefrontPushTopics::sellerMaintenance(country: $code),
            StorefrontPushTopics::customerMaintenance(country: $code),
        ];

        foreach (array_filter($topics) as $topic) {
            try {
                app(BusinessSettingService::class)->sendMaintenanceModeNotification(status: $status, topic: $topic);
            } catch (Throwable $thePushCouldNotBeSent) {
                report($thePushCouldNotBeSent);
            }
        }
    }

    private function refusalOfThePerson(string $code, string $by, string $reason): ?string
    {
        $by = trim($by);
        $reason = trim($reason);

        return match (true) {
            $by === '' || mb_strlen($by) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => 'Say who makes the change: the name of the person with the authority, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.',
            StorefrontDecisionRecord::namesATool($by) => 'A change is made by a person with the authority, not by a tool or an assistant.',
            $reason === '' || mb_strlen($reason) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => 'Say why, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.',
            !Schema::hasTable('business_settings') => 'There is no business_settings table.',
            default => null,
        };
    }

    private function refusalOfAnUnknownStorefront(string $code): ?string
    {
        return match (true) {
            !in_array($code, StorefrontResolver::fromConfig()->configuredCountries(), true) => "{$code} is not a configured storefront.",
            MarketRegister::isRetired($code) => "{$code} is a retired market: take it back in the register before anything else is decided about it.",
            default => null,
        };
    }

    private function refusalOfTheReference(string $reference): ?string
    {
        $reference = trim($reference);

        return $reference === '' || mb_strlen($reference) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH
            ? 'Say where the approval is written down: the decision, the ticket or the minutes, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.'
            : null;
    }

    private function refusalOfThePreflight(string $code): ?string
    {
        $unmet = $this->preflight->unmet(country: $code, currencyCode: StorefrontResolver::fromConfig()->currencyOf($code));

        return $unmet === [] ? null : "{$code} does not meet what it needs to sell: " . implode(', ', $unmet) . ". The state of a storefront shows each one: php artisan gcc:storefront:state {$code}.";
    }

    /**
     * The refusal of a change that would OPEN a market while the platform is in the one state it must not be operated in: the storefronts
     * switch off while another market already holds rows (A1-02, and the owner's decision of 2026-11-24 in docs/gcc/DECISIONS.md).
     *
     * Every change that puts a market into a state where it SELLS asks it: `markReady`, `activate` and `resume`. Resume was left out at
     * first, on the reasoning that pausing and resuming are both "the way out" -- they are not. Pausing is the way out; resuming is the
     * way back in, and a market resumed in that state serves its rows as the default storefront's just as surely as one activated in it.
     *
     * `pause` never asks, and that is deliberate: closing a market is the way out of the state, and a guard that blocked the way out would
     * be worse than the state. Reading `status` is not a change and is never refused either, so an operator can always see where they are.
     */
    private function refusalOfAnUnsafePlatform(): ?string
    {
        return app(LegacyModeSafety::class)->refusalOfAnActionThatOpensAMarket();
    }

    private function refuse(?string $refusal): void
    {
        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }
    }

    /** The one market that is open without a record, because it was open before there were records. Which market visitors are served first does not change it. */
    private function isWhereThePlatformStarted(string $code): bool
    {
        return $code === StorefrontResolver::fromConfig()->defaultCountry();
    }

    private function codeOf(string $country): string
    {
        return strtoupper(trim($country));
    }

    private function isAFutureMoment(string $text): bool
    {
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $text, new DateTimeZone('UTC'));

        return $moment !== false && $moment->format('Y-m-d H:i') === $text && $moment > CarbonImmutable::now('UTC');
    }

    /** A paused record that names no known mode is stopped the safe way: browse only still serves what a customer already has. */
    private function modeOf(mixed $mode): string
    {
        return in_array($mode, self::MODES, true) ? $mode : self::BROWSE_ONLY;
    }

    private function settingsTableExists(): bool
    {
        return $this->settingsTableExists ??= Schema::hasTable('business_settings');
    }

    /** @return array{state: string, mode: null, reason: null, message: null, until: null, changed_by: null, reference: null, changed_at: null, implicit: true} */
    private function status(string $state): array
    {
        return ['state' => $state, 'mode' => null, 'reason' => null, 'message' => null, 'until' => null, 'changed_by' => null, 'reference' => null, 'changed_at' => null, 'implicit' => true];
    }

    private function textOf(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** A recorded moment, or null when what is stored cannot be read as one. */
    private function momentOf(mixed $value): ?string
    {
        $text = $this->textOf($value);

        return $text !== null && strtotime($text) !== false ? $text : null;
    }
}
