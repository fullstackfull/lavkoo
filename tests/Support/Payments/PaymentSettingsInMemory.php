<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\SettingsRefusal;
use App\Services\Payments\Panel\OrderOfTheGateways;
use App\Services\Payments\Panel\SettingsMovedOn;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;

/** Stands in for the engine where a page is what is tested: small rules of its own, enough for the pages to have something to show and to be refused. */
final class PaymentSettingsInMemory implements PaymentSettings
{
    /** @var array<int, PublishedSettings> */
    public array $versions = [];

    /** @var list<PaymentContext> */
    public array $askedAbout = [];

    /** @var array<string, PaymentMethodKind> the ways by hand this shop offers, none until a test says so */
    public array $byHand = [];

    public function __construct(private readonly MerchantAccountsInMemory $accounts)
    {
    }

    public function inForce(): PublishedSettings
    {
        return end($this->versions) ?: new PublishedSettings(version: 0, content: SettingsContent::fromArray([]));
    }

    public function version(int $version): ?PublishedSettings
    {
        return $version === 0 ? new PublishedSettings(version: 0, content: SettingsContent::fromArray([])) : $this->versions[$version] ?? null;
    }

    public function history(int $most = 50): array
    {
        return array_map(
            static fn (PublishedSettings $one): PublishedSettings => new PublishedSettings($one->version, null, $one->publishedAt, $one->adminId, $one->adminName, $one->words),
            array_slice(array_reverse(array_values($this->versions)), 0, $most),
        );
    }

    public function refusalsOf(SettingsContent $content): array
    {
        $refusals = [];
        foreach ($content->assignments as $key => $row) {
            $account = $this->accounts->find(id: $row['account']);
            $reason = match (true) {
                $account === null, $account->companyId !== $row['company'] && $account->region !== 'mandate' => 'this_account_is_of_another_gateway',
                $account->gateway === 'paymob_accept' && $row['currency'] === 'KWD' => 'this_gateway_does_not_take_this_currency',
                default => null,
            };
            $reason === null ?: $refusals[] = new SettingsRefusal(section: SettingsContent::ASSIGNMENTS, key: $key, words: $reason);
        }

        return $refusals;
    }

    /** Whatever an account was tied for runs by these settings. */
    public function governs(string $gateway, string $market): bool
    {
        $accounts = $this->inForce()->content->assignments;

        return in_array([$gateway, $market], array_map(fn (array $row): array => [$this->accounts->cards[$row['account']]->gateway ?? null, $row['market']], $accounts));
    }

    public function areThere(): bool
    {
        return true;
    }

    public function decideEach(SettingsContent $content, array $contexts): array
    {
        return array_map(fn (PaymentContext $context): RoutingDecision => $this->decide(content: $content, context: $context), $contexts);
    }

    public function listEach(SettingsContent $content, array $contexts): array
    {
        return $this->decideEach(content: $content, contexts: $contexts);
    }

    private function decide(SettingsContent $content, PaymentContext $context): RoutingDecision
    {
        $this->askedAbout[] = $context;
        [$offers, $excluded] = [[], []];

        foreach (array_values($this->accounts->all()) as $account) {
            $row = array_values(array_filter($content->assignmentsOf(account: $account->id), static fn (array $row): bool => $row['market'] === $context->market && $row['currency'] === $context->currency))[0] ?? null;
            $place = (new OrderOfTheGateways())->read(content: $content, gateways: [$account->gateway], market: $context->market, currency: $context->currency, channel: $context->channel->value)[0];
            $reason = $this->whyNot(row: $row, account: $account, content: $content, isShown: $place->isOn, context: $context);

            if ($reason !== null) {
                $excluded[] = new RoutingExclusion(gateway: $account->gateway, reason: $reason, accountId: $account->id);
            } else {
                $offers[] = new RoutingOffer(
                    gateway: $account->gateway, accountId: $account->id, assignmentId: $account->id, position: $place->position ?? 99, isDefault: $place->isDefault,
                    methods: array_map(PaymentMethodKind::from(...), $row['methods']), because: WhyThisAccount::ONLY_ONE->value, settlementCurrency: $account->id === 1 ? 'AED' : null,
                );
            }
        }
        foreach ($this->byHand as $gateway => $method) {
            $place = (new OrderOfTheGateways())->read(content: $content, gateways: [$gateway], market: $context->market, currency: $context->currency, channel: $context->channel->value)[0];
            if ($place->isOn) {
                $offers[] = new RoutingOffer(gateway: $gateway, accountId: null, assignmentId: null, position: $place->position ?? 99, isDefault: $place->isDefault, methods: [$method], because: WhyThisAccount::OLD_SETTINGS->value);
            } else {
                $excluded[] = new RoutingExclusion(gateway: $gateway, reason: ExclusionReason::HIDDEN_BY_RULE);
            }
        }
        usort($offers, static fn (RoutingOffer $one, RoutingOffer $other): int => $one->position <=> $other->position);

        return new RoutingDecision(offers: $offers, excluded: $excluded, version: $this->inForce()->version);
    }

    public function publish(SettingsContent $content, int $basedOn, int $adminId, ?string $words = null): PublishedSettings
    {
        if ($basedOn !== $this->inForce()->version) {
            throw new SettingsMovedOn(basedOn: $basedOn, inForce: $this->inForce()->version);
        }

        // As a row in a table would, a version goes again when what it was written with is taken back.
        Event::listen(TransactionRolledBack::class, function () use ($basedOn): void {
            unset($this->versions[$basedOn + 1]);
        });

        return $this->versions[$basedOn + 1] = new PublishedSettings(version: $basedOn + 1, content: $content, publishedAt: now(), adminId: $adminId, adminName: 'ليلى', words: $words);
    }

    private function whyNot(?array $row, AccountCard $account, SettingsContent $content, bool $isShown, PaymentContext $context): ?ExclusionReason
    {
        return match (true) {
            !$isShown => ExclusionReason::HIDDEN_BY_RULE,
            $row === null => ExclusionReason::NO_ASSIGNMENT,
            !$row['on'] => ExclusionReason::NOT_IN_FORCE,
            !($content->accounts[$account->id]['on'] ?? false) => ExclusionReason::ACCOUNT_OFF,
            !in_array($context->channel->value, $row['channels'], true) => ExclusionReason::CHANNEL,
            $context->amount !== null && $row['min'] !== null && (float) $context->amount < (float) $row['min'] => ExclusionReason::AMOUNT_BELOW,
            $context->amount !== null && $row['max'] !== null && (float) $context->amount > (float) $row['max'] => ExclusionReason::AMOUNT_ABOVE,
            default => null,
        };
    }
}
