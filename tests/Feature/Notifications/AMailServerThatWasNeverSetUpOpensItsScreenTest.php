<?php

namespace Tests\Feature\Notifications;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A shop that only ever switched its mail server off keeps nothing of it but that, and the screen where it is set up answered 500 for want of
 * the name. The two settings are completed where the screen reads them, so what is tried here are those lines of it and the two forms that are drawn from them.
 */
class AMailServerThatWasNeverSetUpOpensItsScreenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Cache::flush();
    }

    public function test_a_setting_that_holds_only_its_switch_is_completed(): void
    {
        $screen = (string) file_get_contents(resource_path('views/admin-views/third-party/mail/index.blade.php'));

        foreach (['data_smtp' => '_smtp', 'data_sendgrid' => '_sendgrid'] as $setting => $form) {
            $this->assertSame(1, preg_match("/^\s*(\\$$setting = is_array.*;)$/m", $screen, $completes), "the screen no longer completes {$setting}");
            $drawn = json_decode(Blade::render("@php {$completes[1]} @endphp\n@json(\${$setting})", [$setting => ['status' => 0]], deleteCachedView: true), true);

            $this->assertSame(0, $drawn['status']);
            $page = view("admin-views.third-party.mail.{$form}", [$setting => $drawn, 'carrier' => null])->render();
            $this->assertStringContainsString('name="host"', $page);
        }
    }
}
