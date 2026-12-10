<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | Route group settings for the web interface. The "web" middleware is needed
    | for sessions and CSRF protection. Anyone who passes this middleware can
    | edit and publish translations, so restrict it to trusted users.
    |
    */
    'route' => [
        'prefix' => 'translations',
        'middleware' => ['web', 'auth'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Deleting
    |--------------------------------------------------------------------------
    |
    | Whether translation keys can be deleted in the web interface.
    |
    */
    'delete_enabled' => true,

    /*
    |--------------------------------------------------------------------------
    | Excluded groups
    |--------------------------------------------------------------------------
    |
    | Groups that are never imported, edited or exported, for example
    | ['pagination', 'passwords', 'validation'].
    |
    */
    'exclude_groups' => [],

    /*
    |--------------------------------------------------------------------------
    | Sort keys
    |--------------------------------------------------------------------------
    |
    | Write keys in alphabetical order when exporting.
    |
    */
    'sort_keys' => false,

    /*
    |--------------------------------------------------------------------------
    | Translation functions
    |--------------------------------------------------------------------------
    |
    | Function names searched for by "translations:find".
    |
    */
    'trans_functions' => [
        'trans',
        'trans_choice',
        'Lang::get',
        'Lang::choice',
        'Lang::trans',
        'Lang::transChoice',
        '@lang',
        '@choice',
        '__',
        '$trans.get',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | Connection for the translations table. Null uses the default connection.
    |
    */
    'db_connection' => env('TRANSLATION_MANAGER_DB_CONNECTION'),

];
