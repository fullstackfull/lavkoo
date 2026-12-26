<?php

namespace Lavkoo\Validation\Readers;

use App\Enums\GlobalConstant;
use App\Services\Monitoring\Panels\IntegrationsPanel;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Support\Facades\Route;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;
use ReflectionClass;

/**
 * Everyone outside the platform it speaks to.
 *
 * A payment gateway that the panel names and no address of this repository serves belongs to the Gateways add-on, which is not here: it is
 * listed, and said to be out of reach.
 */
final class Integrations
{
    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        return array_merge($this->payments(), $this->couriers(), $this->channels(), $this->messages(), $this->others(), $this->webhooks());
    }

    /** @return list<array<string, mixed>> */
    private function payments(): array
    {
        $names = array_column(GlobalConstant::GATEWAYS_PAYMENT_METHODS, 'value', 'key');
        $starts = PaymentGatewayCatalog::canonicalStartRoutes();
        $payLater = array_map(static fn (string $file): string => strtolower(basename($file, 'Provider.php')), array_filter(
            $this->tree->files('app/Services/Payments/Bnpl/Providers', 'Provider.php'),
            static fn (string $file): bool => basename($file) !== 'Provider.php',
        ));
        $addresses = array_flip(array_map(static fn ($route): string => $route->uri(), Route::getRoutes()->getRoutes()));
        $features = [];
        foreach (array_unique([...array_keys($names), ...array_keys($starts), ...GlobalConstant::DEFAULT_PAYMENT_GATEWAYS, ...$payLater]) as $key) {
            $isHere = isset($addresses[$starts[$key] ?? '']) || in_array($key, $payLater, true);
            $features[] = $this->feature('payment ' . $key, 'Payment: ' . ($names[$key] ?? Feature::words($key)), 'app/Enums/GlobalConstant.php', [
                'group' => 'payment',
                'untestable' => $isHere ? '' : 'Named in the panel; its code is in the Gateways add-on, which is not in the repository',
                'needs' => $isHere ? 'a sandbox account, or the mock of this machine' : '',
            ]);
        }
        foreach (['cash_on_delivery', 'wallet', 'loyalty_points', 'offline_payment'] as $own) {
            $features[] = $this->feature('payment ' . $own, 'Payment: ' . Feature::words($own), 'app/Services/Payments', ['group' => 'payment']);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function couriers(): array
    {
        $features = [];
        foreach (config('fulfillment.providers', []) as $key => $provider) {
            $routes = array_map(static fn (string $route): string => explode(':', $route)[0], $provider['routes'] ?? []);
            $features[] = $this->feature('courier ' . $key, 'Courier: ' . ($provider['name'] ?? $provider['label'] ?? Feature::words($key)), 'config/fulfillment.php', [
                'group' => 'shipping', 'market' => $routes === [] ? Feature::EACH_MARKET : implode(',', array_unique($routes)), 'needs' => 'a sandbox account, or the mock of this machine',
            ]);
        }
        foreach (['inhouse_delivery_man', 'third_party_by_hand', 'flat_rate', 'free_over_amount', 'per_category', 'per_product'] as $own) {
            $features[] = $this->feature('courier ' . $own, 'Shipping: ' . Feature::words($own), 'app/Services/Shipping', ['group' => 'shipping']);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function channels(): array
    {
        $features = [];
        foreach (config('sales_channels.connectors', []) as $channel => $class) {
            $features[] = $this->feature('channel ' . $channel, 'Sales channel: ' . ucfirst($channel), str_replace(['App\\', '\\'], ['app/', '/'], $class) . '.php', ['group' => 'marketplace', 'needs' => 'a sandbox account, or the mock of this machine']);
        }
        $features[] = $this->feature('accounting odoo', 'Accounting: Odoo', 'app/Services/Accounting/Odoo', ['group' => 'accounting', 'needs' => 'an Odoo of its own for tests, or the mock of this machine']);

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function messages(): array
    {
        $features = [];
        preg_match_all('/function (\w+)\(\s*\$receiver\s*,\s*\$otp/', $this->tree->read('app/Traits/SmsGateway.php') . $this->tree->read('app/Utils/SMSModule.php'), $providers);
        foreach (array_diff(array_unique($providers[1]), ['send']) as $provider) {
            $features[] = $this->feature('sms ' . $provider, 'SMS: ' . Feature::words($provider), 'app/Traits/SmsGateway.php', ['group' => 'messages', 'needs' => 'a test account of the provider']);
        }
        $features[] = $this->feature('whatsapp zender', 'WhatsApp: Zender', 'app/Services/ZenderOtpService.php', ['group' => 'messages', 'needs' => 'a test account of the provider']);
        $features[] = $this->feature('chat chatwoot', 'Live chat: Chatwoot', 'app/Services/ChatwootService.php', ['group' => 'messages', 'needs' => 'a test account of the provider']);

        return $features;
    }

    /** @return list<array<string, mixed>> what the monitoring page lists as every call the shop makes outside, and the tags put on the pages */
    private function others(): array
    {
        $features = [];
        foreach ((new ReflectionClass(IntegrationsPanel::class))->getConstant('CATALOGUE') as $entry) {
            if (!in_array($entry['key'], ['payment_gateways', 'sms', 'sslcommerz_library'], true)) {
                $features[] = $this->feature('service ' . $entry['key'], Feature::words($entry['name']), strtok($entry['seam'], ':, '), ['group' => $entry['category'], 'needs' => 'a test account of the provider']);
            }
        }
        preg_match('/\$analyticScriptsTypes = \[([^\]]+)\]/', $this->tree->read('app/Http/Controllers/Admin/Settings/BusinessSettingsController.php'), $tags);
        preg_match_all('/\'(\w+)\'/', $tags[1] ?? '', $tags);
        foreach ($tags[1] as $tag) {
            $features[] = $this->feature('tag ' . $tag, 'Tracking tag: ' . Feature::words($tag), 'app/Http/Controllers/Admin/Settings/BusinessSettingsController.php', ['group' => 'analytics', 'market' => Feature::EACH_MARKET]);
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function webhooks(): array
    {
        $features = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^api/.*(webhook|notifications?/\{provider\}|bnpl)#', $route->uri()) && in_array('POST', $route->methods(), true) && !str_contains($route->uri(), 'seller')) {
                $features[] = $this->feature('webhook ' . $route->uri(), 'Webhook: ' . $route->uri(), Routes::keyOf($route), ['group' => 'webhook', 'role' => 'outside system']);
            }
        }
        $features[] = $this->feature('webhook to sellers', 'Webhooks sent to a seller\'s own system', 'app/Jobs/DeliverSellerWebhook.php', ['group' => 'webhook', 'role' => 'outside system']);

        return $features;
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function feature(string $key, string $name, string $source, array $facts): array
    {
        return Feature::of(kind: 'integration', surface: 'platform', key: $key, name: $name, source: $source, facts: $facts);
    }
}
