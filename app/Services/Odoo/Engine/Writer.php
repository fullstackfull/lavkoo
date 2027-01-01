<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\WriteResult;
use App\Models\Odoo\OdooWriteRow;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAnswer;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\ComparesMore;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WriteAnswer;
use Illuminate\Support\Str;

/**
 * Sends one named write, once.
 *
 * The row in `odoo_writes` is the fence. It says `sending` before the request leaves, and from then on the write is only looked for: a process that died, an answer that was
 * lost and a second process at the same moment all find the fence up. It comes down by proof that Odoo did nothing, or by the word of a person.
 */
class Writer implements WritesToOdoo
{
    /** Reasons that do not go away by themselves. Whoever repeats the work leaves these to a person. */
    public const FOR_A_PERSON = [
        'operation_not_declared', 'field_not_allowed', 'another_company', 'policy_leaves_nothing', 'target_not_in_company', 'found_more_than_one', 'found_something_else',
        'approval_refused', 'approval_overtaken', 'odoo_has_no_such_field', 'odoo_has_no_such_model', self::ASKS_BACK,
        self::SAID_OTHERWISE, self::PROOF_NOT_NAMED,
    ];

    /** Odoo answered a method with a window to be filled in, which is not the thing done. */
    private const ASKS_BACK = 'odoo_asks_back';

    /** The same step of the same version of a record, with other values than the ones that were written. */
    private const SAID_OTHERWISE = 'same_version_other_values';

    /** `is()` looked at a field that neither `mayFill()` nor `alsoCompares()` names, which is never read, so the step could not know its own work again. */
    private const PROOF_NOT_NAMED = 'proof_not_named';

    /** Too heavy to be read only to find out what was not named. */
    private const NOT_READ_FOR_PROOF = ['binary', 'html', 'one2many'];

    /** A request that has been under way for less is left to the process that sent it. */
    private const MINUTES_UNDER_WAY = 5;

    public function __construct(
        private readonly Line $line,
        private readonly Reader $reader,
        private readonly Gate $gate,
        private readonly PolicyBook $policies,
        private readonly WriteRegister $register,
        private readonly Approvals $approvals,
        private readonly Links $links,
        private readonly WireValues $wire,
        private readonly DatabaseIdentity $identity,
        private readonly WorkAtHand $work,
    ) {
    }

    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer
    {
        $row = $this->rowOf($scope, $write);
        $said = self::digestOf($scope, $write, $write->values());
        if (in_array($row->state, [OdooWriteRow::DONE, OdooWriteRow::FOUND], true)) {
            // A record is made once for good, whatever it is made of by now. A change that was written and is asked for with other values is another change, and has to say so.
            if ($write->method() !== 'create' && $row->digest !== '' && $row->digest !== $said) {
                return new WriteAnswer(WriteResult::HeldBack, reason: self::SAID_OTHERWISE);
            }
            $ref = new RemoteRef($row->model, (int) $row->remote_id);
            // The process may have died between the write and the tie.
            if ($write->method() === 'create' && $this->links->remoteOf($scope, $write->of(), $ref->model) === null) {
                $this->agree($scope, $write, $ref);
            }

            return new WriteAnswer($row->state === OdooWriteRow::DONE ? WriteResult::Done : WriteResult::FoundThere, $ref);
        }
        if ($row->state === OdooWriteRow::SENDING && $row->sent_at?->gt(now()->subMinutes(self::MINUTES_UNDER_WAY))) {
            return new WriteAnswer(WriteResult::HeldBack, reason: 'another_run_sends_it');
        }
        $mayBeThere = in_array($row->state, OdooWriteRow::MAY_BE_THERE, true);

        try {
            $values = $this->allowedValues($scope, $write);
            $found = $this->lookFor($scope, $write, shouldBeThere: $mayBeThere);
        } catch (OdooStoppedHere $stopped) {
            return $mayBeThere ? $this->stays($row, $stopped->reason) : $this->heldBack($row, $stopped->reason);
        }
        if ($found !== null) {
            return $this->isThere($scope, $write, $row, $found, OdooWriteRow::FOUND);
        }
        if ($mayBeThere) {
            return $this->stays($row, $row->reason ?? 'odoo_answer_was_lost');
        }

        $held = $this->approvals->stands($scope, $write, self::digestOf($scope, $write, $values));
        if ($held !== null) {
            return $this->heldBack($row, $held);
        }

        return $this->send($scope, $write, $row, $values, $said);
    }

