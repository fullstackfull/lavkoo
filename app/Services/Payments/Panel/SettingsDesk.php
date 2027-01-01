<?php

namespace App\Services\Payments\Panel;

use App\Contracts\Repositories\PaymentSettingsDraftRepositoryInterface;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\DraftOnTheDesk;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingChange;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\SettingsRefusal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Where the settings of paying are written before they count. An employee has one draft for the whole shop; what they may not change is refused when it is
 * kept and once more when it is published, and only what they looked at is published.
 */
final class SettingsDesk
{
    private ?PublishedSettings $inForce = null;

    public function __construct(
        private readonly PaymentSettings $settings,
        private readonly PaymentSettingsDraftRepositoryInterface $drafts,
        private readonly SettingsGuard $guard,
        private readonly SettingsDifference $difference,
        private readonly LastWayToPay $lastWay,
        private readonly AuditLogger $audit,
    ) {
    }

    public function inForce(): PublishedSettings
    {
        return $this->inForce ??= $this->settings->inForce();
    }

    public function draft(): DraftOnTheDesk
    {
        $inForce = $this->inForce();
        $kept = $this->drafts->ofAdmin(adminId: $this->admin()->id);
        $base = $kept === null || $kept->based_on === $inForce->version ? $inForce->content : $this->settings->version(version: $kept->based_on)?->content;

        // A draft whose version is gone cannot say any more what it changed.
        if ($kept === null || $base === null) {
            return new DraftOnTheDesk(content: $inForce->content, base: $inForce->content, inForce: $inForce, basedOn: $inForce->version, isBegun: false, changes: []);
        }

        // One begun before there were ways says nothing of them.
        $content = SettingsContent::fromArray($kept->content + Arr::only($base->toArray(), [SettingsContent::WAYS, SettingsContent::PLACES]));

        return new DraftOnTheDesk(
            content: $content,
            base: $base,
            inForce: $inForce,
            basedOn: $kept->based_on,
            isBegun: true,
            changes: $this->difference->between(before: $base, after: $content),
        );
    }

    /**
     * Keeps what one form changed of the draft. A draft that says what is in force already is no draft.
     *
     * @param callable(SettingsContent): SettingsContent $edit
     * @throws SettingsNotAllowed
     */
    public function write(callable $edit): DraftOnTheDesk
    {
        $draft = $this->draft();
        $content = $edit($draft->content);
        $this->guard->allow(before: $draft->base, after: $content);
        $this->keep(content: $content, base: $draft->base, basedOn: $draft->basedOn);

        return $this->draft();
    }

    public function discard(): void
    {
        $this->drafts->forget(adminId: $this->admin()->id);
    }

    /**
     * Puts the changes of the draft on the version that is in force by now.
     *
     * @return list<array{section: string, key: string, field: ?string, theirs: mixed, mine: mixed}> what both sides changed, which stays as it is in force
     * @throws SettingsNotAllowed
     */
    public function bringOver(): array
    {
        $draft = $this->draft();
        $merged = $this->difference->bringOver(base: $draft->base, theirs: $draft->inForce->content, mine: $draft->content);
        $this->guard->allow(before: $draft->inForce->content, after: $merged['content']);
        $this->keep(content: $merged['content'], base: $draft->inForce->content, basedOn: $draft->inForce->version);

        return $merged['conflicts'];
    }

    /**
     * Writes an older version into the draft, of an employee kept to some markets only what is theirs of it. It counts when it is published like any other.
     *
     * @throws SettingsNotAllowed
     */
    public function backTo(int $version): ?DraftOnTheDesk
    {
        $old = $this->settings->version(version: $version)?->content;
        if ($old === null) {
            return null;
        }

        $inForce = $this->inForce();
        $held = PaymentPanelPermissionService::marketsHeld();
        $content = $held === null ? $old : $this->onlyTheMarkets(markets: $held, of: $old, on: $inForce->content);
        $this->guard->allow(before: $inForce->content, after: $content);
        $this->keep(content: $content, base: $inForce->content, basedOn: $inForce->version);

        return $this->draft();
    }

    /** @return list<SettingsRefusal> */
    public function refusalsOf(SettingsContent $content): array
    {
        return $this->settings->refusalsOf(content: $content);
    }

    /** @return list<array{market: string, channel: string}> */
    public function takesTheLastWayFrom(SettingsContent $before, SettingsContent $after): array
    {
        return $this->lastWay->takenAwayBy(before: $before, after: $after, among: self::marketsOf(changes: $this->difference->between(before: $before, after: $after)));
    }

