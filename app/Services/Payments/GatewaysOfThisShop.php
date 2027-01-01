<?php

namespace App\Services\Payments;

use Illuminate\Container\Attributes\Singleton;
use RuntimeException;

/**
 * The gateways some shops have and others do not. Their code is the same everywhere; a shop that does not name one in its own file, which is never carried to
 * another shop, has no connector of it, no account and no row in any list. To be named here switches nothing on.
 */
#[Singleton]
final class GatewaysOfThisShop
{
    /** In the folder scripts/ci/drift-from-the-core.php names as never carried. */
    public const FILE = 'database/data/only-in-this-shop/gateways.json';

    /** @var list<string>|null */
    private ?array $keys = null;

    private readonly string $file;

    public function __construct(?string $file = null)
    {
        $this->file = $file ?? base_path(self::FILE);
    }

    public function has(string $gateway): bool
    {
        return in_array($gateway, $this->all(), true);
    }

    /**
     * @param array<string, class-string> $connectors the connector of each gateway
     * @return list<class-string>
     */
    public function connectors(array $connectors): array
    {
        return array_values(array_intersect_key($connectors, array_flip($this->all())));
    }

    /** @return list<string> */
    public function all(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        if (!is_file($this->file)) {
            return $this->keys = [];
        }
        $said = json_decode((string) file_get_contents($this->file), true);
        if (!is_array($said) || !is_array($said['gateways'] ?? null)) {
            throw new RuntimeException('The file of the gateways of this shop cannot be read.');
        }

        return $this->keys = array_values(array_unique(array_filter($said['gateways'], is_string(...))));
    }
}
