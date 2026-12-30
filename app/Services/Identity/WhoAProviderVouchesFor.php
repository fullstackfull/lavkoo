<?php

namespace App\Services\Identity;

use App\Exceptions\ProviderRefusedException;
use App\Models\BusinessSetting;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * Whom Google, Facebook or Apple vouches for when an app signs somebody in with them, and whether it did so for this shop.
 *
 * Apple gives the code to the shop's own client and to no other. The two others give the app a token, which names the client it was made for: once the
 * shop has entered the clients of its own apps ({@see APP_CLIENTS}, on the page of the social sign-ins), a token made for any other is refused. Until
 * then every token the provider knows is taken as before, because refusing them would lock out the apps that are installed; the page and the
 * monitoring say so ({@see housesThatDoNotAskForWhom()}).
 */
class WhoAProviderVouchesFor
{
    /** The client ids of the shop's own apps, beside the one of the website in the same entry of `social_login`. */
    public const APP_CLIENTS = 'app_client_ids';

    private const GOOGLE = 'google';

    private const FACEBOOK = 'facebook';

    private const APPLE = 'apple';

    /** Their tokens name the client they were made for. */
    public const HOUSES_THAT_NAME_THE_APP = [self::GOOGLE, self::FACEBOOK];

    /** An answer that says no is an answer; one that does not come is not waited for longer than this. */
    private const SECONDS = 15;

    /**
     * @return array<string, mixed> what the provider says of the person: `email`, `name`, and `sub` or `id`
     * @throws ProviderRefusedException when it vouches for nobody, for somebody else, or for another shop's app
     */
    public function ask(string $medium, #[SensitiveParameter] string $token, string $uniqueId): array
    {
        if (!self::isOffered($medium)) {
            throw new ProviderRefusedException("$medium is not offered");
        }

        try {
            $person = match ($medium) {
                self::GOOGLE => $this->google(token: $token),
                self::FACEBOOK => $this->facebook(token: $token, uniqueId: $uniqueId),
                self::APPLE => $this->apple(code: $uniqueId),
            };
        } catch (ProviderRefusedException $refused) {
            throw $refused;
        } catch (Throwable $failure) {
            // Its message holds the address that was asked, and that one holds the token.
            throw new ProviderRefusedException("$medium did not answer as expected: " . $failure::class);
        }

        if (empty($person['email']) || !is_string($person['email']) || self::saysItIsNotVerified($person)) {
            throw new ProviderRefusedException("$medium vouches for no address");
        }

        return $person;
    }

    /** @return list<string> the houses whose button is on the door and that do not say yet for which apps their tokens count */
    public static function housesThatDoNotAskForWhom(): array
    {
        return array_values(array_filter(
            self::HOUSES_THAT_NAME_THE_APP,
            static fn (string $medium): bool => (int) (loginConfigList(key: 'social_media_for_login')[$medium] ?? 0) === 1
                && (int) (loginConfigList(key: 'login_options')['social_login'] ?? 0) === 1
                && self::clientsOfTheApps($medium) === [],
        ));
    }

    /** @return list<string> */
    public static function listed(?string $written): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', (string) $written, flags: PREG_SPLIT_NO_EMPTY)));
    }

    /** Only a house the shop has said no to is refused: an installation whose setting was never saved offers what it always did. */
    private static function isOffered(string $medium): bool
    {
        return (int) (loginConfigList(key: 'login_options')['social_login'] ?? 1) === 1
            && (int) (loginConfigList(key: 'social_media_for_login')[$medium] ?? 1) === 1;
    }

    /** @return array<string, mixed> */
    private function google(string $token): array
    {
        $this->refuseUnlessMadeForUs(medium: self::GOOGLE, madeFor: function () use ($token): array {
            $answer = $this->get(url: 'https://oauth2.googleapis.com/tokeninfo', query: ['access_token' => $token]);

            return [$answer['aud'] ?? null, $answer['azp'] ?? null];
        });

        return $this->get(url: 'https://www.googleapis.com/oauth2/v3/userinfo', query: ['access_token' => $token]);
    }

    /** @return array<string, mixed> */
    private function facebook(string $token, string $uniqueId): array
    {
        $this->refuseUnlessMadeForUs(medium: self::FACEBOOK, madeFor: fn (): array => [$this->get(url: 'https://graph.facebook.com/app', query: ['access_token' => $token])['id'] ?? null]);

        $person = $this->get(url: 'https://graph.facebook.com/me', query: ['access_token' => $token, 'fields' => 'id,name,email']);
        if (!hash_equals((string) ($person['id'] ?? ''), $uniqueId)) {
            throw new ProviderRefusedException('facebook vouches for somebody else');
        }

        return $person;
    }

    /** @return array<string, mixed> */
    private function apple(string $code): array
    {
        $client = json_decode((string) BusinessSetting::query()->where('type', 'apple_login')->first()?->value, true)[0];
        $answer = Http::asForm()->timeout(self::SECONDS)->post('https://appleid.apple.com/auth/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $client['redirect_url'] ?? 'www.example.com/apple-callback',
            'client_id' => $client['client_id'],
            'client_secret' => JWT::encode(
                payload: ['iss' => $client['team_id'], 'iat' => now()->timestamp, 'exp' => now()->addDays(60)->timestamp, 'aud' => 'https://appleid.apple.com', 'sub' => $client['client_id']],
                key: file_get_contents(dynamicStorage(path: 'storage/app/public/apple-login/' . $client['service_file'])),
                alg: 'ES256',
                keyId: $client['key_id'],
            ),
        ]);

        return json_decode(JWT::urlsafeB64Decode(explode('.', $answer['id_token'])[1]), true);
    }

    /** @param callable(): list<string|null> $madeFor who the provider says the token was made for: asked only where the shop said which clients are its own */
    private function refuseUnlessMadeForUs(string $medium, callable $madeFor): void
    {
        $ours = self::clientsOfTheApps($medium);
        if ($ours === []) {
            return;
        }

        $ours[] = (string) (self::entryOf($medium)['client_id'] ?? '');
        if (array_intersect(array_filter(array_map('strval', $madeFor())), $ours) === []) {
            throw new ProviderRefusedException("a token of $medium that was made for another app");
        }
    }

    /** @return array<string, mixed> */
    private function get(string $url, array $query): array
    {
        $answer = app(Client::class)->request('GET', $url, ['query' => $query, 'timeout' => self::SECONDS]);

        return json_decode($answer->getBody()->getContents(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Google names it `email_verified` or `verified_email`, as a boolean or as a word. Facebook gives out no address that is not verified. */
    private static function saysItIsNotVerified(array $person): bool
    {
        $said = $person['email_verified'] ?? $person['verified_email'] ?? true;

        return filter_var($said, FILTER_VALIDATE_BOOLEAN) === false;
    }

    /** @return list<string> */
    private static function clientsOfTheApps(string $medium): array
    {
        return self::listed(self::entryOf($medium)[self::APP_CLIENTS] ?? null);
    }

    /** @return array<string, mixed> */
    private static function entryOf(string $medium): array
    {
        return collect(webConfigList(name: 'social_login'))->firstWhere('login_medium', $medium) ?? [];
    }
}
