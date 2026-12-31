<?php

namespace Tests\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\OperationalCosts\Support\Money;
use RuntimeException;

/**
 * An Odoo in memory with the engine around it, as far as the documents need them. It adds an invoice up by itself, from the prices and the taxes it was
 * given, and does what the engine promises: what was left behind is looked for first, and a step that is done is tied.
 *
 * It is no proof about a real Odoo.
 */
final class PlaysOdooForDocuments implements ReadsOdoo, LinkBook, PolicyBook, ShopOutbox
{
    /** @var array<string, array<int, array<string, mixed>>> by model and number */
    public array $records = [];

    /** @var array<string, RemoteRef> */
    public array $links = [];

    /** @var array<string, mixed> `invoicing.sale_journal` */
    public array $settings = [];

    /** @var list<OdooWrite> what was sent */
    public array $sent = [];

    /** @var array<int, array{rate: string, included: bool}> */
    public array $taxes = [];

    public ?string $startsOn = '2026-01-01';

    /** The step after which the line is cut: it was done there and nobody here heard of it. */
    public ?string $cutAfter = null;

    /** Release 17 keeps the reference of a payment in another field. */
    public bool $isSeventeen = false;

    /** @var list<ShopEvent> */
    public array $recorded = [];

    private int $next = 1000;

    /** @param array<string, mixed> $values */
    public function put(string $model, array $values, ?int $id = null): int
    {
        $id ??= ++$this->next;
        $this->records[$model][$id] = ['id' => $id] + $values;

        return $id;
    }

    public function link(LocalRef $local, string $model, int $id): void
    {
        $this->links[$this->key($local, $model)] = new RemoteRef(model: $model, id: $id);
    }

    /** Runs the steps of one event as the engine does. */
    public function hand(TellsOdoo $teller, OdooScope $scope, ShopEvent $event, int $decimals = 2): void
    {
        foreach ($teller->steps($scope, $event) as $write) {
            $this->refuseWhatItMayNotFill($write);
            foreach ($this->all($scope, $write->model(), $write->wouldBeFoundBy(), []) as $found) {
                if ($write->is($found)) {
                    $this->tieStep(scope: $scope, write: $write, ref: $found->ref);
                    continue 2;
                }
            }
            $this->sent[] = $write;
            $ref = $this->carryOut(write: $write, decimals: $decimals);
            if ($this->cutAfter === $write->name()) {
                $this->cutAfter = null;

                return;
            }
            $this->tieStep(scope: $scope, write: $write, ref: $ref);
        }
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        foreach ($this->records[$model] ?? [] as $id => $values) {
            if ($this->answersTo(values: $values, where: $where)) {
                yield new RemoteRecord(ref: new RemoteRef(model: $model, id: $id), values: $values);
            }
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        $values = $this->records[$ref->model][$ref->id] ?? null;

        return $values === null ? null : new RemoteRecord(ref: $ref, values: $values);
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        return iterator_count($this->all($scope, $model, $where, []));
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        return !($this->isSeventeen && $model === 'account.payment' && $fields === ['memo']);
    }

    public function record(ShopEvent $event): void
    {
        $this->recorded[] = $event;
    }

    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        return $this->links[$this->key($local, $model)] ?? null;
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        foreach ($this->links as $key => $ref) {
            [$localType, $id, $line] = explode('|', $key);
            if ($ref->model === $remote->model && $ref->id === $remote->id && $localType === $type) {
                return new LocalRef(type: $localType, id: $id, line: $line);
            }
        }

        return null;
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $this->link($local, $remote->model, $remote->id);
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return [];
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        return SyncDirection::Both;
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        return 'shop';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return $this->startsOn;
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return $this->settings["{$domain->value}.{$name}"] ?? null;
    }

    /** @return list<string> */
    public function namesSent(): array
    {
        return array_map(static fn (OdooWrite $write): string => $write->name(), $this->sent);
    }

    private function tieStep(OdooScope $scope, OdooWrite $write, RemoteRef $ref): void
    {
        if ($write->method() === 'create') {
            $this->tie($scope, $write->of(), $ref);
        }
    }

    private function carryOut(OdooWrite $write, int $decimals): RemoteRef
    {
        if ($write->method() === 'create') {
            $values = $write->values();
            $id = $this->put($write->model(), $write->model() === 'account.move' ? $this->addUp(values: $values, decimals: $decimals) : $values + ['state' => 'draft', 'company_id' => 10]);

            return new RemoteRef(model: $write->model(), id: $id);
        }
        $on = $write->on() ?? throw new RuntimeException("{$write->name()} names no record.");
        match ($write->method()) {
            'action_post' => $on->model === 'account.payment' ? $this->postAPayment($on->id) : $this->postAMove($on->id),
            'js_assign_outstanding_line' => $this->setAgainst(move: $on->id, line: $write->values()['line_id']),
            default => throw new RuntimeException("Unknown method {$write->method()}."),
        };

        return $on;
    }

