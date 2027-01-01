<?php

namespace App\Services\Payments\Panel\Engine;

use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\StalePaymentSettingsException;
use App\Models\Admin;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Accounts\MerchantAccounts as AccountsOfAssignments;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Settings\ChecksSettings;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\SettingsRefusal;
use App\Services\Payments\Panel\SettingsMovedOn;
use App\Services\Payments\Panel\SettingsRefused;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The versions of the engine, as the panel asks for them. A version says which accounts it switched on; of the one in force the accounts themselves are
 * asked, because an account may have been stopped since without a new version.
 */
final class SettingsOfTheEngine implements PaymentSettings
{
    private const TABLES = ['payment_settings_versions', 'payment_account_assignments', 'payment_gateway_offers', 'payment_gateway_accounts', 'payment_settings_drafts'];

    public function __construct(
        private readonly EngineTables $tables,
        private readonly SettingsVersions $versions,
        private readonly SettingsInForce $inForce,
        private readonly SettingsDocument $documents,
        private readonly ChecksSettings $checks,
        private readonly RoutesPayments $router,
        private readonly AccountsOfAssignments $accounts,
        private readonly TriesSettings $trial,
        private readonly ListsWaysToPay $lists,
        private readonly DocumentOfTheEngine $document,
    ) {
    }

    public function areThere(): bool
    {
        return $this->tables->has(...self::TABLES) && $this->tables->hasColumn('payment_gateway_accounts', 'governed_by_assignments');
    }

    public function governs(string $gateway, string $market): bool
    {
        return $this->router->governs(gateway: $gateway, market: $market);
    }

    public function inForce(): PublishedSettings
    {
        $version = $this->stored(number: $this->inForce->number());

        return $version === null
            ? new PublishedSettings(version: 0, content: $this->document->read(document: $this->documents->inForce(), accounts: $this->switchesNow()))
            : $this->published(version: $version, accounts: $this->switchesNow());
    }

    public function version(int $version): ?PublishedSettings
    {
        if ($version === 0) {
            return new PublishedSettings(version: 0, content: $this->document->read(document: ['assignments' => [], 'offers' => []], accounts: $this->switchesNow()));
        }
        $stored = $this->stored(number: $version);
        $itsOwn = $stored === null || $version === $this->inForce->number() ? [] : DocumentOfTheEngine::switchesOf(document: $stored->document);

        return $stored === null ? null : $this->published(version: $stored, accounts: $itsOwn ?: $this->switchesNow());
    }

    public function history(int $most = 50): array
    {
        $versions = $this->versions->history(limit: $most);
        $names = Admin::query()->whereKey($versions->pluck('published_by')->filter()->unique()->all())->pluck('name', 'id');

        return $versions->map(static fn (PaymentSettingsVersion $one): PublishedSettings => new PublishedSettings(
            version: $one->number, content: null, publishedAt: $one->published_at, adminId: $one->published_by, adminName: $names[$one->published_by] ?? null, words: $one->note,
        ))->all();
    }

    public function refusalsOf(SettingsContent $content): array
    {
        $document = $this->writtenOut(content: $content);

        return $this->asRefusals(problems: $this->checks->problems(document: $document), document: $document);
    }

    public function decideEach(SettingsContent $content, array $contexts): array
    {
        if ($contexts === [] || $content->equals(other: $this->inForce()->content)) {
            return array_map(fn (PaymentContext $context): RoutingDecision => $this->router->decide(context: $context), $contexts);
        }
        $document = $this->writtenOut(content: $content);

        return array_map(fn (PaymentContext $context): RoutingDecision => $this->trial->decideWith(document: $document, context: $context), $contexts);
    }

    public function listEach(SettingsContent $content, array $contexts): array
    {
        if ($contexts === [] || $content->equals(other: $this->inForce()->content)) {
            return array_map(fn (PaymentContext $context): RoutingDecision => $this->lists->list(context: $context), $contexts);
        }
        $document = $this->writtenOut(content: $content);

        return array_map(fn (PaymentContext $context): RoutingDecision => $this->lists->listWith(document: $document, context: $context), $contexts);
    }

