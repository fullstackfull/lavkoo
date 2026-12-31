<?php

namespace App\Services\Approvals;

use App\Exceptions\SecondApproverReleaseRefusedException;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

/**
 * The way out for a shop that has nobody left to ask (G-14).
 *
 * A setting that asks for a second person is switched off in the panel by two people. Where one administrator is left, or where a setting was
 * stored before anything asked for a second person, there is no second one, and the shop could never change it again. Then, and only then,
 * whoever runs the server switches it off, in the name of the administrator who asked and with their reason on the audit trail: a line that
 * cannot be written takes the change back with it. While somebody else could agree in the panel, it is refused and says on which page.
 *
 * It switches off and sets no other amount, because an amount nobody can approve holds the shop's money just the same.
 */
final class SecondApproverRelease
{
    public const COMMAND = 'gcc:second-approver:switch-off';

    public function __construct(
        private readonly SecondApproverSettings $settings,
        private readonly ApprovalAccess $access,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @throws SecondApproverReleaseRefusedException when it is not switched off, with the reason in words */
    public function switchOff(string $setting, string $askedBy, string $reason): void
    {
        $asker = $this->whoAsked(askedBy: $askedBy);
        $doors = $this->settings->doorsOf(setting: $setting);
        $was = $doors === [] ? 0.0 : $this->settings->standsAt(setting: $setting);

        $refusal = match (true) {
            $doors === [] => "{$setting} does not ask for a second person. The settings that do: " . implode(', ', $this->settings->all()) . '.',
            trim($reason) === '' => 'Say why: --reason is kept on the audit trail beside the change.',
            $was <= 0.0 => "{$setting} is off already.",
            default => $this->whyThePanelIsTheWay(asker: $asker, doors: $doors),
        };

        if ($refusal !== null) {
            throw new SecondApproverReleaseRefusedException($refusal);
        }

        DB::transaction(function () use ($setting, $was, $asker, $reason): void {
            BusinessSetting::updateOrCreate(['type' => $setting], ['value' => '0']);
            $this->audit->recordOrFail(
                action: 'second_approver.switched_off_on_the_server',
                before: [$setting => $was],
                after: [$setting => 0],
                context: ['by' => 'console', 'asked_by' => (int) $asker->getKey(), 'asked_by_name' => $asker->name, 'reason' => trim($reason)],
            );
        });

        // Once more after the commit: a page read between the write and the commit would have kept the setting as it was.
        clearWebConfigCacheKeys();
    }

    private function whoAsked(string $askedBy): Admin
    {
        return (ctype_digit($askedBy) ? $this->access->activeAdministrators()->whereKey((int) $askedBy)->first() : null)
            ?? throw new SecondApproverReleaseRefusedException('Say who asked for this: --asked-by must be the id of an administrator whose account is open.');
    }

    /** @param list<Route> $doors the pages of the panel this setting is saved from */
    private function whyThePanelIsTheWay(Admin $asker, array $doors): ?string
    {
        $theirs = array_filter($doors, fn (Route $door): bool => $this->access->holdsAnyForThePlatform(admin: $asker, modules: ApprovalAccess::modulesOf(route: $door)));

        if ($theirs === []) {
            return "Admin {$asker->getKey()} ({$asker->name}) does not manage this setting in the panel, so they cannot be the one who asks.";
        }

        foreach ($theirs as $door) {
            if ($this->access->somebodyElseMayDecide(admin: $asker, modules: ApprovalAccess::modulesOf(route: $door))) {
                return "Another administrator can approve this in the panel, so change it there: {$door->uri()}.";
            }
        }

        return null;
    }
}
