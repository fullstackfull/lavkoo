<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\RuleKind;
use App\Models\WhoShipsVersion;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The rules in all their versions. Saving, and going back to an older one, always makes a new version, with who did it and when. */
class OwnersRules
{
    public const SWITCH = 'who_ships_status';

    public function __construct(private readonly TablesOfTheShop $tables, private readonly StandingOfAccounts $standing, private readonly AuditLogger $audit)
    {
    }

    /** Off until the owner turns it on, and then every parcel goes the way it always went. */
    public static function areOn(): bool
    {
        try {
            return (int) getWebConfig(name: self::SWITCH) === 1;
        } catch (QueryException $failure) {
            // A shop that is not installed yet chose nothing. Any other failure is no answer, and never an "off".
            return Schema::hasTable('business_settings') ? throw $failure : false;
        }
    }

    public function current(): ?VersionOfTheRules
    {
        $row = $this->tables->has('who_ships_versions') ? WhoShipsVersion::query()->orderByDesc('number')->first() : null;

        return $row === null ? null : self::read($row);
    }

    public function version(int $number): ?VersionOfTheRules
    {
        $row = $this->tables->has('who_ships_versions') ? WhoShipsVersion::query()->where('number', $number)->first() : null;

        return $row === null ? null : self::read($row);
    }

    /** @return Collection<int, WhoShipsVersion> the newest first, without what is in them */
    public function history(int $most = 50): Collection
    {
        return $this->tables->has('who_ships_versions')
            ? WhoShipsVersion::query()->orderByDesc('number')->limit($most)->get(['id', 'number', 'made_from', 'note', 'saved_by', 'saved_at'])
            : new Collection();
    }

    /**
     * @param list<array<string, mixed>> $rules all of them, as `OwnersRule::toArray()` writes them; an id of 0 is a new one
     * @param int $basedOn the number of the version the person had before them, 0 where there was none
     * @throws NotAllowed where a rule is not whole, or somebody saved in the meantime
     */
    public function save(array $rules, int $basedOn, ?int $by, ?string $note = null): VersionOfTheRules
    {
        $read = array_map(OwnersRule::fromArray(...), array_values($rules));
        $this->mustAskForWhatIsRecorded($read);
        $this->mustNameWhatIsThere($read);

        return $this->write(rules: $read, basedOn: $basedOn, by: $by, note: $note);
    }

    /** What an older version said becomes the newest one. What was decided in between stays as it was decided. */
    public function goBack(int $to, int $basedOn, ?int $by): VersionOfTheRules
    {
        $older = $this->version($to) ?? throw new NotAllowed([new Reason(key: 'this_version_of_the_rules_is_not_there')]);

        return $this->write(rules: $older->rules, basedOn: $basedOn, by: $by, madeFrom: $to);
    }

    /** @param list<OwnersRule> $rules */
    private function write(array $rules, int $basedOn, ?int $by, ?string $note = null, ?int $madeFrom = null): VersionOfTheRules
    {
        try {
            return DB::transaction(function () use ($rules, $basedOn, $by, $note, $madeFrom): VersionOfTheRules {
                $before = WhoShipsVersion::query()->orderByDesc('number')->lockForUpdate()->first();
                if ((int) $before?->number !== $basedOn) {
                    throw self::savedMeanwhile();
                }
                $last = (int) $before?->last_rule_id;
                $taken = [];
                $numbered = [];
                foreach ($rules as $rule) {
                    // A number is given once and for good, so a parcel's kept decision always names the rule it was made by.
                    $isKnown = $rule->id > 0 && $rule->id <= $last && !isset($taken[$rule->id]);
                    $numbered[] = $rule = $isKnown ? $rule : $rule->numbered(++$last);
                    $taken[$rule->id] = true;
                }
                $row = WhoShipsVersion::query()->create([
                    'number' => $basedOn + 1, 'rules' => array_map(static fn (OwnersRule $rule): array => $rule->toArray(), $numbered), 'last_rule_id' => $last,
                    'made_from' => $madeFrom, 'note' => $note, 'saved_by' => $by, 'saved_at' => now(),
                ]);
                $this->audit->record(
                    action: 'shipping.who_ships_saved', subject: ['type' => 'who_ships_version', 'id' => $row->id],
                    before: ['number' => $basedOn], after: ['number' => $row->number, 'made_from' => $madeFrom, 'rules' => array_map(static fn (OwnersRule $rule): string => $rule->id . ': ' . $rule->title, $numbered)],
                );

                return self::read($row);
            });
        } catch (UniqueConstraintViolationException) {
            throw self::savedMeanwhile();
        }
    }

    /** @param list<OwnersRule> $rules */
    private function mustAskForWhatIsRecorded(array $rules): void
    {
        $wrong = [];
        foreach ($rules as $rule) {
            foreach ($rule->conditions as $condition) {
                if (!$condition->fact->isRecorded()) {
                    $wrong[] = new Reason(key: 'a_rule_asks_for_what_the_shop_does_not_record', with: ['rule' => $rule->title, 'fact' => translate($condition->fact->labelKey())], repairKey: 'correct_the_rule');
                }
            }
        }
        if ($wrong !== []) {
            throw new NotAllowed($wrong);
        }
    }

    /**
     * An account that is not there, or a service its company does not have, is a slip and no rule. Whether the account may carry anything today is not asked:
     * a rule may be written before its company is ready, and is left out with its reason until then.
     *
     * @param list<OwnersRule> $rules
     */
    private function mustNameWhatIsThere(array $rules): void
    {
        $named = [];
        foreach ($rules as $rule) {
            foreach ($rule->companies as $one) {
                $named[] = [$rule, $one->account, $one->service];
                if ($one->preparedBy !== null) {
                    $named[] = [$rule, $one->preparedBy, $one->preparedByService];
                }
            }
            foreach ($rule->banned as $key) {
                $account = AccountOfACompany::ofKey($key);
                if ($rule->kind === RuleKind::Ban && $account !== null) {
                    $named[] = [$rule, $account, null];
                }
            }
        }
        $standing = $this->standing->ofMany(array_column($named, 1));
        $wrong = [];
        foreach ($named as [$rule, $account, $service]) {
            $one = $standing[$account->key()];
            if ($one->config === null || ($service !== null && $one->describes?->knowsService($service) === false)) {
                $wrong[] = new Reason(key: 'a_rule_names_an_account_or_a_service_that_is_not_there', with: ['rule' => $rule->title, 'account' => $one->name()], repairKey: 'correct_the_rule');
            }
        }
        if ($wrong !== []) {
            throw new NotAllowed($wrong);
        }
    }

    private static function read(WhoShipsVersion $row): VersionOfTheRules
    {
        return new VersionOfTheRules(number: $row->number, rules: array_map(OwnersRule::fromArray(...), $row->rules));
    }

    private static function savedMeanwhile(): NotAllowed
    {
        return new NotAllowed([new Reason(key: 'somebody_saved_the_rules_in_the_meantime', repairKey: 'open_the_rules_again')]);
    }
}
