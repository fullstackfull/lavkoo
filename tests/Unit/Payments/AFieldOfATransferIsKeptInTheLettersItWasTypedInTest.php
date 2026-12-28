<?php

namespace Tests\Unit\Payments;

use App\Services\OfflinePaymentMethodService;
use Illuminate\Http\Request;
use Tests\TestCase;

/** The name of a field is the key of what the customer answers, and it is what the customer reads: an Arabic one stays Arabic, an English one stays the key it always was. */
class AFieldOfATransferIsKeptInTheLettersItWasTypedInTest extends TestCase
{
    public function test_names_in_every_script_stay_readable_and_english_ones_keep_their_key(): void
    {
        $asked = $this->asked(names: ['اسم المحوّل', 'Bank Name', "Payer's IBAN", 'স্থানান্তর নম্বর']);

        $this->assertSame(['اسم_المحوّل', 'bank_name', 'payers_iban', 'স্থানান্তর_নম্বর'], array_column($asked, 'customer_input'));
    }

    public function test_two_arabic_names_of_the_same_length_are_two_fields(): void
    {
        $this->assertCount(2, $this->asked(names: ['رقم', 'اسم']));
    }

    public function test_the_mark_that_a_field_must_be_filled_stays_with_its_field(): void
    {
        $this->assertSame([0, 0, 1], array_column($this->asked(names: ['a', 'b', 'c'], must: [2 => 1]), 'is_required'));
    }

    public function test_what_we_tell_the_customer_is_named_the_same_way(): void
    {
        $told = app(OfflinePaymentMethodService::class)->getMethodFieldsData(new Request(['input_name' => ['اسم البنك'], 'input_data' => ['بنك تجريبي']]));

        $this->assertSame([['input_name' => 'اسم_البنك', 'input_data' => 'بنك تجريبي']], $told);
    }

    private function asked(array $names, array $must = []): array|bool
    {
        return app(OfflinePaymentMethodService::class)->getMethodInformationData(new Request(['customer_input' => $names, 'customer_placeholder' => $names, 'is_required' => $must]));
    }
}
