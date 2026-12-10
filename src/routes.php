<?php

use Barryvdh\TranslationManager\Controller;
use Illuminate\Support\Facades\Route;

Route::group(config('translation-manager.route'), function () {
    Route::get('view/{groupKey?}', [Controller::class, 'getView'])->where('groupKey', '.*');
    Route::get('/{groupKey?}', [Controller::class, 'getIndex'])->where('groupKey', '.*');
    Route::post('/add/{groupKey}', [Controller::class, 'postAdd'])->where('groupKey', '.*');
    Route::post('/edit/{groupKey}', [Controller::class, 'postEdit'])->where('groupKey', '.*');
    Route::post('/groups/add', [Controller::class, 'postAddGroup']);
    Route::post('/delete/{groupKey}/{translationKey}', [Controller::class, 'postDelete'])->where('groupKey', '.*');
    Route::post('/import', [Controller::class, 'postImport']);
    Route::post('/find', [Controller::class, 'postFind']);
    Route::post('/locales/add', [Controller::class, 'postAddLocale']);
    Route::post('/locales/remove', [Controller::class, 'postRemoveLocale']);
    Route::post('/publish/{groupKey}', [Controller::class, 'postPublish'])->where('groupKey', '.*');
    Route::post('/translate-missing', [Controller::class, 'postTranslateMissing']);
});