    /**
     * What is left to send after every switch, right and policy.
     *
     * @return array<string, mixed>
     * @throws OdooStoppedHere with the reason why nothing may be sent
     */
    private function allowedValues(OdooScope $scope, OdooWrite $write): array
    {
        $operation = $this->register->of($write) ?? throw new OdooStoppedHere('operation_not_declared');
        $held = $this->gate->holds($scope, Gate::WRITING, $write->domain(), $this->work->storefrontCountry);
        if ($held !== null) {
            throw new OdooStoppedHere($held);
        }
        if (!$this->policies->direction($scope, $write->domain())->writes()) {
            throw new OdooStoppedHere('policy_does_not_write');
        }
        if (!$this->policies->allows($scope, $operation)) {
            throw new OdooStoppedHere('operation_closed');
        }
        $values = $write->values();
        $isRecord = in_array($write->method(), ['create', 'write'], true);
        $named = $isRecord ? self::namesIn($values) : array_keys(array_diff_key($values, ['context' => true]));
        if (array_diff($named, $write->mayFill()) !== []) {
            throw new OdooStoppedHere('field_not_allowed');
        }
        array_walk_recursive($values, static function (mixed $value, int|string $field) use ($scope): void {
            if ($field === 'company_id' && $value !== $scope->companyId) {
                throw new OdooStoppedHere('another_company');
            }
        });
        $kept = $isRecord ? array_filter($values, fn (string $field): bool => $this->policies->direction($scope, $write->domain(), $field)->writes(), ARRAY_FILTER_USE_KEY) : $values;
        if ($isRecord && $kept === []) {
            throw new OdooStoppedHere('policy_leaves_nothing');
        }
        $this->identity->confirm($scope->accountId);
        if ($write->method() !== 'create' && ($write->on() === null || $this->reader->one($scope, $write->on(), []) === null)) {
            throw new OdooStoppedHere('target_not_in_company');
        }

        return $isRecord ? $this->wire->toOdoo($scope->accountId, $write->model(), $kept) : $kept;
    }

    /** @throws OdooStoppedHere when it could not be looked for, or when what carries its mark is something else */
    private function lookFor(OdooScope $scope, OdooWrite $write, bool $shouldBeThere): ?RemoteRecord
    {
        $by = $write->wouldBeFoundBy();
        if ($by === []) {
            return null;
        }
        $fields = $this->fieldsToCompare($scope, $write);
        $found = $this->reader->page($scope, $write->model(), $by, $fields, limit: 2, withArchived: true);
        if (count($found) > 1) {
            throw new OdooStoppedHere('found_more_than_one');
        }
        if ($found === [] || $write->is($found[0])) {
            return $found[0] ?? null;
        }
        if (($shouldBeThere || $write->method() === 'create') && $this->isItByMoreThanItNamed($scope, $write, $found[0]->ref)) {
            throw new OdooStoppedHere(self::PROOF_NOT_NAMED);
        }
        if ($write->method() === 'create') {
            throw new OdooStoppedHere('found_something_else');
        }

        // The record is there and is not yet as this write leaves it.
        return null;
    }

    private function isItByMoreThanItNamed(OdooScope $scope, OdooWrite $write, RemoteRef $ref): bool
    {
        try {
            $kept = $this->reader->keptFieldsOf($scope, $write->model(), self::NOT_READ_FOR_PROOF);
            $whole = $this->reader->one($scope, $ref, array_values(array_unique([...$this->fieldsToCompare($scope, $write), ...$kept])));
        } catch (OdooStoppedHere) {
            return false;
        }

        return $whole !== null && $write->is($whole);
    }

