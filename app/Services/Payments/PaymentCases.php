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
use Illuminate\Http\Request;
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
        private readonly TodaysBasketForAPayment $todaysBasket,
        private readonly GatewayStatementCheck $statement,
        private readonly StaffCountryScope $staff,
        private readonly AuditLogger $audit,
        private readonly Request $request,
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
        return $this->casesOf(admin: $admin)->openCases()->with('payment')->orderByDesc('id')->paginate($perPage, pageName: 'cases');
    }

    /** One that is finished is found as well, so that a button pressed twice is answered. */
    public function find(?Admin $admin, int $case): ?PaymentFollowUp
    {
        return $this->areKept() ? $this->casesOf(admin: $admin)->where('state', '!=', PaymentFollowUp::ASKING)->find($case) : null;
    }

    /**
     * @param iterable<PaymentFollowUp> $cases
     * @return Collection<string, Collection<int, Order>> by the group they were placed in
     */
    public function ordersOf(iterable $cases): Collection
    {
        $groups = collect($cases)->pluck('order_group_id')->filter()->unique();
        if ($groups->isEmpty()) {
            return collect();
        }
        $this->staff->readAsTheEmployee(request: $this->request, admin: auth('admin')->user(), subjects: [StaffCountryScope::SUBJECT_ORDERS]);

        return Order::query()->whereIn('order_group_id', $groups)->orderBy('id')->get(['id', 'order_group_id'])->groupBy('order_group_id');
    }

    public function mayBeTriedAgain(PaymentFollowUp $case): bool
    {
        return $this->run->mayBeTriedAgain(case: $case);
    }

    /**
     * What the customers of those payments that kept no basket have in it today, for a person to compare.
     *
     * @param iterable<PaymentFollowUp> $cases
     * @return array<int, array<string, mixed>|null> by the case; null for an empty basket
     */
    public function basketsOfToday(iterable $cases): array
    {
        return collect($cases)->filter(fn (PaymentFollowUp $case): bool => $this->todaysBasket->mayBeOrderedFor(case: $case))
            ->mapWithKeys(fn (PaymentFollowUp $case): array => [$case->id => $this->todaysBasket->of(payment: $case->payment)])->all();
    }

    /** @return bool|null whether the case is finished by it; null where the basket is not the one the person saw any more */
    public function orderTodaysBasket(PaymentFollowUp $case, string $seen): ?bool
    {
        if (!$this->todaysBasket->mayBeOrderedFor(case: $case) || !$this->todaysBasket->order(payment: $case->payment, seen: $seen)) {
            return null;
        }
        $this->audit->record(action: 'payment.basket_of_today_ordered', subject: $case, context: ['payment' => $case->payment_id]);

        return !$case->refresh()->isOpen();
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

        return PaymentFollowUp::query()
            ->when($countries !== null, static fn (Builder $cases) => $cases->whereHas('payment', static fn (Builder $payment) => $payment->whereIn(MarketOfAPayment::COLUMN, $countries)));
    }
}
