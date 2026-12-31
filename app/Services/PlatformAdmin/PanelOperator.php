<?php

namespace App\Services\PlatformAdmin;

/** The main administrator who changes the access of the phone on the page of the panel: what {@see ConsoleOperator} is for a command on the server. */
final readonly class PanelOperator
{
    public function __construct(public int $adminId, public ?string $ip = null)
    {
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    public function auditContext(array $extra = []): array
    {
        return ['source' => 'panel', 'operator' => ['admin_id' => $this->adminId, 'ip' => $this->ip]] + $extra;
    }

    /**
     * The context of a line, of whoever made the change: the administrator of the panel, or the operator of the server where none is named.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    public static function contextOf(?self $operator, array $extra = []): array
    {
        return $operator?->auditContext(extra: $extra) ?? ConsoleOperator::auditContext(extra: $extra);
    }
}
