<?php

namespace App\Console\Commands;

use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontTax;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Illuminate\Console\Command;

class StorefrontTaxCommand extends Command
{
    protected $signature = 'gcc:storefront:tax
        {country : the storefront, for example AE}
        {--rate=* : a tax of the storefront as name:percent, for example VAT:5; repeat it for each tax}
        {--no-tax : the storefront charges no tax: an order-wise setup with no rate}
        {--type=order_wise : order_wise (the rates given here apply to the whole order) or product_wise (the rates are set on each product)}
        {--included : the prices of the storefront already include the tax}
        {--unset : switch the storefront\'s own setup off, so that its orders carry no tax}';

    protected $description = 'Gives a storefront the tax setup its orders are taxed with. A storefront with none is taxed with nothing and never with the platform\'s Saudi setup, and it cannot sell until its tax is approved (gcc:storefront:tax-approve). The rates are the owner\'s to give for each country; this only records them. Works while the switches are off, and then nothing reads the setup yet';

    public function handle(StorefrontTaxWriter $writer, StorefrontTax $tax, StorefrontTaxApproval $approval): int
    {
        $country = strtoupper(trim((string) $this->argument('country')));
        $rates = $this->parsedRates();
        $type = (string) $this->option('type');

        $refusal = $this->refusal(country: $country, type: $type, rates: $rates, tax: $tax, writer: $writer);

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        if ($this->option('unset')) {
            $removed = $writer->switchOff(country: $country);
            $this->info($removed ? "{$country}: its own tax setup is switched off: its orders carry no tax now, and it sells only on a recorded decision that it charges none (gcc:storefront:tax-approve). The orders already placed keep the rows they were placed with." : "{$country} has no tax setup of its own: nothing to switch off.");
            $this->approvalLine(approval: $approval, country: $country);

            return self::SUCCESS;
        }

        $setup = $writer->write(country: $country, type: $type, rates: $rates ?? [], isIncluded: (bool) $this->option('included'));

        $this->info(sprintf('%s: its own tax setup is %s, %s%s.', $country, str_replace('_', ' ', $type), $this->option('included') ? 'tax included in the prices' : 'tax added to the prices', $this->describedRates(type: $type, rates: $rates ?? [])));
        $this->line(StorefrontResolver::fromConfig()->isEnabled()
            ? "The storefront reads this setup now: its orders are taxed with it (setup {$setup->id})."
            : 'The storefronts are switched off, so nothing reads this setup yet.');
        $this->approvalLine(approval: $approval, country: $country);

        return self::SUCCESS;
    }

    /** What the storefront's tax approval says once its tax has changed: a storefront whose tax is not approved cannot sell. */
    private function approvalLine(StorefrontTaxApproval $approval, string $country): void
    {
        $status = $approval->statusOf(country: $country)['status'];

        $this->line(match ($status) {
            StorefrontTaxApproval::APPROVED => "{$country}: the tax approval on record still describes it.",
            StorefrontTaxApproval::STALE => "{$country}: the tax approval on record no longer describes what it is taxed with, so it cannot sell until the tax is approved again (gcc:storefront:tax-approve {$country}).",
            default => "{$country}: it cannot sell until its tax is approved (gcc:storefront:tax-approve {$country} --decision=setup, or --decision=no_tax for a documented decision that it charges none).",
        });
    }

    /** @return list<array{name: string, rate: string}>|null null when the option was not used at all */
    private function parsedRates(): ?array
    {
        $given = (array) $this->option('rate');

        if ($given === []) {
            return null;
        }

        return array_map(static function (mixed $text): array {
            $text = (string) $text;
            $colon = strrpos($text, ':');

            return $colon === false ? ['name' => '', 'rate' => ''] : ['name' => trim(substr($text, 0, $colon)), 'rate' => trim(substr($text, $colon + 1))];
        }, $given);
    }

    /** @param list<array{name: string, rate: string}>|null $rates */
    private function refusal(string $country, string $type, ?array $rates, StorefrontTax $tax, StorefrontTaxWriter $writer): ?string
    {
        $resolver = StorefrontResolver::fromConfig();
        $given = $rates !== null || $this->option('no-tax') || $type === StorefrontTaxWriter::PRODUCT_WISE;

        return match (true) {
            StorefrontCountry::isASecondShop($country) => StorefrontCountry::refusalToFileUnder($country),
            $country === $resolver->defaultCountry() => "{$country} is the default storefront: its tax is the platform's, set in the admin panel.",
            !in_array($country, $resolver->countriesServed(), true) => "{$country} is not a configured storefront.",
            !in_array($type, StorefrontTaxWriter::TYPES, true) => 'The type must be ' . implode(' or ', StorefrontTaxWriter::TYPES) . '.',
            !$tax->tracksSetups() => 'The tax module has no system_tax_setups table.',
            (bool) $this->option('unset') && ($rates !== null || $this->option('no-tax') || $this->option('included')) => 'Give the options of a setup or --unset, not both.',
            (bool) $this->option('unset') => null,
            !$given => 'Give --rate name:percent for each tax, --no-tax, or --type=product_wise. Without one of them nothing would say what this storefront is taxed with.',
            $rates !== null && $this->option('no-tax') => 'Give --rate or --no-tax, not both.',
            $type === StorefrontTaxWriter::PRODUCT_WISE && ($rates !== null || $this->option('no-tax')) => 'A product-wise setup has its rates on each product: give no --rate and no --no-tax with it.',
            default => $writer->refusalOfTheRates(rates: $rates ?? []),
        };
    }

    /** @param list<array{name: string, rate: string}> $rates */
    private function describedRates(string $type, array $rates): string
    {
        if ($type === StorefrontTaxWriter::PRODUCT_WISE) {
            return ': the rates are set on each product';
        }

        return $rates === []
            ? ': no rate, so no tax is charged'
            : ': ' . implode(', ', array_map(static fn (array $rate): string => "{$rate['name']} {$rate['rate']}%", $rates));
    }
}
