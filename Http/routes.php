<?php

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\WooCommerceShiptastic\Http\Controllers'], function () {
});
