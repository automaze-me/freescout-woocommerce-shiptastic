<?php

namespace Modules\WooCommerceShiptastic\Services;

/**
 * Turns a Shiptastic REST shipment into the flat array the sidebar partial
 * renders. Pure: no globals, no app.
 */
class ShipmentPresenter
{
    /**
     * Shiptastic's shipment statuses (wc_stc_get_shipment_statuses()) with
     * English labels; the view translates them via __().
     */
    const STATUS_LABELS = [
        'draft'              => 'Draft',
        'processing'         => 'Processing',
        'ready-for-shipping' => 'Ready for shipping',
        'shipped'            => 'Shipped',
        'delivered'          => 'Delivered',
        'requested'          => 'Requested',
        'rejected'           => 'Rejected',
        'deleted'            => 'Deleted',
    ];

    const DONE_STATUSES = ['shipped', 'delivered'];

    /**
     * View models for the simple (non-return) shipments in the list.
     */
    public static function present(array $shipments, array $credentials)
    {
        $result = [];

        foreach ($shipments as $shipment) {
            if (!is_array($shipment) || !isset($shipment['id'])) {
                continue;
            }
            if (($shipment['type'] ?? 'simple') !== 'simple') {
                continue;
            }
            $result[] = self::toViewModel($shipment, $credentials);
        }

        return $result;
    }

    public static function toViewModel(array $shipment, array $credentials)
    {
        $id = (int) $shipment['id'];
        $status = (string) ($shipment['status'] ?? '');
        $number = trim((string) ($shipment['shipment_number'] ?? ''));
        $tracking_url = trim((string) ($shipment['tracking_url'] ?? ''));

        if (!preg_match('#^https?://#i', $tracking_url)) {
            $tracking_url = '';
        }

        return [
            'id'           => $id,
            'number'       => $number !== '' ? $number : (string) $id,
            'edit_url'     => $credentials['url'].$credentials['admin_path'].'/post.php?post='.(int) ($shipment['order_id'] ?? 0).'&action=edit&shipment_id='.$id,
            'status'       => $status,
            'status_label' => self::STATUS_LABELS[$status] ?? ucfirst(str_replace('-', ' ', $status)),
            'status_class' => in_array($status, self::DONE_STATUSES, true) ? 'text-success' : 'text-help',
            'carrier'      => trim((string) ($shipment['shipping_provider_title'] ?? '')),
            'date_sent'    => trim((string) ($shipment['date_sent'] ?? '')),
            'tracking_id'  => trim((string) ($shipment['tracking_id'] ?? '')),
            'tracking_url' => $tracking_url,
        ];
    }
}
