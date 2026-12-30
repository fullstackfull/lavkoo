<?php

namespace Modules\AI\app\Services;

use App\Services\Platform\Policy;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Exceptions\UsageLimitException;
use Modules\AI\app\Models\AISetting;
use Modules\AI\app\Models\AISettingLog;
use Modules\AI\app\Utils\CurrentAuthUser;

/**
 * How much may be written with the shop's key, by one account and by the whole shop, in one month.
 *
 * A use is counted before the provider is asked and given back when the provider fails, so requests sent at once cannot pass the limit together.
 */
class AIUsageManagerService
{
    /** The operating rule that says how many answers the shop pays for in a month. Nought is no limit. */
    public const ANSWERS_OF_THE_SHOP = 'ai_answers_of_the_shop_in_a_month';

    public const THE_SHOP = 'shop';

    public function __construct(private readonly Policy $policy)
    {
    }

    /** @throws UsageLimitException */
    public function reserve(AISetting $provider, bool $withPicture, string $section): ReservedUse
    {
        $id = CurrentAuthUser::id();
        if (!$id) {
            throw new UsageLimitException('Text generation limit reached for this account.');
        }
        $use = new ReservedUse(kind: CurrentAuthUser::kind(), id: $id, month: $this->month(), withPicture: $withPicture, section: $section);

        $this->openTheLine(kind: self::THE_SHOP, id: 0, month: $use->month);
        $this->openTheLine(kind: $use->kind, id: $use->id, month: $use->month);

        DB::transaction(function () use ($provider, $use): void {
            $shop = $this->line(kind: self::THE_SHOP, id: 0, month: $use->month, held: true);
            $own = $this->line(kind: $use->kind, id: $use->id, month: $use->month, held: true);

            $this->refuseTheShopPastItsLimit(shop: $shop);
            if ($use->kind !== CurrentAuthUser::ADMIN) {
                $this->checkUsageLimits(log: $own, provider: $provider, withPicture: $use->withPicture);
                $own->limit_at_time = $this->getTextGenerateLimit($provider);
            }

            $this->count(log: $shop, use: $use, by: 1);
            $this->count(log: $own, use: $use, by: 1);
        });

        return $use;
    }

    /** The provider wrote nothing: the use is taken off the month it was counted in. */
    public function giveBack(ReservedUse $use): void
    {
        DB::transaction(function () use ($use): void {
            foreach ([[self::THE_SHOP, 0], [$use->kind, $use->id]] as [$kind, $id]) {
                $this->count(log: $this->line(kind: $kind, id: $id, month: $use->month, held: true), use: $use, by: -1);
            }
        });
    }

    public function getGenerateRemainingCount(): int
    {
        $actorId = CurrentAuthUser::id();
        $activeProvider = AISetting::first();
        if (!$actorId || CurrentAuthUser::isAdmin() || !$activeProvider) {
            return 0;
        }

        $used = (int) $this->line(kind: CurrentAuthUser::kind(), id: $actorId, month: $this->month())?->total_generated_count;
        $left = $this->getTextGenerateLimit($activeProvider) - $used;
        if ($this->limitOfTheShop() > 0) {
            $left = min($left, $this->limitOfTheShop() - (int) $this->line(kind: self::THE_SHOP, id: 0, month: $this->month())?->total_generated_count);
        }

        return max(0, $left);
    }

    /** @throws UsageLimitException */
    private function checkUsageLimits(AISettingLog $log, AISetting $provider, bool $withPicture): void
    {
        if ($withPicture && $log->total_image_generated_count >= $this->getImageUploadLimit($provider)) {
            throw new UsageLimitException('Image upload limit reached for this account.');
        }
        if (!$withPicture && $log->total_generated_count >= $this->getTextGenerateLimit($provider)) {
            throw new UsageLimitException('Text generation limit reached for this account.');
        }
    }

    /** @throws UsageLimitException */
    private function refuseTheShopPastItsLimit(AISettingLog $shop): void
    {
        if ($this->limitOfTheShop() > 0 && $shop->total_generated_count >= $this->limitOfTheShop()) {
            throw new UsageLimitException(translate('the_shop_has_had_written_all_it_allows_for_this_month'));
        }
    }

    private function limitOfTheShop(): int
    {
        return $this->policy->int(self::ANSWERS_OF_THE_SHOP);
    }

    private function getTextGenerateLimit(AISetting $provider): int
    {
        if (config('app.mode') == 'demo') {
            return 10;
        }

        return (int) (CurrentAuthUser::isCustomer() ? $provider->customer_generate_limit : $provider->generate_limit);
    }

    private function getImageUploadLimit(AISetting $provider): int
    {
        if (config('app.mode') == 'demo') {
            return 10;
        }

        return (int) (CurrentAuthUser::isCustomer() ? $provider->customer_image_upload_limit : $provider->image_upload_limit);
    }

    private function month(): string
    {
        return now()->format('Y-m');
    }

    private function openTheLine(string $kind, int $id, string $month): void
    {
        AISettingLog::query()->insertOrIgnore([
            'actor_type' => $kind, 'seller_id' => $id, 'month' => $month,
            'total_generated_count' => 0, 'total_image_generated_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function line(string $kind, int $id, string $month, bool $held = false): ?AISettingLog
    {
        return AISettingLog::query()->where(['actor_type' => $kind, 'seller_id' => $id, 'month' => $month])
            ->when($held, static fn ($query) => $query->lockForUpdate())->first();
    }

    private function count(?AISettingLog $log, ReservedUse $use, int $by): void
    {
        if (!$log) {
            return;
        }

        $sections = $log->section_usage ?? [];
        $sections[$use->section] = max(0, ($sections[$use->section] ?? 0) + $by);
        $log->section_usage = $sections;
        $log->total_generated_count = max(0, $log->total_generated_count + $by);
        if ($use->withPicture) {
            $log->total_image_generated_count = max(0, $log->total_image_generated_count + $by);
        }
        $log->save();
    }
}
