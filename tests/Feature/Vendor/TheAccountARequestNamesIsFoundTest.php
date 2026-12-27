<?php

namespace Tests\Feature\Vendor;

use App\Models\VendorWithdrawMethodInfo;
use App\Models\WithdrawRequest;
use Tests\TestCase;

class TheAccountARequestNamesIsFoundTest extends TestCase
{
    public function test_of_two_accounts_of_one_method_the_one_whose_details_it_carries_is_meant(): void
    {
        $accounts = [$this->account(id: 5, method: 1, iban: 'A'), $this->account(id: 6, method: 1, iban: 'B'), $this->account(id: 7, method: 2, iban: 'B')];

        $this->assertSame(6, VendorWithdrawMethodInfo::namedIn(accounts: $accounts, request: $this->request(iban: 'B'))?->id);
        $this->assertSame(5, VendorWithdrawMethodInfo::namedIn(accounts: $accounts, request: $this->request(iban: 'changed since'))?->id);
    }

    public function test_a_request_typed_by_hand_names_no_account(): void
    {
        $this->assertNull(VendorWithdrawMethodInfo::namedIn(accounts: [$this->account(id: 5, method: 1, iban: 'A')], request: $this->request(iban: 'A', type: 'system')));
    }

    private function account(int $id, int $method, string $iban): VendorWithdrawMethodInfo
    {
        return (new VendorWithdrawMethodInfo())->forceFill(['id' => $id, 'withdraw_method_id' => $method, 'method_info' => ['iban' => $iban]]);
    }

    private function request(string $iban, string $type = 'vendor'): WithdrawRequest
    {
        return (new WithdrawRequest())->forceFill(['withdrawal_method_id' => 1, 'request_method_type' => $type, 'withdrawal_method_fields' => json_encode(['method_name' => 'Bank', 'iban' => $iban])]);
    }
}
