<?php

namespace Tests\Feature\Notifications;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * A shop that only ever switched its mail server off keeps nothing of it but that, and the screen where it is set up answered 500 for want of
 * the name. The two settings are completed where the screen reads them, so what is tried here are those lines of it.
 */
class AMailServerThatWasNeverSetUpOpensItsScreenTest extends TestCase
{
    public function test_a_setting_that_holds_only_its_switch_is_completed(): void
    {
        $screen = (string) file_get_contents(resource_path('views/admin-views/third-party/mail/index.blade.php'));

        foreach (['data_smtp', 'data_sendgrid'] as $setting) {
            preg_match_all("/\\$$setting\\['(\w+)'\\]/", $screen, $read);
            $this->assertSame(1, preg_match("/@php\(\\$$setting = .*$/m", $screen, $completes));

            $drawn = Blade::render("$completes[0]\n" . '@json($' . $setting . ')', [$setting => ['status' => 0]], deleteCachedView: true);

            $this->assertSame([], array_diff(array_unique($read[1]), array_keys(json_decode($drawn, true))), $setting);
            $this->assertSame(0, json_decode($drawn, true)['status']);
        }
    }
}
