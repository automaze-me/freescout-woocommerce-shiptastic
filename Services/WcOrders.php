<?php

namespace Modules\WooCommerceShiptastic\Services;

/**
 * Recent orders of a customer, read from (and on demand written to) the
 * official WooCommerce module's per-email cache, so both modules share one
 * API budget. Cache keys and TTL mirror the official module exactly.
 */
class WcOrders
{
    const MAX_ORDERS = 5;
    const CACHE_MINUTES = 60;

    /**
     * The official module defines its own cap on the customer's orders; use
     * it when present so both modules stay in lockstep, otherwise fall back
     * to our own constant.
     */
    public static function maxOrders()
    {
        return defined('\WooCommerce::MAX_ORDERS') ? (int) \WooCommerce::MAX_ORDERS : self::MAX_ORDERS;
    }

    /**
     * Cache key the official module uses for an email's orders.
     */
    public static function cacheKey($email, $mailbox = null)
    {
        if ($mailbox && \WooCommerce::isMailboxApiEnabled($mailbox)) {
            return 'wc_orders_'.$mailbox->id.'_'.$email;
        }

        return 'wc_orders_'.$email;
    }

    /**
     * Cache-only lookup. Never touches the network.
     *
     * @return array ['orders' => merged orders, 'all_cached' => bool]
     */
    public static function cached(array $emails, $mailbox = null)
    {
        $lists = [];
        $all_cached = true;

        foreach ($emails as $email) {
            $cached = \Cache::get(self::cacheKey($email, $mailbox));

            if (is_array($cached)) {
                $lists[] = $cached;
            } else {
                $all_cached = false;
            }
        }

        return ['orders' => self::merge($lists), 'all_cached' => $all_cached];
    }

    /**
     * Orders for every email: cache hit → used as is; miss → official
     * module's API search, result cached (empty results too, so an email
     * without orders does not trigger a load on every page view).
     *
     * @return array merged orders
     */
    public static function fetch(array $emails, $mailbox = null)
    {
        $lists = [];
        $api_mailbox = ($mailbox && \WooCommerce::isMailboxApiEnabled($mailbox)) ? $mailbox : null;

        foreach ($emails as $email) {
            $key = self::cacheKey($email, $mailbox);
            $cached = \Cache::get($key);

            if (is_array($cached)) {
                $lists[] = $cached;
                continue;
            }

            $result = \WooCommerce::apiGetOrders($email, $api_mailbox);

            if (!empty($result['error'])) {
                \Log::error('[WooCommerceShiptastic] Order search failed for '.$email.': '.$result['error']);
                continue;
            }

            $orders = is_array($result['data'] ?? null) ? $result['data'] : [];
            \Cache::put($key, $orders, now()->addMinutes(self::CACHE_MINUTES));
            $lists[] = $orders;
        }

        return self::merge($lists);
    }

    /**
     * Merge per-email order lists: deduplicated by order id, newest first,
     * capped at MAX_ORDERS. date_created is ISO 8601, so a string comparison
     * sorts chronologically.
     */
    public static function merge(array $lists)
    {
        $merged = [];

        foreach ($lists as $orders) {
            if (!is_array($orders)) {
                continue;
            }
            foreach ($orders as $order) {
                if (!is_array($order) || !isset($order['id'])) {
                    continue;
                }
                $merged[$order['id']] = $order;
            }
        }

        $merged = array_values($merged);

        usort($merged, function ($a, $b) {
            return strcmp($b['date_created'] ?? '', $a['date_created'] ?? '');
        });

        return array_slice($merged, 0, self::maxOrders());
    }
}
