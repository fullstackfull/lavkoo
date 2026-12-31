<?php

namespace App\Services\Profiles;

use App\Models\Profile\PublicProfile;
use Closure;

/**
 * Where somebody is found outside of the shop: one address on each network of a closed list. An address is taken apart and put together again out of the network's own
 * host and the path alone, so no redirect, no mark of a campaign and no other site is ever led to.
 */
final class SocialNetworks
{
    /** The hosts of each network, the first of which every kept address begins with, and where a bare name stands on it. */
    private const KNOWN = [
        'instagram' => ['hosts' => ['www.instagram.com', 'instagram.com', 'm.instagram.com'], 'name' => '%s'],
        'tiktok' => ['hosts' => ['www.tiktok.com', 'tiktok.com', 'm.tiktok.com'], 'name' => '@%s'],
        'snapchat' => ['hosts' => ['www.snapchat.com', 'snapchat.com'], 'name' => 'add/%s'],
        'youtube' => ['hosts' => ['www.youtube.com', 'youtube.com', 'm.youtube.com'], 'name' => '@%s'],
        'x' => ['hosts' => ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com', 'mobile.twitter.com'], 'name' => '%s'],
        'facebook' => ['hosts' => ['www.facebook.com', 'facebook.com', 'm.facebook.com', 'web.facebook.com'], 'name' => '%s'],
        'threads' => ['hosts' => ['www.threads.com', 'threads.com', 'www.threads.net', 'threads.net'], 'name' => '@%s'],
        'telegram' => ['hosts' => ['t.me', 'telegram.me'], 'name' => '%s'],
        'whatsapp' => ['hosts' => ['www.whatsapp.com', 'whatsapp.com'], 'name' => null],
        'pinterest' => ['hosts' => ['www.pinterest.com', 'pinterest.com'], 'name' => '%s'],
        'linkedin' => ['hosts' => ['www.linkedin.com', 'linkedin.com'], 'name' => 'in/%s'],
    ];

    /** Paths by which a network sends its visitors on to another site. */
    private const LEADS_AWAY = ['redirect', 'l.php', 'link', 'share', 'sharer', 'sharer.php', 'intent', 'url', 'safety', 'iv', 'login', 'accounts', 'oauth'];

    private const LONGEST = 160;

    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    public function areOn(): bool
    {
        return (bool) $this->settings->get('networks.on');
    }

    /** @return list<string> the networks this shop shows */
    public function allowed(): array
    {
        return $this->settings->get('networks.which');
    }

    /** Whether what a member writes here waits for the word of the shop. */
    public function waitForTheShop(): bool
    {
        return (bool) $this->settings->get('networks.approved');
    }

    /** What a person wrote, an address or the name they have there, as the address it is kept as. Null for anything that is not on this network. */
    public static function address(string $network, string $written): ?string
    {
        $known = self::KNOWN[$network] ?? null;
        $written = trim($written);
        if ($known === null || $written === '' || mb_strlen($written) > 300) {
            return null;
        }
        if ($known['name'] !== null && preg_match('/^@?([A-Za-z0-9._\-]{2,60})$/D', $written, $called) === 1 && !in_array(strtolower($called[1]), $known['hosts'], true)) {
            return 'https://' . $known['hosts'][0] . '/' . sprintf($known['name'], $called[1]);
        }

        $parts = parse_url(preg_match('#^https?://#i', $written) === 1 ? $written : 'https://' . $written);
        $path = trim($parts['path'] ?? '', '/');
        if ($parts === false || isset($parts['user']) || isset($parts['port']) || !in_array(strtolower($parts['host'] ?? ''), $known['hosts'], true)
            || preg_match('#^[\p{L}\p{N}._@%+\-]+(/[\p{L}\p{N}._@%+\-]+)*$#Du', $path) !== 1 || strlen($path) > self::LONGEST
            || in_array(strtolower(strtok($path, '/')), self::LEADS_AWAY, true)) {
            return null;
        }
        // The one address of these networks whose person stands behind the question mark.
        if ($network === 'facebook' && strtolower($path) === 'profile.php') {
            parse_str($parts['query'] ?? '', $asked);

            return is_string($asked['id'] ?? null) && ctype_digit($asked['id']) ? 'https://' . $known['hosts'][0] . '/profile.php?id=' . $asked['id'] : null;
        }

        return 'https://' . $known['hosts'][0] . '/' . $path;
    }

    /**
     * @param array<array-key, mixed> $written network => what a person wrote
     * @return array<string, string> network => address, in the order of the list; what is empty or not on its network is left out
     */
    public static function addresses(array $written): array
    {
        $kept = [];
        foreach (ProfileSettingRegistry::NETWORKS as $network) {
            $address = is_string($written[$network] ?? null) ? self::address($network, $written[$network]) : null;
            if ($address !== null) {
                $kept[$network] = $address;
            }
        }

        return $kept;
    }

    /**
     * What a form sent, with every network it did not ask for as it stands: one the shop does not show now is not lost by it.
     *
     * @param array<array-key, mixed> $written
     * @param array<string, string>|null $now
     * @return array<string, string>|null
     */
    public function written(array $written, ?array $now): ?array
    {
        return self::addresses(array_intersect_key($written, array_flip($this->allowed())) + ($now ?? [])) ?: null;
    }

    /** @return array<string, string> what customers see of it: nothing while the shop shows none, and only the networks it allows */
    public function shownOf(PublicProfile $profile): array
    {
        return $this->areOn() && $this->settings->get('show.networks', profile: $profile)
            ? array_intersect_key(self::addresses($profile->networks ?? []), array_flip($this->allowed()))
            : [];
    }

    /** @return array<string, list<mixed>> the rules of the fields, one for each network */
    public static function rules(): array
    {
        $rules = ['networks' => ['array:' . implode(',', ProfileSettingRegistry::NETWORKS)]];
        foreach (ProfileSettingRegistry::NETWORKS as $network) {
            $rules["networks.$network"] = ['nullable', 'string', 'max:300', static function (string $field, mixed $written, Closure $fail) use ($network): void {
                if (is_string($written) && trim($written) !== '' && self::address($network, $written) === null) {
                    $fail(strtr(translate('this_is_no_address_on_a_network'), [':network' => self::called($network)]));
                }
            }];
        }

        return $rules;
    }

    public static function called(string $network): string
    {
        return match ($network) {
            'instagram' => translate('instagram'),
            'tiktok' => translate('tiktok'),
            'snapchat' => translate('snapchat'),
            'youtube' => translate('youtube'),
            'x' => translate('network_x'),
            'facebook' => translate('facebook'),
            'threads' => translate('threads'),
            'telegram' => translate('telegram'),
            'whatsapp' => translate('network_whatsapp'),
            'pinterest' => translate('pinterest'),
            'linkedin' => translate('network_linkedin'),
        };
    }
}
