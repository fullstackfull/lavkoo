<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The gateways of the platform as a page that offers a payment reads them, with one of them open. */
trait OffersOneGateway
{
    protected const GATEWAY = 'paytabs';

    protected function offerOneGateway(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            foreach (['key_name', 'settings_type'] as $word) {
                $table->string($word)->nullable();
            }
            foreach (['live_values', 'test_values', 'additional_data'] as $text) {
                $table->text($text)->nullable();
            }
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->timestamps();
        });
        DB::table('addon_settings')->insert([
            'id' => '00000000-0000-0000-0000-000000000001', 'key_name' => self::GATEWAY, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => '{"status":1,"gateway":"paytabs","mode":"live"}', 'test_values' => '{"status":1,"gateway":"paytabs","mode":"test"}',
            'additional_data' => '{"gateway_title":"PayTabs","gateway_image":null}',
        ]);
    }
}