    /**
     * @throws SettingsMovedOn|SettingsNotAllowed|SettingsRefused|SettingsNeedAYes
     */
    public function publish(string $seen, bool $evenWithoutAWay, ?string $words): PublishedSettings
    {
        $draft = $this->draft();
        if ($draft->isOvertaken()) {
            throw new SettingsMovedOn(basedOn: $draft->basedOn, inForce: $draft->inForce->version);
        }
        if (!$draft->isBegun || !hash_equals($draft->fingerprint(), $seen)) {
            throw new SettingsNeedAYes();
        }

        return $this->putInForce(from: $draft->inForce, content: $draft->content, evenWithoutAWay: $evenWithoutAWay, words: $words, afterwards: $this->discard(...));
    }

    /**
     * One change at once, straight on what is in force: for stopping something now. The draft of whoever does it is left as it is and is overtaken by it.
     *
     * @param callable(SettingsContent): SettingsContent $edit
     * @throws SettingsMovedOn|SettingsNotAllowed|SettingsRefused|SettingsNeedAYes
     */
    public function publishOnly(callable $edit, int $seenVersion, bool $evenWithoutAWay, ?string $words): PublishedSettings
    {
        $inForce = $this->inForce();
        if ($inForce->version !== $seenVersion) {
            throw new SettingsMovedOn(basedOn: $seenVersion, inForce: $inForce->version);
        }

        return $this->putInForce(from: $inForce, content: $edit($inForce->content), evenWithoutAWay: $evenWithoutAWay, words: $words);
    }

    private function putInForce(PublishedSettings $from, SettingsContent $content, bool $evenWithoutAWay, ?string $words, ?callable $afterwards = null): PublishedSettings
    {
        $changes = $this->guard->allow(before: $from->content, after: $content);
        if ($changes === []) {
            return $from;
        }

        // What was wrong before and is not touched keeps nobody from stopping something.
        $already = array_map(self::refusalKey(...), $this->settings->refusalsOf(content: $from->content));
        $refusals = array_values(array_filter(
            $this->settings->refusalsOf(content: $content),
            static fn (SettingsRefusal $refusal): bool => !in_array(self::refusalKey($refusal), $already, true),
        ));
        if ($refusals !== []) {
            throw new SettingsRefused(refusals: $refusals);
        }

        $withoutAWay = $evenWithoutAWay ? [] : $this->takesTheLastWayFrom(before: $from->content, after: $content);
        if ($withoutAWay !== []) {
            throw new SettingsNeedAYes(withoutAWay: $withoutAWay);
        }

        $published = AuditLogger::whileLinesAreRequired(fn (): PublishedSettings => DB::transaction(function () use ($from, $content, $words, $changes, $afterwards): PublishedSettings {
            $published = $this->settings->publish(content: $content, basedOn: $from->version, adminId: $this->admin()->id, words: $words);
            $markets = self::marketsOf(changes: $changes);
            $this->audit->record(
                action: 'payments.settings_published',
                subject: ['type' => 'payment_settings', 'id' => $published->version],
                before: ['version' => $from->version] + self::valuesOf(changes: $changes, side: 'from'),
                after: ['version' => $published->version] + self::valuesOf(changes: $changes, side: 'to'),
                context: ['markets' => $markets ?? 'every', 'words' => $words],
                country: $markets !== null && count($markets) === 1 ? $markets[0] : null,
            );
            $afterwards === null ?: $afterwards();

            return $published;
        }));
        $this->inForce = $published;

        return $published;
    }

    private function keep(SettingsContent $content, SettingsContent $base, int $basedOn): void
    {
        $content->equals(other: $base)
            ? $this->discard()
            : $this->drafts->keep(adminId: $this->admin()->id, basedOn: $basedOn, content: $content->toArray());
    }

    private function onlyTheMarkets(array $markets, SettingsContent $of, SettingsContent $on): SettingsContent
    {
        $content = $on->toArray();
        foreach ([SettingsContent::ASSIGNMENTS, SettingsContent::OFFERS, SettingsContent::WAYS, SettingsContent::PLACES] as $section) {
            $isTheirs = static fn (array $row): bool => in_array($row['market'], $markets, true);
            $content[$section] = array_filter($of->toArray()[$section], $isTheirs) + array_filter($content[$section], static fn (array $row): bool => !$isTheirs($row));
        }

        return SettingsContent::fromArray($content);
    }

    /**
     * @param list<SettingChange> $changes
     * @return list<string>|null
     */
    private static function marketsOf(array $changes): ?array
    {
        $markets = array_map(static fn (SettingChange $change): ?array => $change->markets, $changes);

        return in_array(null, $markets, true) ? null : array_values(array_unique(array_merge(...$markets)));
    }

    /**
     * @param list<SettingChange> $changes
     * @return array<string, mixed>
     */
    private static function valuesOf(array $changes, string $side): array
    {
        $values = [];
        foreach ($changes as $change) {
            $values[$change->path()] = $change->{$side};
        }

        return $values;
    }

    private static function refusalKey(SettingsRefusal $refusal): string
    {
        return implode(' ', [$refusal->section, $refusal->key, $refusal->words]);
    }

    private function admin(): Admin
    {
        return auth('admin')->user();
    }
}
