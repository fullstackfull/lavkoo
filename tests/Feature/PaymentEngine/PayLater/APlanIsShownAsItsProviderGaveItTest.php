<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class APlanIsShownAsItsProviderGaveItTest extends TestCase
{
    #[Test]
    public function a_plan_whose_first_payment_is_larger_is_kept_as_it_is(): void
    {
        $plan = $this->planOf(first: '9.000', later: ['5.000', '5.000', '5.000'], total: '24.000');

        $this->assertSame(4, $plan->numberOfPayments());
        $this->assertSame('9.000', $plan->first->amount);
        $this->assertNull($plan->fees, 'What the provider did not say of its fees is not "none".');
    }

    #[Test]
    public function payments_that_do_not_add_up_to_the_total_are_no_plan(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->planOf(first: '6.000', later: ['6.000', '6.000', '6.001'], total: '24.000');
    }

    #[Test]
    public function a_gateway_nobody_speaks_for_has_nothing_to_show(): void
    {
        $this->assertNull(app(PlanSources::class)->of('a_gateway_that_does_not_exist'));
    }

    /** @param list<string> $later */
    private function planOf(string $first, array $later, string $total): ProviderPlan
    {
        return new ProviderPlan(
            gateway: 'deema',
            product: 'pay_in_4',
            currency: 'KWD',
            first: new PlanPayment(amount: $first),
            later: array_map(static fn (string $amount): PlanPayment => new PlanPayment(amount: $amount), $later),
            total: $total,
        );
    }
}
