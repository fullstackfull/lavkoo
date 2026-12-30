<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\ProviderConnectionManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesAnApplicationKeyOfItsOwn;

/** The keys of a carrier are one ciphertext. A save nobody typed a key in leaves it letter for letter, also when it does not open with the APP_KEY of today. */
class ASavedCarrierPageLeavesItsKeysAsTheyLieTest extends AdminPagesTestCase
{
    use UsesAnApplicationKeyOfItsOwn;

    public function test_the_ciphertext_moves_only_when_a_key_is_typed_and_an_unreadable_one_is_carried_along(): void
    {
        $asItLay = $this->stored();
        $keyOfThatDay = config('app.key');

        $this->savePage();
        $this->assertSame($asItLay, $this->stored());

        $this->useAnApplicationKeyOfItsOwn();
        $keyOfToday = config('app.key');
        $this->savePage();
        $connections = app(ProviderConnectionManager::class);
        $connections->putRuntimeSecret(provider: ProviderCode::M5azn, key: 'access_token', value: null);
        $this->assertSame($asItLay, $this->stored());

        $this->savePage(form: ['password' => 'typed-anew']);
        $this->assertSame([null, 'typed-anew'], [$this->secret('email'), $this->secret('password')]);

        $this->useTheApplicationKey(key: $keyOfToday, previous: [$keyOfThatDay]);
        $this->assertSame([self::SECRETS['m5azn_email'], 'typed-anew'], [$this->secret('email'), $this->secret('password')]);
    }

    private function savePage(array $form = []): void
    {
        $this->post(route('admin.fulfillment-providers.update', ['provider' => 'm5azn']), $form + ['enabled' => 1, 'dry_run' => 1, 'base_url' => 'https://m5azn.ae'])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    private function stored(): string
    {
        return (string) DB::table('integration_settings')->where('provider', 'm5azn')->value('credentials');
    }

    private function secret(string $name): ?string
    {
        return app(ProviderConnectionManager::class)->config(ProviderCode::M5azn)->secret($name) ?: null;
    }
}
