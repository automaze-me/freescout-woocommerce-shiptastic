<?php

namespace Modules\WooCommerceShiptastic\Services;

/**
 * Shiptastic shipments of an order via the shop's REST API
 * (GET wc/v3/shipments?order_id=…), authenticated with the credentials the
 * official WooCommerce module already stores. Results are cached per order;
 * errors are never cached so the next view retries.
 */
class ShiptasticApi
{
    const CACHE_MINUTES = 60;
    const PER_PAGE = 10;

    /**
     * HTTP transport override for tests: callable(string $url): ['status' => int, 'body' => string].
     * Null = real curl.
     *
     * @var callable|null
     */
    public static $transport = null;

    /**
     * Credentials resolved like the official module: mailbox-level settings
     * when the mailbox has its own, otherwise the global ones.
     *
     * @return array ['url','key','secret','rest_path','admin_path','scope']
     */
    public static function credentials($mailbox = null)
    {
        if ($mailbox && \WooCommerce::isMailboxApiEnabled($mailbox)) {
            $settings = \WooCommerce::getMailboxWcSettings($mailbox);

            return [
                'url'        => \WooCommerce::getSanitizedUrl($settings['url'] ?? ''),
                'key'        => (string) ($settings['key'] ?? ''),
                'secret'     => (string) ($settings['secret'] ?? ''),
                'rest_path'  => self::pathOr($settings['rest_path'] ?? '', 'wp-json'),
                'admin_path' => self::pathOr($settings['admin_path'] ?? '', 'wp-admin'),
                'scope'      => (string) $mailbox->id,
            ];
        }

        $settings = \WooCommerce::getGlobalSettings();

        return [
            'url'        => \WooCommerce::getSanitizedUrl(),
            'key'        => (string) ($settings['woocommerce.key'] ?? ''),
            'secret'     => (string) ($settings['woocommerce.secret'] ?? ''),
            'rest_path'  => self::pathOr($settings['woocommerce.rest_path'] ?? '', 'wp-json'),
            'admin_path' => self::pathOr($settings['woocommerce.admin_path'] ?? '', 'wp-admin'),
            'scope'      => 'global',
        ];
    }

    public static function requestUrl(array $credentials, $order_id)
    {
        return $credentials['url'].$credentials['rest_path'].'/wc/v3/shipments'
            .'?consumer_key='.urlencode($credentials['key'])
            .'&consumer_secret='.urlencode($credentials['secret'])
            .'&order_id='.(int) $order_id
            .'&per_page='.self::PER_PAGE
            .'&type=simple';
    }

    public static function cacheKey($scope, $order_id)
    {
        return 'wcst_shipments_'.$scope.'_'.(int) $order_id;
    }

    /**
     * @return array|null cached shipments, null on a cache miss
     */
    public static function cached($order_id, $mailbox = null)
    {
        $credentials = self::credentials($mailbox);
        $cached = \Cache::get(self::cacheKey($credentials['scope'], $order_id));

        return is_array($cached) ? $cached : null;
    }

    public static function forget(array $order_ids, $mailbox = null)
    {
        $credentials = self::credentials($mailbox);

        foreach ($order_ids as $order_id) {
            \Cache::forget(self::cacheKey($credentials['scope'], $order_id));
        }
    }

    /**
     * Fetch an order's simple shipments and cache them (empty lists too).
     * Errors are logged and returned, never cached.
     *
     * @return array ['shipments' => array, 'error' => string, 'transport' => bool]
     */
    public static function fetch($order_id, $mailbox = null)
    {
        $order_id = (int) $order_id;
        $credentials = self::credentials($mailbox);
        $url = self::requestUrl($credentials, $order_id);
        $result = ['shipments' => [], 'error' => '', 'transport' => false];

        try {
            $http = self::request($url);
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
            $result['transport'] = true;
            \Log::error('[WooCommerceShiptastic] Shipments for order #'.$order_id.': '.$result['error'].' | '.strtok($url, '?'));

            return $result;
        }

        $decoded = json_decode($http['body'], true);

        // A 200 with a JSON object body (e.g. a REST error payload like
        // {"code":"rest_forbidden",...}) is not a shipments list and must be
        // treated as an error, not as "no shipments".
        if ($http['status'] != 200 || !is_array($decoded) || ($decoded && array_keys($decoded) !== range(0, count($decoded) - 1))) {
            if ($http['status'] == 200) {
                $result['error'] = 'invalid response body';
            } else {
                $result['error'] = 'HTTP '.$http['status'];
                if (is_array($decoded) && !empty($decoded['code'])) {
                    $result['error'] .= ' ('.$decoded['code'].')';
                }
            }
            \Log::error('[WooCommerceShiptastic] Shipments for order #'.$order_id.' failed: '.$result['error'].' | '.strtok($url, '?'));

            return $result;
        }

        // Shiptastic's collection endpoint returns each shipment wrapped as
        // {"data": {...}, "headers": [], "status": 200} (a nested
        // WP_REST_Response serialized inside the list). Unwrap it, but keep
        // accepting flat shipment objects should upstream ever change that.
        $shipments = [];
        foreach ($decoded as $item) {
            if (is_array($item) && !isset($item['id']) && isset($item['data']) && is_array($item['data'])) {
                $item = $item['data'];
            }
            if (is_array($item) && isset($item['id'])) {
                $shipments[] = $item;
            }
        }

        \Cache::put(self::cacheKey($credentials['scope'], $order_id), $shipments, now()->addMinutes(self::CACHE_MINUTES));
        $result['shipments'] = $shipments;

        return $result;
    }

    /**
     * @return array ['status' => int, 'body' => string]
     */
    private static function request($url)
    {
        if (self::$transport) {
            return call_user_func(self::$transport, $url);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        \Helper::setCurlDefaultOptions($ch);
        curl_setopt($ch, CURLOPT_USERAGENT, config('app.curl_user_agent') ?: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 7_1_4) AppleWebKit/603.26 (KHTML, like Gecko) Chrome/55.0.3544.220 Safari/534');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);

        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }

        if ($body === false) {
            throw new \RuntimeException($curl_error ?: 'curl failed');
        }

        return ['status' => $status, 'body' => (string) $body];
    }

    private static function pathOr($value, $default)
    {
        $value = trim((string) $value, "/ \t\n\r");

        return $value !== '' ? $value : $default;
    }
}
