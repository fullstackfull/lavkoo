<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelEvent;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Data\RemoteFinancialEntry;

/**
 * Makes a statement of what the interface of a channel brought already. It calls nobody: it reads the facts the shop keeps, and a settlement that came as a
 * file is not made a second time.
 */
final class StatementsFromTheInterface
{
    /** Amounts Amazon holds and says so, and those whose release it posts again as a fact of its own. */
    private const NOT_IN_THE_SETTLEMENT_YET = ['DEFERRED', 'DEFERRED_RELEASED'];

    public function __construct(private readonly KindsOfMovements $kinds, private readonly StatementTemplates $templates, private readonly StatementBook $book)
    {
    }

    /** @return list<string> the settlements the interface named and nobody took yet */
    public function waiting(ChannelStatementSource $source): array
    {
        if ($source->account_id === null) {
            return [];
        }
        $numbers = [];
        SalesChannelEvent::query()->where('account_id', $source->account_id)->where('source', '!=', 'manual')->where('event_type', 'like', 'finance.%')->whereNotNull('payload->meta->settlement_id')
            ->select(['id', 'payload'])->eachById(static function (SalesChannelEvent $event) use (&$numbers): void {
                $numbers[(string) $event->payload['meta']['settlement_id']] = true;
            });
        $numbers = array_map(strval(...), array_keys($numbers));

        return array_values(array_diff($numbers, ChannelStatement::query()->inForce()->where('source_id', $source->id)->pluck('number')->all()));
    }

    /** @throws NotTaken */
    public function take(ChannelStatementSource $source, string $number, ?int $by): ChannelStatement
    {
        return $this->book->take(source: $source, file: $this->read(source: $source, number: $number), name: translate('from_the_interface_of_the_channel') . ' ' . $number, by: $by, cameBy: 'api')[0];
    }

    /** @throws NotTaken */
    public function read(ChannelStatementSource $source, string $number): ReadFile
    {
        $account = SalesChannelAccount::query()->findOrFail($source->account_id);
        $template = $this->templates->of($source->template);
        $movements = [];
        SalesChannelEvent::query()->where('account_id', $account->id)->where('source', '!=', 'manual')->where('event_type', 'like', 'finance.%')->where('payload->meta->settlement_id', $number)
            ->eachById(function (SalesChannelEvent $event) use (&$movements, $account, $source, $template, $number): void {
                $fact = (array) $event->payload;
                $meta = (array) ($fact['meta'] ?? []);
                if ($fact['category'] === RemoteFinancialEntry::DUPLICATE_OF_ANOTHER_ENTRY || in_array($meta['status'] ?? null, self::NOT_IN_THE_SETTLEMENT_YET, true)) {
                    return;
                }
                if (CurrencyCode::canonical((string) $fact['currency']) !== $source->currency) {
                    throw new NotTaken(translate('these_lines_are_in_another_currency_than_the_source') . ' (' . $source->currency . ')');
                }
                $label = trim(($fact['raw_type'] ?? '') . ' ' . ($meta['description'] ?? ''));
                [$kind, $taxOf] = $this->kindOf(category: $fact['category'], label: $label, template: $template, source: $source);
                $movements[] = new ReadMovement(
                    line: count($movements) + 1, number: $number, label: mb_substr($label === '' ? '-' : $label, 0, 191), amount: $this->asTheShopSeesIt(fact: $fact, channel: $account->channel)->toStorage(), currency: $source->currency,
                    kind: $kind, taxOf: $taxOf, alikeKey: hash('sha256', 'event|' . $event->dedupe_key), day: $event->occurred_at?->toDateString(), order: $fact['order_id'] ?? null, package: $fact['package_id'] ?? null,
                    sku: $fact['sku'] ?? null, payout: $kind === MovementKind::Transfer ? $number : null,
                );
            });
        $days = array_filter(array_map(static fn (ReadMovement $movement): ?string => $movement->day, $movements));
        $statement = new ReadStatement(number: $number, isNumberedThere: true, currency: $source->currency, movements: $movements, from: $days === [] ? null : min($days), until: $days === [] ? null : max($days));
        $content = array_map(static fn (ReadMovement $movement): string => $movement->alikeKey, $movements);
        sort($content);
        $key = hash('sha256', implode('', $content));

        return new ReadFile($movements === [] ? [] : [$statement], [], [], $movements === [] ? [translate('the_sheet_has_no_lines')] : [], [], $key, $key);
    }

    /** @return array{0: ?MovementKind, 1: ?MovementKind} */
    private function kindOf(string $category, string $label, StatementTemplate $template, ChannelStatementSource $source): array
    {
        return match ($category) {
            RemoteFinancialEntry::SALE => [MovementKind::Sale, null],
            RemoteFinancialEntry::REFUND => [MovementKind::Refund, null],
            RemoteFinancialEntry::PAYOUT => [MovementKind::Transfer, null],
            default => $this->kinds->of(label: $label, template: $template, decided: $source->decided_kinds ?? []),
        };
    }

    /** The ledger keeps a fee above nought, as a cost, and one of the channels gives a refund and what it cannot name without a sign of its own. */
    private function asTheShopSeesIt(array $fact, string $channel): Money
    {
        $amount = Money::of((string) $fact['amount']);

        return match ($fact['category']) {
            RemoteFinancialEntry::FEE, RemoteFinancialEntry::ADJUSTMENT => $amount->negated(),
            RemoteFinancialEntry::PAYOUT => $amount->abs()->negated(),
            RemoteFinancialEntry::REFUND => $channel === 'amazon' ? $amount : $amount->abs()->negated(),
            RemoteFinancialEntry::UNCLASSIFIED => $channel === 'amazon' ? $amount : $amount->negated(),
            default => $amount,
        };
    }
}
