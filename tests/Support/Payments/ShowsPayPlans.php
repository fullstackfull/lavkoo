<?php

namespace Tests\Support\Payments;

use App\Enums\Bnpl\WidgetMount;
use App\Models\PayPlanPaper;
use App\Models\PayPlanVersion;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Illuminate\Support\Facades\Schema;

/** The tables of the plans under a price, settings that are in force and plans of invented providers. */
trait ShowsPayPlans
{
    protected function installTheTablesOfThePlans(): void
    {
        array_map(Schema::dropIfExists(...), ['pay_plan_marks', 'pay_plan_papers', 'pay_plan_drafts', 'pay_plan_versions']);
        (require database_path('migrations/2027_08_10_100000_create_pay_plan_tables.php'))->up();
    }

    protected function plansComeFrom(GivesPlans ...$sources): void
    {
        $this->app->instance(PlanSources::class, new PlanSources(sources: $sources));
    }

    /** @param array<string, array<string, mixed>> $gateways what each one says, by key */
    protected function marketShows(string $market, array $gateways, array $order = []): PayPlanVersion
    {
        return PayPlanVersion::query()->create([
            'market' => $market,
            'number' => 1 + (int) PayPlanVersion::query()->where('market', $market)->max('number'),
            'content' => PlanSettings::fromArray(['order' => $order, 'gateways' => $gateways])->toArray(),
        ]);
    }

    /**
     * @param list<string> $later
     * @param list<string> $dates
     */
    protected function aPlan(string $gateway, string $currency, string $first, array $later, ?string $total = null, ?string $fees = '0', array $dates = []): ProviderPlan
    {
        $payments = array_map(
            static fn (string $amount, int $index): PlanPayment => new PlanPayment(amount: $amount, dueOn: isset($dates[$index]) ? new DateTimeImmutable($dates[$index]) : null),
            $later,
            array_keys($later),
        );

        return new ProviderPlan(
            gateway: $gateway,
            product: 'trial',
            currency: $currency,
            first: new PlanPayment(amount: $first),
            later: $payments,
            total: $total ?? (string) collect([$first, ...$later])->reduce(static fn ($sum, string $one) => $sum->plus($one), BigDecimal::zero()),
            fees: $fees,
            termsUrl: 'https://provider.example/terms',
        );
    }

    protected function aWidget(string $gateway): ProviderWidget
    {
        return new ProviderWidget(gateway: $gateway, mount: WidgetMount::ELEMENT, script: 'https://provider.example/widget.js', name: 'trial-widget', inputs: ['amount' => '1'], learnMore: 'https://provider.example/how');
    }

    /** @param array<string, mixed> $instead */
    protected function aPaper(string $gateway, string $market, string $currency, array $instead = [], bool $isApproved = true): PayPlanPaper
    {
        $paper = PayPlanPaper::query()->create([
            'gateway' => $gateway, 'market' => $market, 'currency' => $currency, 'product' => 'trial', 'payments' => 4, 'gap_unit' => 'month', 'gap_count' => 1, 'fees' => '0',
            'valid_from' => now()->subDay()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'source' => 'https://provider.example/paper', 'written_by' => 1, ...$instead,
        ]);
        $paper->forceFill($isApproved ? ['approved_by' => 2, 'approved_at' => now()] : [])->save();

        return $paper;
    }
}
