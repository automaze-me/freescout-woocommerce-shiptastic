<?php

namespace Modules\WooCommerceShiptastic\Services;

/**
 * Builds what the "Shipments" sidebar panel shows: the customer's recent
 * orders, each with its simple shipments. fromCache() is for the page render
 * (never hits the network), load() for the AJAX action (fills every cache).
 */
class ShipmentsPanel
{
    /**
     * @return array ['groups' => array, 'all_cached' => bool]
     */
    public static function fromCache(array $emails, $mailbox = null)
    {
        $orders = WcOrders::cached($emails, $mailbox);

        if (!$orders['all_cached']) {
            return ['groups' => [], 'all_cached' => false];
        }

        $credentials = ShiptasticApi::credentials($mailbox);
        $groups = [];

        foreach ($orders['orders'] as $order) {
            $shipments = ShiptasticApi::cached($order['id'], $mailbox);

            if ($shipments === null) {
                return ['groups' => [], 'all_cached' => false];
            }

            $groups[] = self::group($order, $shipments, false, $credentials);
        }

        return ['groups' => $groups, 'all_cached' => true];
    }

    /**
     * @param bool $refresh drop the cached shipments of these orders first
     *
     * @return array ['groups' => array]
     */
    public static function load(array $emails, $mailbox = null, $refresh = false)
    {
        $orders = WcOrders::fetch($emails, $mailbox);
        $credentials = ShiptasticApi::credentials($mailbox);

        if ($refresh) {
            ShiptasticApi::forget(array_column($orders, 'id'), $mailbox);
        }

        $groups = [];
        // One connect timeout is enough evidence the shop is unreachable;
        // retrying it for every order in the list would push the request
        // past PHP's execution limit and turn the designed per-order error
        // lines into a 500.
        $shop_down = false;

        foreach ($orders as $order) {
            $error = false;
            $shipments = ShiptasticApi::cached($order['id'], $mailbox);

            if ($shipments === null) {
                if ($shop_down) {
                    $error = true;
                    $shipments = [];
                } else {
                    $result = ShiptasticApi::fetch($order['id'], $mailbox);
                    $shipments = $result['shipments'];
                    $error = $result['error'] !== '';
                    if (!empty($result['transport'])) {
                        $shop_down = true;
                    }
                }
            }

            $groups[] = self::group($order, $shipments, $error, $credentials);
        }

        return ['groups' => $groups];
    }

    private static function group(array $order, array $shipments, $error, array $credentials)
    {
        return [
            'id'        => (int) $order['id'],
            'number'    => (string) ($order['number'] ?? $order['id']),
            'shipments' => ShipmentPresenter::present($shipments, $credentials),
            'error'     => (bool) $error,
        ];
    }
}