    private function postAMove(int $id): void
    {
        $move = &$this->records['account.move'][$id];
        $move['state'] = 'posted';
        $move['name'] = "DOC/{$id}";
        $invoice = &$this->records['account.move'][$move['reversed_entry_id'] ?: 0];
        if ($move['move_type'] !== 'out_refund' || !isset($invoice['amount_residual'])) {
            unset($this->records['account.move'][0]);

            return;
        }
        // Odoo settles a posted note with what its invoice still has open, by itself.
        $both = min((float) $move['amount_residual'], (float) $invoice['amount_residual']);
        $move['amount_residual'] = bcsub((string) $move['amount_residual'], (string) $both, 6);
        $invoice['amount_residual'] = bcsub((string) $invoice['amount_residual'], (string) $both, 6);
    }

    private function postAPayment(int $id): void
    {
        $payment = &$this->records['account.payment'][$id];
        $payment['state'] = $this->isSeventeen ? 'posted' : 'in_process';
        $payment['name'] = "PAY/{$id}";
        $this->put('account.move.line', [
            'payment_id' => $id, 'account_type' => 'asset_receivable', 'parent_state' => 'posted', 'reconciled' => false,
            'amount_residual_currency' => ($payment['payment_type'] === 'inbound' ? '-' : '') . $payment['amount'],
        ]);
    }

    private function setAgainst(int $move, int $line): void
    {
        $document = &$this->records['account.move'][$move];
        $item = &$this->records['account.move.line'][$line];
        $open = ltrim((string) $item['amount_residual_currency'], '-');
        $both = bccomp($open, (string) $document['amount_residual'], 6) < 0 ? $open : (string) $document['amount_residual'];
        $document['amount_residual'] = bcsub((string) $document['amount_residual'], $both, 6);
        $isTaken = str_starts_with((string) $item['amount_residual_currency'], '-');
        $item['amount_residual_currency'] = ($isTaken ? '-' : '') . bcsub($open, $both, 6);
        $item['reconciled'] = bccomp($open, $both, 6) === 0;
        $document[$isTaken ? 'line_ids.matched_credit_ids.credit_move_id.payment_id' : 'line_ids.matched_debit_ids.debit_move_id.payment_id'][] = $item['payment_id'];
    }

    /** @param array<string, mixed> $values */
    private function addUp(array $values, int $decimals): array
    {
        $net = $tax = '0';
        foreach ($values['invoice_line_ids'] ?? [] as [, , $line]) {
            $amount = bcmul((string) $line['quantity'], (string) $line['price_unit'], 8);
            $ofLine = '0';
            $before = $amount;
            foreach ($line['tax_ids'][0][2] as $taxId) {
                ['rate' => $rate, 'included' => $isIncluded] = $this->taxes[$taxId];
                $ofLine = $isIncluded
                    ? bcsub($amount, bcdiv(bcmul($amount, '100', 12), bcadd('100', $rate, 8), 12), 12)
                    : bcdiv(bcmul($amount, $rate, 12), '100', 12);
                $ofLine = self::rounded($ofLine, $decimals);
                $before = $isIncluded ? bcsub($amount, $ofLine, 8) : $amount;
            }
            $net = bcadd($net, self::rounded($before, $decimals), 6);
            $tax = bcadd($tax, $ofLine, 6);
        }
        $total = bcadd($net, $tax, 6);

        return $values + [
            'state' => 'draft', 'name' => '/', 'amount_untaxed' => $net, 'amount_tax' => $tax, 'amount_total' => $total, 'amount_residual' => $total,
            'payment_state' => 'not_paid', 'reversed_entry_id' => false,
        ];
    }

    private static function rounded(string $amount, int $decimals): string
    {
        return Money::of($amount)->round($decimals)->toScale($decimals);
    }

    private function refuseWhatItMayNotFill(OdooWrite $write): void
    {
        foreach ($write->values() as $field => $value) {
            $lines = str_ends_with($field, '_line_ids') || $field === 'line_ids' ? $value : null;
            $named = $lines === null ? [$field] : array_unique(array_merge(...array_map(static fn (array $line): array => array_map(static fn (string $inner): string => "{$field}.{$inner}", array_keys($line[2])), $lines)));
            foreach (array_diff($named, $write->mayFill()) as $refused) {
                throw new RuntimeException("{$write->name()} may not fill {$refused}.");
            }
        }
    }

    /** @param array<string, mixed> $values */
    private function answersTo(array $values, array $where): bool
    {
        foreach ($where as [$field, $operator, $wanted]) {
            $held = $values[$field] ?? null;
            $held = is_array($held) && count($held) === 2 && is_string($held[1] ?? null) ? $held[0] : $held;
            $isSo = match ($operator) {
                '=' => is_array($held) ? in_array($wanted, $held, true) : $held === $wanted,
                '!=' => $held !== $wanted,
                'not in' => !in_array($held, $wanted, true),
                'in' => is_array($held) ? array_intersect($held, $wanted) !== [] : in_array($held, $wanted, true),
                default => throw new RuntimeException("Unknown operator {$operator}."),
            };
            if (!$isSo) {
                return false;
            }
        }

        return true;
    }

    private function key(LocalRef $local, string $model): string
    {
        return "{$local->type}|{$local->id}|{$local->line}|{$model}";
    }
}
