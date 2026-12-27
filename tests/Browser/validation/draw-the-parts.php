<?php

/**
 * Prints one page that holds the parts of the panels and of the shop that open, close and forget, as the templates draw them, for
 * `i1-the-parts-that-open-and-close.js`. It is drawn beside an empty database in memory and is served by nothing.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__, 3);
foreach (['APP_ENV' => 'testing', 'APP_URL' => 'http://127.0.0.1', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'APP_KEY' => 'base64:' . base64_encode(random_bytes(32))] as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Schema::create('business_settings', static function (Blueprint $table): void {
    $table->id();
    $table->string('type');
    $table->text('value')->nullable();
});

echo Blade::render(<<<'BLADE'
    <!DOCTYPE html>
    <html lang="en" dir="ltr">
    <head><meta charset="utf-8"><title>parts</title></head>
    <body class="sc">
    <x-sc.toolbar :filters="['Order' => [['key' => 'status', 'label' => 'Status', 'type' => 'enum', 'options' => [['label' => 'Pending', 'href' => '#pending']]], ['key' => 'city', 'label' => 'City']]]" />
    <x-sc.bulk-bar><input type="hidden" data-sc-bulk-ids></x-sc.bulk-bar>
    <table class="sc-table"><tbody>
        @foreach ([101, 102, 103] as $order)
            <tr data-sc-row><td><input type="checkbox" data-sc-row-select value="{{ $order }}"></td><td>{{ $order }}</td></tr>
        @endforeach
    </tbody></table>
    <button type="button" id="open-run" data-sc-drawer-open="run">open</button>
    <x-sc.drawer title="A run of a rule" id="run">What it did</x-sc.drawer>
    <button type="button" id="open-edit" data-k-drawer-open="edit">open</button>
    <x-k.drawer id="edit" title="Beside the page">What is edited</x-k.drawer>
    @include('partials.experience.mode-toggle')
    <button type="button" id="v2-header-search">search</button>
    @include('layouts.admin.partials._modals')
    <script src="/public/assets/new/back-end/libs/jquery/jquery-3.7.1.min.js"></script>
    <script src="/public/assets/backend/libs/bootstrap/bootstrap.bundle.min.js"></script>
    @include('layouts.admin.partials.v2._advance-search-script')
    @stack('script')
    </body>
    </html>
    BLADE);
