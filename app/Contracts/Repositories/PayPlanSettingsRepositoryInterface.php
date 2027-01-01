<?php

namespace App\Contracts\Repositories;

use App\Models\PayPlanDraft;
use App\Models\PayPlanVersion;
use Illuminate\Support\Collection;

interface PayPlanSettingsRepositoryInterface
{
    public function areThere(): bool;

    public function newest(string $market): ?PayPlanVersion;

    public function version(string $market, int $number): ?PayPlanVersion;

    /** @return Collection<int, PayPlanVersion> the newest first */
    public function versions(string $market, int $limit): Collection;

    /**
     * Writes the version after this one, or nothing where somebody else wrote it already.
     *
     * @param array<string, mixed> $content
     */
    public function publish(string $market, int $after, array $content, ?string $words, ?int $adminId): ?PayPlanVersion;

    public function draftOf(int $adminId, string $market): ?PayPlanDraft;

    /** @param array<string, mixed> $content */
    public function keepDraft(int $adminId, string $market, int $basedOn, array $content): PayPlanDraft;

    public function forgetDraft(int $adminId, string $market): void;
}
