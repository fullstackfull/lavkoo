<?php

namespace App\Services\Wholesale;

use App\Contracts\Repositories\WholesaleRepositoryInterface;
use App\Models\Admin;
use App\Models\User;
use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Models\WholesaleRequest;
use App\Services\Staff\StaffCustomerVisibility;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Who comes into a group, and how: an employee puts a customer in, or a customer asks and an employee answers.
 *
 * A customer is in one group, and has one request waiting. Both are said by the tables, so two employees who answer at once, or a customer who sends twice, end with one
 * answer and one request.
 */
final readonly class WholesaleDoor
{
    public const NOT_ASKED = 'none';

    public const IS_IN = 'member';

    public const LONGEST_NOTE = 500;

    private const FEWEST_LETTERS = 2;

    private const MOST_FOUND = 8;

    public function __construct(private WholesaleSettings $settings, private WholesaleRepositoryInterface $wholesale, private StorefrontMarketRows $markets, private StaffCustomerVisibility $visibility)
    {
    }

    /** @return array<string, list<string>> what a customer has to say of their business */
    public static function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'min:2', 'max:191'],
            'business_number' => ['required', 'string', 'min:3', 'max:64'],
            'note' => ['nullable', 'string', 'max:' . self::LONGEST_NOTE],
        ];
    }

    /**
     * How a customer stands. A group that is switched off is no group to its members.
     *
     * @return array{status: string, business_name: ?string, business_number: ?string, answer: ?string, smallest_order: ?float, asked_at: ?string}
     */
    public function stands(int $customerId): array
    {
        $member = $this->wholesale->memberOf(customerId: $customerId);
        $request = WholesaleRequest::query()->withoutGlobalScopes()->where('user_id', $customerId)->latest('id')->first();
        $isIn = $member?->group?->is_active === true;

        return [
            'status' => match (true) {
                $isIn => self::IS_IN,
                $request === null, $request->status === WholesaleRequest::ACCEPTED => self::NOT_ASKED,
                default => $request->status,
            },
            'business_name' => ($isIn ? $member->business_name : null) ?? $request?->business_name,
            'business_number' => ($isIn ? $member->business_number : null) ?? $request?->business_number,
            'answer' => !$isIn && $request?->status === WholesaleRequest::REFUSED ? $request->answer : null,
            'smallest_order' => $isIn && $member->group->minimum_order > 0 ? $member->group->minimum_order : null,
            'asked_at' => $request?->created_at?->toIso8601String(),
        ];
    }

    /** @param array{business_name: string, business_number: string, note?: ?string} $said */
    public function ask(User $customer, array $said): WholesaleRequest
    {
        if (!$this->settings->areOn()) {
            throw WholesaleRefusedException::because('wholesale_prices_are_not_offered_now');
        }
        if ($this->wholesale->groupOf(customerId: $customer->id) !== null) {
            throw WholesaleRefusedException::because('you_buy_at_wholesale_prices_already');
        }

        try {
            return WholesaleRequest::query()->create([
                'user_id' => $customer->id,
                'waiting_for' => $customer->id,
                'storefront_country' => $this->markets->stampFor(table: 'wholesale_requests'),
                'business_name' => trim($said['business_name']),
                'business_number' => trim($said['business_number']),
                'note' => trim((string) ($said['note'] ?? '')) ?: null,
                'status' => WholesaleRequest::WAITING,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw WholesaleRefusedException::because('your_request_is_waiting_for_an_answer');
        }
    }

    public function accept(int $requestId, WholesaleGroup $group, int $adminId, ?string $answer = null): void
    {
        DB::transaction(function () use ($requestId, $group, $adminId, $answer): void {
            $request = $this->waiting(requestId: $requestId);
            $this->put(customerId: $request->user_id, group: $group, adminId: $adminId, businessName: $request->business_name, businessNumber: $request->business_number);
            $this->answer(request: $request, status: WholesaleRequest::ACCEPTED, adminId: $adminId, answer: $answer, groupId: $group->id);
        });
    }

    public function refuse(int $requestId, int $adminId, ?string $answer): void
    {
        DB::transaction(fn () => $this->answer(request: $this->waiting(requestId: $requestId), status: WholesaleRequest::REFUSED, adminId: $adminId, answer: $answer));
    }

    /** Puts a customer into a group, out of the one they were in. */
    public function put(int $customerId, WholesaleGroup $group, int $adminId, ?string $businessName = null, ?string $businessNumber = null): void
    {
        DB::transaction(function () use ($customerId, $group, $adminId, $businessName, $businessNumber): void {
            // The customer is held, so whoever puts them into another group at this moment waits.
            if (User::query()->lockForUpdate()->find($customerId) === null) {
                throw WholesaleRefusedException::because('no_customer_is_known_by_this');
            }
            WholesaleGroup::query()->lockForUpdate()->findOrFail($group->id);
            $member = WholesaleMember::query()->where('user_id', $customerId)->lockForUpdate()->first();
            if ($member !== null && $member->group_id !== $group->id && !$this->mayBeLeft(groupId: $member->group_id)) {
                throw WholesaleRefusedException::because('this_customer_buys_in_a_group_of_another_country');
            }

            WholesaleMember::query()->updateOrCreate(['user_id' => $customerId], [
                'group_id' => $group->id,
                'added_by' => $adminId,
                'business_name' => $businessName ?? $member?->business_name,
                'business_number' => $businessNumber ?? $member?->business_number,
            ]);
        });
    }

    /** @return list<array{id: int, name: string, code: string}> the customers an employee means who writes a name, a number or an address, of those they may be shown */
    public function customersMeantBy(string $words, ?Admin $employee): array
    {
        $words = trim($words);
        if (mb_strlen($words) < self::FEWEST_LETTERS && !ctype_digit($words)) {
            return [];
        }
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return User::query()
            ->where(static fn ($customer) => $customer->where('f_name', 'like', $like)->orWhere('l_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)
                ->when(ctype_digit($words), static fn ($named) => $named->orWhere('id', (int) $words)))
            ->orderByDesc('id')->limit(self::MOST_FOUND)->get(['id', 'f_name', 'l_name', 'phone'])
            ->filter(fn (User $customer): bool => $this->mayBePutIn(customerId: $customer->id, employee: $employee))
            ->map(static fn (User $customer): array => ['id' => $customer->id, 'name' => trim($customer->f_name . ' ' . $customer->l_name) ?: '#' . $customer->id, 'code' => (string) $customer->phone])
            ->values()->all();
    }

    public function mayBePutIn(int $customerId, ?Admin $employee): bool
    {
        return $this->visibility->labelOf(customerId: $customerId, employee: $employee) !== null;
    }

    public function takeOut(WholesaleGroup $group, int $memberId): void
    {
        WholesaleMember::query()->where('group_id', $group->id)->findOrFail($memberId)->delete();
    }

    /** An employee of some countries takes nobody out of a group of another. A group that is gone holds nobody. */
    private function mayBeLeft(int $groupId): bool
    {
        return WholesaleGroup::query()->whereKey($groupId)->exists() || !WholesaleGroup::query()->withoutGlobalScopes()->whereKey($groupId)->exists();
    }

    private function waiting(int $requestId): WholesaleRequest
    {
        $request = WholesaleRequest::query()->lockForUpdate()->findOrFail($requestId);
        if ($request->status !== WholesaleRequest::WAITING) {
            throw WholesaleRefusedException::because('somebody_answered_this_request_already');
        }

        return $request;
    }

    private function answer(WholesaleRequest $request, string $status, int $adminId, ?string $answer, ?int $groupId = null): void
    {
        $request->update([
            'status' => $status, 'waiting_for' => null, 'group_id' => $groupId, 'answer' => trim((string) $answer) ?: null, 'answered_by' => $adminId, 'answered_at' => now(),
        ]);
    }
}
