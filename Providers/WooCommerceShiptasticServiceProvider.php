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
     * Module hooks.
     * - stylesheets / javascripts: module assets.
     * - conversation.after_prev_convs (13): the "Shipments" panel, rendered
     *   right after the official module's "Recent Orders" (12). Renders from
     *   cache only; anything missing is loaded by JS via the AJAX action.
     * - conversation.customer.menu (13): the panel's toggle in the customer menu.
     */
    public function hooks()
    {
        \Eventy::addFilter('stylesheets', function ($styles) {
            $styles[] = \Module::getPublicPath(WC_SHIPTASTIC_MODULE).'/css/module.css';
            return $styles;
        });

        \Eventy::addFilter('javascripts', function ($javascripts) {
            $javascripts[] = \Module::getPublicPath(WC_SHIPTASTIC_MODULE).'/js/laroute.js';
            $javascripts[] = \Module::getPublicPath(WC_SHIPTASTIC_MODULE).'/js/module.js';
            return $javascripts;
        });

        \Eventy::addAction('conversation.after_prev_convs', function ($customer, $conversation, $mailbox) {
            if (!$customer) {
                return;
            }
            if (!\WooCommerce::isApiEnabled() && !\WooCommerce::isMailboxApiEnabled($mailbox)) {
                return;
            }

            $customer_emails = $customer->emails_cached->pluck('email');
            $customer_emails = \Eventy::filter('woocommerce.customer_emails', $customer_emails, $mailbox, $conversation, $customer);
            $customer_emails = array_values(array_filter(collect($customer_emails)->all(), 'is_string'));

            if (!count($customer_emails)) {
                return;
            }

            $panel = \Modules\WooCommerceShiptastic\Services\ShipmentsPanel::fromCache($customer_emails, $mailbox);

            echo \View::make('woocommerceshiptastic::partials/shipments', [
                'groups'          => $panel['groups'],
                'load'            => !$panel['all_cached'],
                'customer_emails' => $customer_emails,
            ])->render();
        }, 13, 3);

        \Eventy::addAction('conversation.customer.menu', function ($customer, $conversation) {
            if (!\WooCommerce::isApiEnabled() && !\WooCommerce::isMailboxApiEnabled($conversation->mailbox)) {
                return;
            }
            ?>
                <li role="presentation" class="col3-hidden"><a data-toggle="collapse" href=".wcst-collapse-shipments" tabindex="-1" role="menuitem"><?php echo __("Shipments") ?></a></li>
            <?php
        }, 13, 2);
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
