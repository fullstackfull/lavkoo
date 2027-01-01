<?php

use App\Http\Controllers\Admin\Geography\PlacesDirectoryController;
use App\Http\Controllers\Admin\Geography\PlacesImportController;
use App\Http\Middleware\OnlyWithTheDirectoryOfPlaces;
use App\Services\Geography\GeographyPermissionService;
use Illuminate\Support\Facades\Route;

/*
| The shop's own directory of places: two of the pages of «Addresses and shipping matching». None of them is there while the directory is switched off. Looking
| comes with the business settings; changing a place and bringing in a country are rights of their own, and neither lets anybody ask a carrier for its list.
*/
Route::group(['prefix' => 'admin/geography', 'as' => 'admin.geography.', 'middleware' => ['admin', 'actch:admin_panel', OnlyWithTheDirectoryOfPlaces::class]], function () {
    Route::get('/', [PlacesDirectoryController::class, 'index'])->name('directory.index');
    Route::get('find', [PlacesDirectoryController::class, 'find'])->middleware('throttle:120,1,geography-find')->name('directory.find');
    Route::get('places/{place}', [PlacesDirectoryController::class, 'show'])->whereNumber('place')->name('directory.place');

    Route::middleware(OnlyWithTheDirectoryOfPlaces::class . ':' . GeographyPermissionService::EDIT)->group(function () {
        Route::post('places', [PlacesDirectoryController::class, 'add'])->middleware('throttle:60,1,geography-add')->name('directory.add');
        Route::post('places/{place}', [PlacesDirectoryController::class, 'change'])->whereNumber('place')->middleware('throttle:60,1,geography-change')->name('directory.change');
    });

    Route::get('import', [PlacesImportController::class, 'index'])->name('import.index');
    Route::get('import/template', [PlacesImportController::class, 'template'])->name('import.template');
    Route::get('import/countries/{country}', [PlacesImportController::class, 'country'])->where('country', '[A-Za-z]{2}')->name('import.country');
    Route::get('import/countries/{country}/compare', [PlacesImportController::class, 'compare'])->where('country', '[A-Za-z]{2}')->middleware('throttle:20,1,geography-compare')->name('import.compare');

    Route::middleware(OnlyWithTheDirectoryOfPlaces::class . ':' . GeographyPermissionService::IMPORT)->group(function () {
        Route::post('import', [PlacesImportController::class, 'ask'])->middleware('throttle:20,1,geography-ask')->name('import.ask');
        Route::post('import/works/{work}', [PlacesImportController::class, 'decide'])->whereNumber('work')->middleware('throttle:30,1,geography-decide')->name('import.decide');
        Route::post('import/files', [PlacesImportController::class, 'upload'])->middleware('throttle:10,1,geography-upload')->name('import.upload');
        Route::get('import/files/{mark}', [PlacesImportController::class, 'columns'])->where('mark', '[a-z0-9]{32}')->name('import.columns');
        Route::post('import/files/{mark}', [PlacesImportController::class, 'read'])->where('mark', '[a-z0-9]{32}')->middleware('throttle:10,1,geography-read')->name('import.read');
        Route::post('import/countries/{country}/restore', [PlacesImportController::class, 'restore'])->where('country', '[A-Za-z]{2}')->middleware('throttle:10,1,geography-restore')->name('import.restore');
        Route::post('import/countries/{country}/levels', [PlacesImportController::class, 'levels'])->where('country', '[A-Za-z]{2}')->middleware('throttle:30,1,geography-levels')->name('import.levels');
        Route::post('import/countries/{country}/levels/forget', [PlacesImportController::class, 'forgetLevels'])->where('country', '[A-Za-z]{2}')->middleware('throttle:30,1,geography-levels-forget')->name('import.levels.forget');
    });
});
