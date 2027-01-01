<?php

namespace App\Services\Payments\PayPlans;

use App\Models\PayPlanMark;
use App\Services\Payments\Engine\EngineTables;
use App\Traits\FileManagerTrait;
use App\Utils\InstallationDisk;
use Illuminate\Http\UploadedFile;

/** The logos the providers give their merchants. Without a file of the provider there is none, and its name stands as text: nothing here draws an imitation. */
final class MarksOfTheProviders
{
    use FileManagerTrait;

    /** Where the logos of the ways to pay have always been, so that an installed app finds one by the name of its file. */
    private const FOLDER = 'payment_modules/gateway_image';

    public function __construct(private readonly PayPlanMark $marks, private readonly EngineTables $tables)
    {
    }

    /**
     * @param list<string> $gateways
     * @return array<string, array{light: ?string, dark: ?string}> by gateway, of those that have one
     */
    public function of(array $gateways): array
    {
        if ($gateways === [] || !$this->tables->has('pay_plan_marks')) {
            return [];
        }

        $found = [];
        foreach ($this->marks->newQuery()->whereIn('gateway', $gateways)->get() as $mark) {
            $light = self::addressOf(file: $mark->light);
            $dark = self::addressOf(file: $mark->dark);
            if ($light !== null || $dark !== null) {
                $found[$mark->gateway] = ['light' => $light ?? $dark, 'dark' => $dark ?? $light];
            }
        }

        return $found;
    }

    /**
     * The name of the file alone, for the lists that say where its folder is somewhere else.
     *
     * @param list<string> $gateways
     * @return array<string, string> by gateway, of those that have one
     */
    public function filesOf(array $gateways): array
    {
        if ($gateways === [] || !$this->tables->has('pay_plan_marks')) {
            return [];
        }

        return $this->marks->newQuery()->whereIn('gateway', $gateways)->get()
            ->mapWithKeys(static fn (PayPlanMark $mark): array => [$mark->gateway => $mark->light ?? $mark->dark])
            ->filter()->all();
    }

    public function find(string $gateway): ?PayPlanMark
    {
        return $this->tables->has('pay_plan_marks') ? $this->marks->newQuery()->where('gateway', $gateway)->first() : null;
    }

    /** A file that is not sent keeps the one that is there. */
    public function keep(string $gateway, ?UploadedFile $light, ?UploadedFile $dark, string $source, ?string $terms, ?int $adminId): PayPlanMark
    {
        $mark = $this->find(gateway: $gateway) ?? $this->marks->newInstance(['gateway' => $gateway]);
        foreach (array_filter(['light' => $light, 'dark' => $dark]) as $ground => $file) {
            $mark->{$ground} = $this->update(dir: self::FOLDER . '/', oldImage: $mark->{$ground}, format: 'webp', image: $file);
        }
        $mark->fill(['source' => $source, 'terms' => $terms, 'admin_id' => $adminId])->save();

        return $mark;
    }

    private static function addressOf(?string $file): ?string
    {
        $link = blank($file) ? null : storageLink(path: self::FOLDER, data: $file, type: InstallationDisk::name());

        return ($link['status'] ?? null) === 200 ? $link['path'] : null;
    }
}
