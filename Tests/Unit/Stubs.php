<?php

// Minimal stand-ins for the globals the services touch. Loaded by every
// unit test; the guards keep them from shadowing real classes when an app
// is booted.

if (!class_exists('Cache', false)) {
    class Cache
    {
        public static $store = [];
        /** @var array key => the ttl handed to put() */
        public static $ttls = [];

        public static function get($key)
        {
            return self::$store[$key] ?? null;
        }

        public static function put($key, $value, $ttl = null)
        {
            self::$store[$key] = $value;
            self::$ttls[$key] = $ttl;
        }

        public static function forget($key)
        {
            unset(self::$store[$key], self::$ttls[$key]);
        }
    }
}

if (!class_exists('WooCommerce', false)) {
    class WooCommerce
    {
        public static $api_enabled = true;
        public static $mailbox_enabled = false;
        public static $mailbox_settings = [];
        public static $global_settings = [];
        /** @var array email => ['error' => string, 'data' => array] */
        public static $responses = [];
        /** @var string[] emails handed to apiGetOrders(), in call order */
        public static $searched = [];

        public static function reset()
        {
            self::$api_enabled = true;
            self::$mailbox_enabled = false;
            self::$mailbox_settings = [
                'url' => 'shop.example.org', 'key' => 'mk', 'secret' => 'ms',
                'version' => '3', 'rest_path' => 'wp-json', 'admin_path' => 'wp-admin',
            ];
            self::$global_settings = [
                'woocommerce.url' => 'global.example.org', 'woocommerce.key' => 'gk',
                'woocommerce.secret' => 'gs', 'woocommerce.version' => '3',
                'woocommerce.rest_path' => 'wp-json', 'woocommerce.admin_path' => 'wp-admin',
            ];
            self::$responses = [];
            self::$searched = [];
        }

        public static function isApiEnabled()
        {
            return self::$api_enabled;
        }

        public static function isMailboxApiEnabled($mailbox)
        {
            return $mailbox && self::$mailbox_enabled;
        }

        public static function getMailboxWcSettings($mailbox)
        {
            return self::$mailbox_settings;
        }

        public static function getGlobalSettings($settings = [])
        {
            return self::$global_settings;
        }

        public static function getSanitizedUrl($url = '')
        {
            if (empty($url)) {
                $url = self::$global_settings['woocommerce.url'];
            }
            $url = preg_replace("/https?:\/\//i", '', $url);
            if (substr($url, -1) != '/') {
                $url .= '/';
            }

            return 'https://'.$url;
        }

        public static function apiGetOrders($customer_email, $mailbox = null)
        {
            self::$searched[] = $customer_email;

            return self::$responses[$customer_email] ?? ['error' => '', 'data' => []];
        }

        public static function formatDate($date)
        {
            return date('M j, Y', strtotime($date));
        }
    }
}

if (!class_exists('Log', false)) {
    class Log
    {
        public static $errors = [];

        public static function error($message, $context = [])
        {
            self::$errors[] = $message;
        }
    }
}

/**
 * A stand-in mailbox: the services only ever read ->id.
 */
function wcst_test_mailbox($id = 7)
{
    $m = new \stdClass();
    $m->id = $id;

    return $m;
}
