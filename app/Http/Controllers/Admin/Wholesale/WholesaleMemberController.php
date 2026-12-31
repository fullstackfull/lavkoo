<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Models\WholesaleGroup;
use App\Services\Wholesale\WholesaleDoor;
use App\Services\Wholesale\WholesaleRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Who buys in a group. */
class WholesaleMemberController extends WholesalePages
{
    public function __construct(private readonly WholesaleDoor $door)
    {
        parent::__construct();
    }

    public function find(Request $request): JsonResponse
    {
        return response()->json(['goods' => $this->door->customersMeantBy(words: mb_substr(requestString('q'), 0, 100), employee: $this->employee())]);
    }

    public function store(Request $request, int $group): RedirectResponse
    {
        $request->validate(['customer_id' => ['required', 'integer'], 'business_name' => ['nullable', 'string', 'max:191'], 'business_number' => ['nullable', 'string', 'max:64']]);
        $group = WholesaleGroup::query()->findOrFail($group);
        $customerId = $request->integer('customer_id');

        return $this->done(act: function () use ($request, $group, $customerId): void {
            if (!$this->door->mayBePutIn(customerId: $customerId, employee: $this->employee())) {
                throw WholesaleRefusedException::because('no_customer_is_known_by_this');
            }
            $this->door->put(customerId: $customerId, group: $group, adminId: $this->employee()->id, businessName: $request->input('business_name'), businessNumber: $request->input('business_number'));
        }, said: 'this_customer_buys_at_the_prices_of_the_group_now');
    }

    public function delete(int $group, int $member): RedirectResponse
    {
        $group = WholesaleGroup::query()->findOrFail($group);

        return $this->done(act: fn () => $this->door->takeOut(group: $group, memberId: $member), said: 'this_customer_pays_what_everybody_pays_again');
    }
}
