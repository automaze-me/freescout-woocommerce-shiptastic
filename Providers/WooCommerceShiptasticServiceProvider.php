<?php

namespace Modules\WooCommerceShiptastic\Providers;

use Illuminate\Support\ServiceProvider;

// Module alias.
define('WC_SHIPTASTIC_MODULE', 'woocommerceshiptastic');

class WooCommerceShiptasticServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->registerViews();

        // Companion module: credentials, order cache and API client all come
        // from the official WooCommerce module. Without it, register nothing.
        if (!\Module::isActive('woocommerce')) {
            return;
        }

        $this->hooks();
    }

    /**
     * Module hooks (filled in by the sidebar and AJAX tasks).
     */
    public function hooks()
    {
    }

    public function register()
    {
        $this->registerTranslations();
    }

    public function registerViews()
    {
        $viewPath = resource_path('views/modules/woocommerceshiptastic');
        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([$sourcePath => $viewPath], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/woocommerceshiptastic';
        }, \Config::get('view.paths')), [$sourcePath]), 'woocommerceshiptastic');
    }

    public function registerTranslations()
    {
        $this->loadJsonTranslationsFrom(__DIR__.'/../Resources/lang');
    }

    public function provides()
    {
        return [];
    }
}
