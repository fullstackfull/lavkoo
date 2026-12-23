<?php

namespace Tests\Support;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Models\Admin;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\GatewayAccountRegistry;

/**
 * An operator who types new credentials over those of a gateway account, at either of the two doors to its one writer: the panel's page and the
 * command at the server's prompt.
 *
 * The admin shell and the licence check are stood down, as every test of this panel stands them down. The page's own route is what is driven, and an
 * administrator (id 1) has to be there to drive it.
 */
trait ReplacesTheMerchantOfAnAccount
{
    protected const THE_PANEL = 'the panel';

    protected const THE_COMMAND = 'the command';

    /** @return array<string, array{string}> */
    public static function eachDoor(): array
    {
        return [self::THE_PANEL => [self::THE_PANEL], self::THE_COMMAND => [self::THE_COMMAND]];
    }

    /**
     * @param array<string, string> $typed    the new credentials, by name
     * @param string|null           $merchant whose they are, or null for an operator who does not say
     * @param string|null           $refusedAtThePrompt what the command is meant to say in place of asking for a credential, or null when it asks
     *
     * @return array{changed: bool, told: string} whether the change was made, and what the page says
     */
    protected function theOperatorTypes(
        string $door,
        PaymentGatewayAccount $account,
        array $typed,
        ?string $merchant = null,
        ?string $refusedAtThePrompt = null,
    ): array {
        app(GatewayAccountRegistry::class)->flush();

        $answer = $door === self::THE_PANEL
            ? $this->onThePage(account: $account, typed: $typed, merchant: $merchant)
            : $this->atThePrompt(account: $account, typed: $typed, merchant: $merchant, refusal: $refusedAtThePrompt);

        app(GatewayAccountRegistry::class)->flush();

        return $answer;
    }

    /** @param array<string, string> $typed @return array{changed: bool, told: string} */
    private function onThePage(PaymentGatewayAccount $account, array $typed, ?string $merchant): array
    {
        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin')
            ->put(route('admin.third-party.payment-method.accounts.update', ['account' => $account->id]), array_filter([
                'label' => (string) $account->label,
                'secrets' => $typed,
                'merchant' => $merchant,
            ], static fn (mixed $field): bool => $field !== null))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $toast = collect(session('laravel-toaster-magic::messages'))->last();

        return ['changed' => ($toast['type'] ?? null) === 'success', 'told' => (string) ($toast['message'] ?? '')];
    }

    /** @param array<string, string> $typed @return array{changed: bool, told: string} */
    private function atThePrompt(PaymentGatewayAccount $account, array $typed, ?string $merchant, ?string $refusal): array
    {
        $command = $this->artisan('gcc:payment-account:upsert', array_filter([
            'country' => $account->storefront_country,
            'gateway' => $account->gateway,
            'environment' => $account->environment,
            '--secrets' => implode(',', array_keys($typed)),
            '--merchant' => $merchant,
            '--account' => $account->isReplaced() ? (string) $account->id : null,
        ], static fn (?string $option): bool => $option !== null));

        if ($refusal !== null) {
            $command->expectsOutputToContain($refusal);
        }

        // A question that is not expected fails the test, so a command that is refused is seen to have asked for nothing.
        foreach ($refusal === null ? $typed : [] as $name => $value) {
            $command->expectsQuestion($name . ' (hidden; leave empty to keep the stored one)', $value);
        }

        return ['changed' => $command->run() === 0, 'told' => ''];
    }
}
