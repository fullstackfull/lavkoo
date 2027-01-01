<?php

namespace App\Services\Fulfillment\Centre;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Models\WhoShipsDraft;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\VersionOfTheRules;
use App\Services\Settings\TablesOfTheShop;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The rules while they are being written. A change is made in the draft, which ships nothing; putting the draft into force makes it the next version, and may
 * be another person's to do.
 */
final readonly class DraftOfTheRules
{
    public const MIGRATIONS = ['2027_09_10_110000_keep_who_ships_for_whom', '2027_09_15_100000_keep_the_draft_of_who_ships_for_whom'];

    public function __construct(private OwnersRules $rules, private TablesOfTheShop $tables, private AuditLogger $audit, private BusinessSettingRepositoryInterface $settings)
    {
    }

    public function isReady(): bool
    {
        return $this->tables->has('who_ships_versions') && $this->tables->has('who_ships_drafts');
    }

    public function waiting(): ?WhoShipsDraft
    {
        return $this->isReady() ? WhoShipsDraft::query()->where('place', WhoShipsDraft::PLACE)->first() : null;
    }

    /** @return list<array<string, mixed>> what would be in force: the draft, or the newest version where nobody is writing */
    public function rules(): array
    {
        return $this->waiting()?->rules ?? $this->inForce();
    }

    /** @return array<string, mixed>|null */
    public function rule(int $id): ?array
    {
        return collect($this->rules())->firstWhere('id', $id);
    }

    /**
     * The rules as they would stand with this one in its place, for a look before anything is written.
     *
     * @param array<string, mixed> $said
     * @return list<array<string, mixed>>
     * @throws NotAllowed where the rule is not whole
     */
    public function with(array $said): array
    {
        return self::placed($this->rules(), OwnersRule::fromArray($said)->toArray());
    }

    /** @param array<string, mixed> $said @throws NotAllowed where the rule is not whole */
    public function put(array $said, ?int $by): void
    {
        $rule = OwnersRule::fromArray($said)->toArray();
        $this->write($by, 'shipping.rule_drafted', $rule['title'], static fn (array $rules): array => self::placed($rules, $rule));
    }

    public function takeOut(int $id, ?int $by): void
    {
        $title = (string) ($this->rule($id)['title'] ?? '');
        $this->write($by, 'shipping.rule_taken_out_of_the_draft', $title, static fn (array $rules): array => array_values(array_filter($rules, static fn (array $one): bool => $one['id'] !== $id)));
    }

    public function throwAway(): void
    {
        $draft = $this->waiting();
        if ($draft !== null) {
            $draft->delete();
            $this->audit->record(action: 'shipping.draft_thrown_away', subject: ['type' => 'who_ships_draft', 'id' => $draft->id], before: ['rules' => self::titles($draft->rules)], after: []);
        }
    }

    /** @throws NotAllowed where nothing waits, or another version was put into force since the draft was begun */
    public function putIntoForce(?int $by, ?string $note): VersionOfTheRules
    {
        return DB::transaction(function () use ($by, $note): VersionOfTheRules {
            $draft = WhoShipsDraft::query()->where('place', WhoShipsDraft::PLACE)->lockForUpdate()->first() ?? throw new NotAllowed([new Reason(key: 'no_draft_of_the_rules_waits')]);
            $version = $this->rules->save(rules: $draft->rules, basedOn: $draft->based_on, by: $by, note: $note);
            $draft->delete();

            return $version;
        });
    }

    /** Whether the rules choose at all. Off, every parcel that is still to be booked goes as it always went. */
    public function turn(bool $isOn): void
    {
        $was = OwnersRules::areOn();
        $this->settings->updateOrInsert(type: OwnersRules::SWITCH, value: (int) $isOn);
        $this->audit->record(action: 'shipping.rules_turned', subject: ['type' => 'business_setting', 'id' => OwnersRules::SWITCH], before: ['is_on' => $was], after: ['is_on' => $isOn]);
    }

    /** @return array{new: list<string>, changed: list<string>, gone: list<string>} the titles, by what the draft does to them */
    public function changes(): array
    {
        $now = array_column($this->inForce(), null, 'id');
        $then = array_column($this->rules(), null, 'id');
        $isAnother = static fn (array $rule): bool => isset($now[$rule['id']]) && $now[$rule['id']] != $rule;

        return [
            'new' => self::titles(array_diff_key($then, $now)),
            'changed' => self::titles(array_filter($then, $isAnother)),
            'gone' => self::titles(array_diff_key($now, $then)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function inForce(): array
    {
        return array_map(static fn (OwnersRule $rule): array => $rule->toArray(), $this->rules->current()?->rules ?? []);
    }

    /** @param Closure(list<array<string, mixed>>): list<array<string, mixed>> $change */
    private function write(?int $by, string $action, string $title, Closure $change): void
    {
        DB::transaction(function () use ($by, $action, $title, $change): void {
            WhoShipsDraft::query()->insertOrIgnore([
                'place' => WhoShipsDraft::PLACE, 'based_on' => $this->rules->current()?->number ?? 0, 'rules' => json_encode($this->inForce()), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $draft = WhoShipsDraft::query()->where('place', WhoShipsDraft::PLACE)->lockForUpdate()->firstOrFail();
            $draft->forceFill(['rules' => $change($draft->rules), 'written_by' => $by])->save();
            $this->audit->record(action: $action, subject: ['type' => 'who_ships_draft', 'id' => $draft->id], before: [], after: ['rule' => $title]);
        });
    }

    /** A new rule gets a number below zero until it is in force, so that two new ones are two. */
    private static function placed(array $rules, array $rule): array
    {
        if ($rule['id'] === 0) {
            $rule['id'] = min([0, ...array_column($rules, 'id')]) - 1;
        }
        $at = array_search($rule['id'], array_column($rules, 'id'), true);
        $rules[$at === false ? count($rules) : $at] = $rule;

        return array_values($rules);
    }

    /** @return list<string> */
    private static function titles(array $rules): array
    {
        return array_values(array_column($rules, 'title'));
    }
}
