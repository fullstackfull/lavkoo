<?php

use App\Http\Controllers\RestAPI\v3\member\OwnFiguresController;
use App\Http\Controllers\RestAPI\v3\member\OwnGoodsController;
use App\Http\Controllers\RestAPI\v3\member\OwnPageController;
use Illuminate\Support\Facades\Route;

/*
 * The own page of a person who sells nothing, in the app of the sellers: /my-page for a phone. The sign-in is the one of the sellers (v3/seller/auth/login), which hands
 * out a token that opens these addresses and no other. None of them names a page: it is always the one of whoever holds the token.
 */
Route::prefix('v3/member')->name('api.member.')->middleware(['api_lang', 'member_api'])->group(function () {
    Route::controller(OwnPageController::class)->group(function () {
        Route::get('page', 'page')->name('page');
        Route::post('page', 'savePage')->name('page.save');
        Route::get('page/changes', 'changes')->name('changes');
        Route::get('page/preview', 'preview')->name('preview');
        Route::post('page/send', 'send')->name('send');
        Route::post('page/take-back', 'takeBack')->name('take-back');
        Route::post('page/throw-away', 'throwAway')->name('throw-away');
        Route::post('networks', 'saveNetworks')->middleware('member_api:networks')->name('networks.save');
        Route::get('look', 'look')->middleware('member_api:look')->name('look');
        Route::post('look', 'saveLook')->middleware('member_api:look')->name('look.save');
        Route::post('sign-out', 'signOut')->name('sign-out');
    });

    Route::controller(OwnGoodsController::class)->middleware('member_api:goods')->group(function () {
        Route::get('goods', 'lists')->name('goods');
        Route::get('goods/find', 'find')->name('goods.find');
        Route::post('goods/{list?}', 'save')->where('list', '-?[0-9]{1,18}')->name('goods.save');
        Route::delete('goods/{list}', 'remove')->where('list', '-?[0-9]{1,18}')->name('goods.delete');
    });

    Route::controller(OwnFiguresController::class)->group(function () {
        Route::get('links', 'links')->name('links');
        Route::post('links', 'makeLink')->name('links.make');
        Route::post('share', 'share')->name('share');
        Route::get('earnings', 'earnings')->name('earnings');
        Route::get('advice', 'advice')->name('advice');
    });
});
