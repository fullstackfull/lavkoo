<?php

use App\Http\Controllers\Member\DoorController;
use App\Http\Controllers\Member\OwnPageController;
use Illuminate\Support\Facades\Route;

/*
 * The own page of a person of the shop who sells nothing. None of these addresses is there before the shop opens the door in the settings of its profiles, and
 * none of them names a page: it is always the one of whoever is signed in.
 */
Route::prefix('my-page')->name('member.')->middleware('maintenance_mode')->group(function () {
    Route::controller(DoorController::class)->middleware('throttle:auth')->group(function () {
        Route::get('login', 'show')->name('login');
        Route::post('login', 'signIn')->name('sign-in');
        Route::get('invited/{word}', 'invited')->where('word', '[A-Za-z0-9]{64}')->name('invited');
        Route::post('invited/{word}', 'accept')->where('word', '[A-Za-z0-9]{64}')->name('accept');
    });

    Route::controller(OwnPageController::class)->middleware('member')->group(function () {
        Route::get('/', 'page')->name('page');
        Route::post('/', 'savePage')->name('page.save');
        Route::post('networks', 'saveNetworks')->middleware('member:networks')->name('networks.save');
        Route::get('look', 'look')->middleware('member:look')->name('look');
        Route::post('look', 'saveLook')->middleware('member:look')->name('look.save');
        Route::middleware('member:goods')->group(function () {
            Route::get('goods', 'goods')->name('goods');
            Route::get('goods/find', 'findGoods')->name('goods.find');
            Route::post('goods/{list?}', 'saveList')->where('list', '-?[0-9]{1,18}')->name('goods.save');
            Route::post('goods/{list}/delete', 'removeList')->where('list', '-?[0-9]{1,18}')->name('goods.delete');
        });
        Route::get('links', 'links')->name('links');
        Route::post('links', 'makeLink')->name('links.make');
        Route::post('share', 'share')->name('share');
        Route::get('advice', 'advice')->name('advice');
        Route::get('earnings', 'earnings')->name('earnings');
        Route::get('password', 'password')->name('password');
        Route::post('password', 'changePassword')->middleware('throttle:auth')->name('password.save');
        Route::post('as-it-would-be', 'lookAt')->name('look-at');
        Route::post('send', 'send')->name('send');
        Route::post('take-back', 'takeBack')->name('take-back');
        Route::post('throw-away', 'throwAway')->name('throw-away');
        Route::post('logout', 'signOut')->name('logout');
    });
});