    /** @param array<string, mixed> $values */
    private function send(OdooScope $scope, OdooWrite $write, OdooWriteRow $row, array $values, string $said): WriteAnswer
    {
        $run = (string) Str::uuid();
        $isOurs = OdooWriteRow::query()->whereKey($row->id)->whereIn('state', OdooWriteRow::NOT_SENT)->update([
            'state' => OdooWriteRow::SENDING, 'sent_by' => $run, 'sent_at' => now(), 'digest' => $said, 'reason' => null, 'attempts' => $row->attempts + 1,
        ]) === 1;
        if (!$isOurs) {
            return new WriteAnswer(WriteResult::HeldBack, reason: 'another_run_sends_it');
        }
        $row->refresh();

        try {
            $isRecord = in_array($write->method(), ['create', 'write'], true);
            $ids = $write->on() === null ? [] : [$write->on()->id];
            // The company is ours to say, whatever else a method is told about its circumstances.
            $context = Reader::contextOf($scope) + array_diff_key((array) ($isRecord ? [] : $values['context'] ?? []), ['force_company' => true, 'company_id' => true]);
            $sent = $isRecord ? $values : array_diff_key($values, ['context' => true]);
            $answer = $this->line->call($scope->accountId, static fn (OdooClient $client, SalesChannelAccount $account): OdooAnswer => $client->change(
                $account, $write->model(), $write->method(), $ids, $sent, $context,
            ));
        } catch (OdooStoppedHere $stopped) {
            return $this->notDone($row, $stopped->reason);
        }

        if ($answer->isRehearsal()) {
            $this->notDone($row, 'rehearsal');

            return $this->heldBack($row, 'rehearsal');
        }
        if ($answer->ok() && str_starts_with((string) (is_array($answer->value) ? $answer->value['type'] ?? '' : ''), 'ir.actions.')) {
            return $this->afterAnAction($scope, $write, $row);
        }
        if ($answer->ok()) {
            $id = $write->on()?->id ?? ($answer->ids()[0] ?? null);

            return $id === null
                ? $this->findAfter($scope, $write, $row, 'odoo_answer_could_not_be_read')
                : $this->isThere($scope, $write, $row, new RemoteRecord(new RemoteRef($write->model(), $id), []), OdooWriteRow::DONE);
        }
        if ($answer->certainlyDidNotAct() || $this->wasRolledBack($scope, $answer)) {
            return $this->notDone($row, Line::reasonOf($answer));
        }

        return $this->findAfter($scope, $write, $row, Line::reasonOf($answer));
    }

    /**
     * JSON-2: "The transaction is committed in case of success and is discarded in case of error" (external_api.rst of 19.0). XML-RPC says nothing of the kind, and there a
     * method that brings nothing back even answers with a fault after its work was committed, so a fault over it proves nothing.
     */
    private function wasRolledBack(OdooScope $scope, OdooAnswer $answer): bool
    {
        return $answer->isRefusal() && $this->line->transportOf($scope->accountId) === OdooTransport::Json2;
    }

    /** Nobody knows what became of it. It is asked for once; what is not found stays unknown, for a search may be behind the write it looks for. */
    private function findAfter(OdooScope $scope, OdooWrite $write, OdooWriteRow $row, string $reason): WriteAnswer
    {
        try {
            $found = $this->lookFor($scope, $write, shouldBeThere: true);
        } catch (OdooStoppedHere $stopped) {
            $found = null;
            $reason = $stopped->reason === self::PROOF_NOT_NAMED ? $stopped->reason : $reason;
        }

        return $found !== null ? $this->isThere($scope, $write, $row, $found, OdooWriteRow::FOUND) : $this->stays($row, $reason);
    }

    /** Some methods open a window after the work, as posting an invoice does, and some instead of it. What is there says which it was. */
    private function afterAnAction(OdooScope $scope, OdooWrite $write, OdooWriteRow $row): WriteAnswer
    {
        try {
            $found = $this->lookFor($scope, $write, shouldBeThere: true);
        } catch (OdooStoppedHere $stopped) {
            return $this->stays($row, $stopped->reason);
        }

        return $found !== null ? $this->isThere($scope, $write, $row, $found, OdooWriteRow::DONE) : $this->notDone($row, self::ASKS_BACK);
    }

    private function isThere(OdooScope $scope, OdooWrite $write, OdooWriteRow $row, RemoteRecord $found, string $state): WriteAnswer
    {
        // First of all that it is there. Whatever goes wrong afterwards, it is not sent again.
        OdooWriteRow::query()->whereKey($row->id)->whereNotIn('state', [OdooWriteRow::DONE, OdooWriteRow::FOUND])->update([
            'state' => $state, 'remote_id' => $found->ref->id, 'reason' => null, 'answered_at' => now(),
            'digest' => self::digestOf($scope, $write, $write->values()),
        ]);
        $this->agree($scope, $write, $found->ref);

        return new WriteAnswer($state === OdooWriteRow::DONE ? WriteResult::Done : WriteResult::FoundThere, $found->ref);
    }

