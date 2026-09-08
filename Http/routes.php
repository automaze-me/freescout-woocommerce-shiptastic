<?php

Route::group(['middleware' => 'web', 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\WooCommerceShiptastic\Http\Controllers'], function()
{
    Route::get('/', 'WooCommerceShiptasticController@index');
});
