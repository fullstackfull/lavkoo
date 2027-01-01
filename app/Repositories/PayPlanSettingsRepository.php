<?php

namespace App\Repositories;

use App\Contracts\Repositories\PayPlanSettingsRepositoryInterface;
use App\Models\PayPlanDraft;
use App\Models\PayPlanVersion;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class PayPlanSettingsRepository implements PayPlanSettingsRepositoryInterface
{
    public function __construct(private readonly PayPlanVersion $version, private readonly PayPlanDraft $draft, private readonly EngineTables $tables)
    {
    }

    public function areThere(): bool
    {
        return $this->tables->has('pay_plan_versions', 'pay_plan_drafts');
    }

    public function newest(string $market): ?PayPlanVersion
    {
        return $this->areThere() ? $this->version->newQuery()->where('market', $market)->orderByDesc('number')->first() : null;
    }

    public function version(string $market, int $number): ?PayPlanVersion
    {
        return $this->version->newQuery()->where(['market' => $market, 'number' => $number])->first();
    }

    public function versions(string $market, int $limit): Collection
    {
        return $this->version->newQuery()->where('market', $market)->orderByDesc('number')->limit($limit)->get();
    }

    public function publish(string $market, int $after, array $content, ?string $words, ?int $adminId): ?PayPlanVersion
    {
        if ((int) $this->newest(market: $market)?->number !== $after) {
            return null;
        }

        try {
            return $this->version->newQuery()->create(['market' => $market, 'number' => $after + 1, 'content' => $content, 'words' => $words, 'admin_id' => $adminId]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function draftOf(int $adminId, string $market): ?PayPlanDraft
    {
        return $this->draft->newQuery()->where(['admin_id' => $adminId, 'market' => $market])->first();
    }

    public function keepDraft(int $adminId, string $market, int $basedOn, array $content): PayPlanDraft
    {
        return $this->draft->newQuery()->updateOrCreate(['admin_id' => $adminId, 'market' => $market], ['based_on' => $basedOn, 'content' => $content]);
    }

    public function forgetDraft(int $adminId, string $market): void
    {
        $this->draft->newQuery()->where(['admin_id' => $adminId, 'market' => $market])->delete();
    }
}
