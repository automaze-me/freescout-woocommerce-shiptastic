<?php

Route::group(['middleware' => 'web', 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\WooCommerceShiptastic\Http\Controllers'], function () {
    Route::post('/woocommerce-shiptastic/ajax', ['uses' => 'WooCommerceShiptasticController@ajax', 'middleware' => ['auth', 'roles'], 'roles' => ['user', 'admin'], 'laroute' => true])->name('woocommerceshiptastic.ajax');
});
