<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelBankAccount;
use App\Models\ChannelBankLine;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** Takes the bank lines Odoo holds, for the journals that were laid to an account here (`bank_accounts`: journal => account). It writes nothing back. */
final class BankLinesFromOdoo implements HearsOdoo
{
    public function __construct(private readonly Container $container, private readonly ChannelMoney $switches)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Settlements;
    }

    public function model(): string
    {
        return 'account.bank.statement.line';
    }

    public function fields(OdooScope $scope): array
    {
        return ['journal_id', 'company_id', 'date', 'amount', 'currency_id', 'foreign_currency_id', 'amount_currency', 'payment_ref', 'state'];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['journal_id', 'in', array_map(intval(...), array_keys($this->journals($scope)))]];
    }

    public function alsoChangesWith(): array
    {
        return ['account.move:statement_line_id'];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->handle(scope: $scope, record: $record, isPreview: true);
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return DB::transaction(fn (): InboundResult => $this->handle(scope: $scope, record: $record, isPreview: false));
    }

    private function handle(OdooScope $scope, RemoteRecord $record, bool $isPreview): InboundResult
    {
        $values = $record->values;
        $account = ChannelBankAccount::query()->when(!$isPreview, static fn ($query) => $query->lockForUpdate())->find($this->journals($scope)[self::idOf($values['journal_id'] ?? null)] ?? 0);
        if (!$this->switches->readsTheBank() || $account === null || $account->legal_entity_id !== $scope->legalEntityId || self::idOf($values['company_id'] ?? null) !== $scope->companyId) {
            return InboundResult::OutOfScope;
        }
        if (self::nameOf($values['currency_id'] ?? null) !== $account->currency) {
            return InboundResult::Refused;
        }

        $alike = hash('sha256', implode('|', ['odoo', $scope->database, $record->ref->id]));
        $stands = ChannelBankLine::query()->where('bank_account_id', $account->id)->where('alike_key', $alike)->latest('id')->first();
        $isBooked = ($values['state'] ?? null) === 'posted';
        if ($stands === null && !$isBooked) {
            return InboundResult::OutOfScope;
        }
        $foreign = self::nameOf($values['foreign_currency_id'] ?? null);
        $told = [
            'booked_on' => (string) $values['date'], 'currency' => $account->currency, 'amount' => Money::of((string) $values['amount'])->toStorage(),
            'sent_currency' => $foreign, 'sent_amount' => $foreign === null ? null : Money::of((string) $values['amount_currency'])->toStorage(),
            'description' => ($values['payment_ref'] ?? false) ? mb_substr((string) $values['payment_ref'], 0, 500) : null, 'in_force' => $isBooked ? BankBook::keyOf(account: $account->id, alike: $alike) : null,
        ];
        if ($stands === null) {
            if (!$isPreview) {
                ChannelBankLine::create($told + [
                    'bank_account_id' => $account->id, 'came_by' => 'odoo', 'alike_key' => $alike,
                    'may_repeat' => ChannelBankLine::query()->inForce()->where('bank_account_id', $account->id)->where('came_by', '!=', 'odoo')->whereDate('booked_on', $told['booked_on'])->where('amount', $told['amount'])->exists(),
                ]);
            }

            return InboundResult::Created;
        }

        $stands->fill($told);
        if (!$stands->isDirty()) {
            return InboundResult::Unchanged;
        }
        // A person laid the line to a payout: the change is shown to them and nothing is moved behind their back.
        if ($stands->isDirty(['amount', 'in_force', 'currency']) && $stands->uses()->standing()->exists()) {
            return InboundResult::Conflict;
        }
        if (!$isPreview) {
            $stands->save();
        }

        return InboundResult::Updated;
    }

    /** @return array<int|string, int> */
    private function journals(OdooScope $scope): array
    {
        return (array) $this->container->make(PolicyBook::class)->setting(scope: $scope, domain: OdooDomain::Settlements, name: 'bank_accounts');
    }

    private static function idOf(mixed $value): int
    {
        return (int) (is_array($value) ? $value[0] ?? 0 : $value);
    }

    private static function nameOf(mixed $value): ?string
    {
        return is_array($value) ? CurrencyCode::canonical((string) ($value[1] ?? '')) : null;
    }
}