    public function publish(SettingsContent $content, int $basedOn, int $adminId, ?string $words = null): PublishedSettings
    {
        $document = $this->writtenOut(content: $content);
        try {
            $published = DB::transaction(function () use ($document, $basedOn, $adminId, $words): PaymentSettingsVersion {
                $draft = $this->versions->draft(by: $adminId, document: $document);
                if ($draft->based_on !== $basedOn) {
                    throw new SettingsMovedOn(basedOn: $basedOn, inForce: $draft->based_on);
                }

                return $this->versions->publish(draft: $draft, by: $adminId, note: $words);
            });
        } catch (StalePaymentSettingsException $stale) {
            throw new SettingsMovedOn(basedOn: $basedOn, inForce: $stale->number);
        } catch (PaymentSettingsRefusedException $refused) {
            if ($this->onlyStopsAccounts(content: $content, document: $document)) {
                return $this->stopAccounts(content: $content);
            }
            throw new SettingsRefused(refusals: $this->asRefusals(problems: $refused->problems, document: $document));
        }

        return $this->published(version: $published, accounts: $this->switchesNow());
    }

    private function onlyStopsAccounts(SettingsContent $content, array $document): bool
    {
        $changed = $this->changedSwitches(content: $content);

        return $changed !== [] && !in_array(true, $changed, true) && Arr::except($document, ['accounts']) === Arr::except($this->documents->written(document: $this->documents->inForce()), ['accounts']);
    }

    /** What is in force may have become wrong since, and no new version is made of it then. An account is stopped all the same. */
    private function stopAccounts(SettingsContent $content): PublishedSettings
    {
        DB::transaction(function () use ($content): void {
            foreach ($this->changedSwitches(content: $content) as $id => $isOn) {
                $this->accounts->switch(account: PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($id), on: $isOn);
            }
        });

        return $this->inForce();
    }

    private function published(PaymentSettingsVersion $version, array $accounts): PublishedSettings
    {
        // One from before there were ways had none, and going back to it takes them away.
        $document = $version->document + ['ways' => [], 'places' => []];

        return new PublishedSettings(
            version: $version->number,
            content: $this->document->read(document: $this->documents->written(document: $document), accounts: $accounts),
            publishedAt: $version->published_at,
            adminId: $version->published_by,
            adminName: $version->published_by === null ? null : Admin::query()->whereKey($version->published_by)->value('name'),
            words: $version->note,
        );
    }

    private function stored(int $number): ?PaymentSettingsVersion
    {
        return $number === 0 ? null : PaymentSettingsVersion::query()->where('number', $number)->first();
    }

    private function writtenOut(SettingsContent $content): array
    {
        return $this->document->written(
            content: $content,
            gateways: PaymentGatewayAccount::query()->pluck('gateway', 'id')->all(),
            inForce: $this->documents->inForce(),
        );
    }

    /** @return array<int, bool> */
    private function switchesNow(): array
    {
        return PaymentGatewayAccount::query()->where('governed_by_assignments', true)->orderBy('id')->pluck('status', 'id')->map(static fn (mixed $isOn): bool => (bool) $isOn)->all();
    }

    /** @return array<int, bool> */
    private function changedSwitches(SettingsContent $content): array
    {
        $now = $this->switchesNow();

        return array_filter(
            array_map(static fn (array $row): bool => $row['on'], array_intersect_key($content->accounts, $now)),
            static fn (bool $isOn, int $id): bool => $isOn !== $now[$id],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param list<SettingsProblem> $problems @return list<SettingsRefusal> */
    private function asRefusals(array $problems, array $document): array
    {
        $refusals = [];
        foreach ($problems as $problem) {
            foreach ($problem->rows as $place) {
                $row = DocumentOfTheEngine::rowAt(document: $document, place: $place);
                $refusals[] = new SettingsRefusal(section: $row['section'], key: $row['key'], words: $problem->words);
            }
        }

        return $refusals;
    }
}
