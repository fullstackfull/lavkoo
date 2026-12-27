<?php

namespace App\Console\Commands;

use App\Services\Storefront\LifecycleActor;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontLaunchChecks;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class StorefrontLifecycleCommand extends Command
{
    /** What each unmet prerequisite needs, in the words of the command that records it. */
    private const HOW_TO_MEET = [
        StorefrontPreflight::LEGAL_TEXTS => 'publish and approve every required legal text in the admin panel (approved by someone other than its author)',
        StorefrontPreflight::LEGAL_REVIEW => 'record the independent review: php artisan gcc:storefront:legal-review',
        StorefrontPreflight::CURRENCY => 'give the storefront the currency it trades in: php artisan gcc:storefront:money',
        StorefrontPreflight::LEGAL_ENTITY => 'register the selling company of the storefront: php artisan gcc:legal-entity:upsert',
        StorefrontPreflight::TAX => 'approve its tax setup, or record that it charges none: php artisan gcc:storefront:tax-approve',
        StorefrontPreflight::PAYMENT_ACCOUNT => 'switch on a gateway that can take this market\'s currency and is confirmed for it, with its credentials saved under the mode it runs in',
        StorefrontPreflight::CATALOGUE => 'give the storefront at least one product a customer of it could buy: php artisan gcc:catalog:copy-to-country',
        StorefrontPreflight::THEME => 'publish a theme for the storefront, or for the default storefront it falls back to, in the theme builder',
        StorefrontPreflight::SHIPPING => 'give the storefront a shipping method of its own, in its own money, in the shipping settings: it reads no other market\'s',
        StorefrontPreflight::WAREHOUSE => 'give the market a shelf of its own: php artisan channels:inventory:ensure-market-locations --market=<code> --apply',
    ];

    protected $signature = 'gcc:storefront:state
        {country? : the storefront, for example KW; with none, status reports every configured storefront}
        {action=status : status, ready, activate, pause or resume}
        {--as= : the employee making the change: an admin id or e-mail. Asked for while GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE is on, and then --by is ignored}
        {--by= : the person with the authority who makes the change (ignored once --as is asked for)}
        {--reason= : why the change is made}
        {--reference= : where the approval is written down: the decision, the ticket or the minutes (activate)}
        {--mode= : how a paused storefront is stopped: browse_only, maintenance or redirect (pause)}
        {--message= : what its customers are told (pause)}
        {--until= : when the stop is expected to end, as YYYY-MM-DD HH:MM in UTC (pause)}';

    protected $description = 'The lifecycle of a storefront: draft, ready, active, paused. status is read-only and says what each storefront still needs before it can sell (it exits 1 while one is blocked); ready, activate, pause and resume record a decision of the person who makes it, with an audit line. Works while the switches are off, and then nothing reads the state yet';

    public function handle(StorefrontLifecycle $lifecycle, StorefrontPreflight $preflight, StorefrontLaunchChecks $checks, LifecycleActor $actor): int
    {
        $action = strtolower(trim((string) $this->argument('action')));
        $country = $this->argument('country') === null ? null : strtoupper(trim((string) $this->argument('country')));

        // `status` is never gated: it reads and writes nothing, and an operator who cannot see what a market still needs cannot fix it.
        if ($action === 'status') {
            return $this->report(lifecycle: $lifecycle, preflight: $preflight, checks: $checks, country: $country);
        }

        if ($country === null) {
            $this->error("Say which storefront: php artisan gcc:storefront:state KW {$action}");

            return self::FAILURE;
        }

        try {
            // WHO is making this change, before anything is changed: with the gate open, an employee of the panel who holds the lifecycle
            // permission, and `--by` is then ignored exactly as the form's typed name is. With it closed -- how the platform ships -- this
            // answers `--by` and nothing else happens. The refusals arrive here as the same RuntimeException the steps themselves throw,
            // so a refused change prints one line and writes nothing.
            $person = $actor->forTheConsole(named: $this->option('as'), typedBy: $this->text(option: 'by'), country: $country);

            $record = $this->change(lifecycle: $lifecycle, action: $action, country: $country, person: $person);
        } catch (InvalidArgumentException|RuntimeException $failure) {
            $this->error($failure->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('%s is now %s%s.', $country, $record['state'], $record['mode'] === null ? '' : " ({$record['mode']})"));

        if (!StorefrontResolver::fromConfig()->isEnabled()) {
            $this->line('Storefronts are off (GCC_STOREFRONTS_ENABLED): nothing reads this yet.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function change(StorefrontLifecycle $lifecycle, string $action, string $country, string $person): array
    {
        return match ($action) {
            'ready' => $lifecycle->markReady(country: $country, by: $person, reason: $this->text(option: 'reason')),
            'activate' => $lifecycle->activate(country: $country, by: $person, reference: $this->text(option: 'reference'), reason: $this->text(option: 'reason')),
            'pause' => $lifecycle->pause(country: $country, mode: $this->text(option: 'mode'), by: $person, reason: $this->text(option: 'reason'), message: $this->option('message'), until: $this->option('until')),
            'resume' => $lifecycle->resume(country: $country, by: $person, reason: $this->text(option: 'reason')),
            default => throw new InvalidArgumentException("Unknown action [{$action}]: status, ready, activate, pause or resume."),
        };
    }

    private function report(StorefrontLifecycle $lifecycle, StorefrontPreflight $preflight, StorefrontLaunchChecks $checks, ?string $country): int
    {
        $resolver = StorefrontResolver::fromConfig();
        $countries = $country === null ? $resolver->configuredCountries() : [$country];

        $this->line('Storefronts: ' . ($resolver->isEnabled() ? 'on' : 'off') . ' (GCC_STOREFRONTS_ENABLED); while they are off nothing reads the state of a storefront.');

        $blocked = false;

        foreach ($countries as $code) {
            if (!in_array($code, $resolver->configuredCountries(), true)) {
                $this->error("{$code} is not a configured storefront.");

                return self::FAILURE;
            }

            $blocked = $this->reportOne(lifecycle: $lifecycle, preflight: $preflight, checks: $checks, resolver: $resolver, code: $code) || $blocked;
        }

        return $blocked ? self::FAILURE : self::SUCCESS;
    }

    /** Whether the storefront is blocked: something it needs before it can sell is not met. */
    private function reportOne(StorefrontLifecycle $lifecycle, StorefrontPreflight $preflight, StorefrontLaunchChecks $checks, StorefrontResolver $resolver, string $code): bool
    {
        $status = $lifecycle->statusOf($code);
        $unmet = $preflight->unmet(country: $code, currencyCode: $resolver->currencyOf($code));

        $this->line(sprintf(
            '%s: %s%s%s',
            $code,
            $status['state'],
            $status['mode'] === null ? '' : " ({$status['mode']})",
            $code === $resolver->defaultCountry() ? ' (the storefront the platform started with: active without a record)' : '',
        ));
        $this->reportItsCountry(code: $code);

        if ($status['changed_by'] !== null) {
            $this->line(sprintf('  last change: %s, %s, because %s%s', $status['changed_by'], $status['changed_at'] ?? 'at an unknown time', $status['reason'] ?? '?', $status['reference'] === null ? '' : " (approval: {$status['reference']})"));
        }

        if ($status['message'] !== null) {
            $this->line("  message for its customers: {$status['message']}");
        }

        // Over the PREFLIGHT's own list, never over the list above: this loop read `HOW_TO_MEET` and that list named five of the six
        // prerequisites, so a market blocked on its payment account was reported as blocked with every line it printed reading "ok".
        // A prerequisite with no words here is still printed, named, rather than being left out of the report.
        foreach ($preflight->prerequisites(country: $code) as $prerequisite) {
            $this->line(in_array($prerequisite, $unmet, true)
                ? sprintf('  %-13s UNMET  %s', $prerequisite, self::HOW_TO_MEET[$prerequisite] ?? 'no instruction is recorded for this prerequisite')
                : sprintf('  %-13s ok', $prerequisite));
        }

        $this->reportAdvisory(checks: $checks, code: $code);

        return $unmet !== [];
    }

    /** Where a second shop stands, and an entry that names a country nothing reads. A country's own shop, which is every storefront there is without one, adds no line. */
    private function reportItsCountry(string $code): void
    {
        $namedInVain = StorefrontCountry::namedInVainBy($code);

        if ($namedInVain !== null) {
            $this->warn("  its entry names the country {$namedInVain}, and nothing reads it: a second shop has a code from XA to XZ and names a configured country of the same currency");
        }

        if (StorefrontCountry::isASecondShop($code)) {
            $this->line(sprintf('  a second shop in %s: its addresses, company, tax, gateways, wallet and points are that country\'s', StorefrontCountry::of($code)));
        }
    }

    private function reportAdvisory(StorefrontLaunchChecks $checks, string $code): void
    {
        $found = $checks->of($code);

        if (($found['free_shipping_products'] ?? 0) > 0) {
            $this->line(sprintf('  advisory: %d products ship free because no shipping cost was typed for them', $found['free_shipping_products']));
        }

        if (($found['seller_products'] ?? 0) > 0) {
            $this->line(sprintf('  advisory: %d products of sellers who were not given this market (gcc:seller-market:assign)', $found['seller_products']));
        }

        if ($found['invoice_series_shared_with'] !== []) {
            $this->line(sprintf(
                '  advisory: its company shares its invoice series with the company of %s, so their invoices would be numbered in one sequence:'
                    . ' php artisan gcc:legal-entity:upsert',
                implode(', ', $found['invoice_series_shared_with']),
            ));
        }
    }

    private function text(string $option): string
    {
        return (string) $this->option($option);
    }
}
