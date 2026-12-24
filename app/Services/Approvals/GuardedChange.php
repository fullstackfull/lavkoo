<?php

namespace App\Services\Approvals;

/**
 * One change a second person may be asked about: what it is, who may agree to it, and what of it a person may read.
 *
 * `content` and `facts` are kept apart on purpose. The content is everything the change is made of, secrets included; it goes into the
 * fingerprint and nowhere else. The facts are what the inbox shows, and whoever builds one puts in it only what may be read there.
 */
final readonly class GuardedChange
{
    /**
     * @param string $operation the route or the command that makes the change, so an approval of one is never an approval of another
     * @param array<string|int, mixed> $content everything that decides what is written
     * @param array<string, mixed> $facts what the person who decides is shown
     * @param list<string> $permissions the modules of the action itself: holding any one of them is holding the action's module
     * @param string|null $country the market the change belongs to, or null when it belongs to the whole platform
     * @param array{type: string, id: int|string}|null $subject
     */
    public function __construct(
        public GuardedAction $action,
        public string $operation,
        public array $content,
        public array $facts,
        public array $permissions,
        public ?string $country = null,
        public ?array $subject = null,
        public ?float $amount = null,
        public ?string $currency = null,
    ) {
    }
}