    /** What Odoo holds now, and not what was sent to it, is what both sides agreed on: Odoo rounds and fills in by its own rules. */
    private function agree(OdooScope $scope, OdooWrite $write, RemoteRef $ref): void
    {
        $isNew = $write->method() === 'create';
        if (!$isNew && ($write->method() !== 'write' || $this->links->remoteOf($scope, $write->of(), $ref->model)?->id !== $ref->id)) {
            return;
        }
        try {
            $agreed = $this->reader->one($scope, $ref, $this->fieldsToCompare($scope, $write))?->values ?? [];
        } catch (OdooStoppedHere) {
            $agreed = [];
        }
        $this->links->tie($scope, $write->of(), $ref, array_intersect_key($agreed, $write->values()));
    }

    /** @return list<string> */
    private function fieldsToCompare(OdooScope $scope, OdooWrite $write): array
    {
        return array_values(array_filter(array_unique([...$write->mayFill(), ...($write instanceof ComparesMore ? $write->alsoCompares() : [])]), fn (string $field): bool => $this->reader->has($scope, $write->model(), [$field])));
    }

    private function rowOf(OdooScope $scope, OdooWrite $write): OdooWriteRow
    {
        $of = $write->of();

        return OdooWriteRow::query()->createOrFirst([
            'scope_id' => $scope->id, 'name' => $write->name(), 'local_type' => $of->type, 'local_id' => $of->id, 'local_line' => $of->line, 'local_version' => $of->version,
        ], [
            'event_id' => $this->work->eventId, 'domain' => $write->domain()->value, 'model' => $write->model(), 'method' => $write->method(), 'digest' => '',
            'on_id' => $write->on()?->id, 'state' => OdooWriteRow::WAITING, 'attempts' => 0,
        ]);
    }

    /** Only what nobody sends. Another run may have begun to send it since this one looked, and its mark is all that keeps the write from being sent twice. */
    private function heldBack(OdooWriteRow $row, string $reason): WriteAnswer
    {
        OdooWriteRow::query()->whereKey($row->id)->whereIn('state', OdooWriteRow::NOT_SENT)->update(['state' => OdooWriteRow::HELD, 'reason' => $reason]);

        return new WriteAnswer(WriteResult::HeldBack, reason: $reason);
    }

    /** Said by the run that sent it, of its own sending alone. */
    private function notDone(OdooWriteRow $row, string $reason): WriteAnswer
    {
        OdooWriteRow::query()->whereKey($row->id)->where('state', OdooWriteRow::SENDING)->where('sent_by', $row->sent_by)->update(['state' => OdooWriteRow::NOT_DONE, 'reason' => $reason, 'answered_at' => now()]);

        return new WriteAnswer(WriteResult::NotDone, reason: $reason);
    }

    /** Unknown, and it stays so. A request that another process is waiting for at this moment is left to that process. */
    private function stays(OdooWriteRow $row, string $reason): WriteAnswer
    {
        OdooWriteRow::query()->whereKey($row->id)->whereIn('state', OdooWriteRow::MAY_BE_THERE)->update(['state' => OdooWriteRow::UNKNOWN, 'reason' => $reason]);

        return new WriteAnswer(WriteResult::Unknown, reason: $reason);
    }

    /**
     * The fields that would be filled, those of the lines as `order_line.product_id`.
     *
     * @param array<string, mixed> $values
     * @return list<string>
     */
    private static function namesIn(array $values, string $before = ''): array
    {
        $names = [];
        foreach ($values as $field => $value) {
            $names[] = $before . $field;
            foreach (is_array($value) ? $value : [] as $command) {
                if (is_array($command) && is_array($command[2] ?? null) && !array_is_list($command[2])) {
                    array_push($names, ...self::namesIn($command[2], $before . $field . '.'));
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** @param array<string, mixed> $values */
    private static function digestOf(OdooScope $scope, OdooWrite $write, array $values): string
    {
        $of = $write->of();

        return hash('sha256', json_encode([
            $scope->database, $scope->companyId, $write->name(), $write->on()?->id, $of->type, $of->id, $of->line, $of->version, self::sorted($values),
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function sorted(array $values): array
    {
        if (!array_is_list($values)) {
            ksort($values);
        }

        return array_map(static fn (mixed $value): mixed => is_array($value) ? self::sorted($value) : $value, $values);
    }
}
