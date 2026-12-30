<?php

namespace App\Services\Payments;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\Admin;
use App\Models\Order;
use App\Models\PaymentFollowUp;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\MarketOfAPayment;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The payments that wait for the administration, and what a person can do about each: have its order written again, or say that it is settled. Money never
 * goes back from here by itself. An employee who is restricted to countries sees the payments of theirs, and no statement: a statement is of every country.
 */
final class PaymentCases
{
    public function __construct(
        private readonly PaymentFollowUps $followUps,
        private readonly FollowsUpPayments $run,
        private readonly GatewayStatementCheck $statement,
        private readonly StaffCountryScope $staff,
        private readonly AuditLogger $audit,
    ) {
    }

    public function areKept(): bool
    {
        return $this->followUps->isReady();
    }

    public function seesEveryCountry(?Admin $admin): bool
    {
        return $this->staff->countriesOf(admin: $admin) === null;
    }

    public function waiting(?Admin $admin, int $perPage): LengthAwarePaginator
    {
        return $this->casesOf(admin: $admin)->with('payment')->orderByDesc('id')->paginate($perPage, pageName: 'cases');
    }

    public function find(?Admin $admin, int $case): ?PaymentFollowUp
    {
        return $this->areKept() ? $this->casesOf(admin: $admin)->find($case) : null;
    }

    /**
     * @param iterable<PaymentFollowUp> $cases
     * @return Collection<string, Collection<int, Order>> by the group they were placed in
     */
    public function ordersOf(iterable $cases): Collection
    {
        $groups = collect($cases)->pluck('order_group_id')->filter()->unique();

        return $groups->isEmpty() ? collect() : Order::query()->whereIn('order_group_id', $groups)->orderBy('id')->get(['id', 'order_group_id'])->groupBy('order_group_id');
    }

    /** True when the case is finished by it. Only a person may order a basket again that the customer has another order for. */
    public function tryAgain(PaymentFollowUp $case): bool
    {
        if ($case->reason === PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY && $case->payment !== null) {
            BasketAPaymentStartedWith::orderAllTheSame(payment: $case->payment);
        }

        $this->audit->record(action: 'payment.case_tried_again', subject: $case, context: ['payment' => $case->payment_id, 'reason' => $case->reason]);
        $this->run->tryAgain(case: $case);

        return !$case->refresh()->isOpen();
    }

    public function close(PaymentFollowUp $case, int $by, string $note): void
    {
        $this->followUps->close(case: $case, by: $by, note: $note);
        $this->audit->record(action: 'payment.case_closed', subject: $case, context: ['payment' => $case->payment_id, 'note' => $note]);
    }

    /** @return array<string, string> each gateway the shop has settings for, by its key */
    public function gateways(): array
    {
        return Setting::query()->where('settings_type', 'payment_config')->orderBy('key_name')->pluck('key_name')
            ->mapWithKeys(static fn (string $gateway): array => [$gateway => Str::headline($gateway)])->all();
    }

    /** @return array<string, mixed>|null null where the file names no column that is known */
    public function compare(string $gateway, string $file, CarbonInterface $from, CarbonInterface $to): ?array
    {
        $lines = GatewayStatementFile::read(file: $file);

        return $lines === null ? null : [
            'gateway' => $gateway,
            'lines' => count($lines),
        ] + $this->statement->compare(gateway: $gateway, statement: $lines, from: $from, to: $to);
    }

    /** @return Builder<PaymentFollowUp> */
    private function casesOf(?Admin $admin): Builder
    {
        $countries = $this->staff->countriesOf(admin: $admin);

        return PaymentFollowUp::query()->openCases()
            ->when($countries !== null, static fn (Builder $cases) => $cases->whereHas('payment', static fn (Builder $payment) => $payment->whereIn(MarketOfAPayment::COLUMN, $countries)));
    }
}
