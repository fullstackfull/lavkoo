<?php

use App\Http\Controllers\Api\Odoo\OdooNoticeController;
use Illuminate\Support\Facades\Route;

// POST /api/odoo-notices/{key}: a record changed in Odoo. Odoo signs nothing, so the key stands in the address, and all it opens is an earlier reading.
Route::post('odoo-notices/{key}', [OdooNoticeController::class, 'receive'])->where('key', '[A-Za-z0-9-]{1,64}')->middleware('throttle:120,1')->name('odoo.notices.receive');
