<?php

namespace Modules\WooCommerceShiptastic\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Modules\WooCommerceShiptastic\Services\ShipmentPresenter;

require_once __DIR__.'/../../Services/ShipmentPresenter.php';

class ShipmentPresenterTest extends TestCase
{
    private function credentials()
    {
        return ['url' => 'https://shop.example.org/', 'admin_path' => 'wp-admin', 'scope' => 'global',
                'key' => '', 'secret' => '', 'rest_path' => 'wp-json'];
    }

    /** Shape taken from Shiptastic's ShipmentsController::prepare_shipment(). */
    private function shipment(array $overrides = [])
    {
        return array_merge([
            'id' => 55,
            'shipment_number' => '1234-1',
            'date_created' => '2026-09-02T09:00:00',
            'date_sent' => '2026-09-03T10:00:00',
            'est_delivery_date' => null,
            'order_id' => 1234,
            'order_number' => '1234',
            'status' => 'shipped',
            'type' => 'simple',
            'tracking_id' => '00340434161094000001',
            'tracking_url' => 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=00340434161094000001',
            'tracking_instruction' => '',
            'shipping_provider' => 'dhl',
            'shipping_provider_title' => 'DHL Paket',
            'items' => [],
            'meta_data' => [],
        ], $overrides);
    }

    public function testViewModelForACompleteShipment()
    {
        $vm = ShipmentPresenter::toViewModel($this->shipment(), $this->credentials());

        $this->assertSame([
            'id' => 55,
            'number' => '1234-1',
            'edit_url' => 'https://shop.example.org/wp-admin/post.php?post=1234&action=edit&shipment_id=55',
            'status' => 'shipped',
            'status_label' => 'Shipped',
            'status_class' => 'text-success',
            'carrier' => 'DHL Paket',
            'date_sent' => '2026-09-03T10:00:00',
            'tracking_id' => '00340434161094000001',
            'tracking_url' => 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode=00340434161094000001',
        ], $vm);
    }

    public function testStatusClasses()
    {
        $c = $this->credentials();

        $this->assertSame('text-success', ShipmentPresenter::toViewModel($this->shipment(['status' => 'delivered']), $c)['status_class']);
        $this->assertSame('text-help', ShipmentPresenter::toViewModel($this->shipment(['status' => 'processing']), $c)['status_class']);
        $this->assertSame('text-help', ShipmentPresenter::toViewModel($this->shipment(['status' => 'draft']), $c)['status_class']);
    }

    public function testKnownStatusesGetTheirLabels()
    {
        $c = $this->credentials();

        $this->assertSame('Ready for shipping', ShipmentPresenter::toViewModel($this->shipment(['status' => 'ready-for-shipping']), $c)['status_label']);
        $this->assertSame('Delivered', ShipmentPresenter::toViewModel($this->shipment(['status' => 'delivered']), $c)['status_label']);
    }

    public function testUnknownStatusGetsAHumanizedLabel()
    {
        $vm = ShipmentPresenter::toViewModel($this->shipment(['status' => 'on-hold-custom']), $this->credentials());

        $this->assertSame('On hold custom', $vm['status_label']);
        $this->assertSame('text-help', $vm['status_class']);
    }

    public function testMissingOptionalFieldsBecomeEmptyStrings()
    {
        $vm = ShipmentPresenter::toViewModel($this->shipment([
            'date_sent' => null, 'tracking_id' => '', 'tracking_url' => '', 'shipping_provider_title' => null,
        ]), $this->credentials());

        $this->assertSame('', $vm['date_sent']);
        $this->assertSame('', $vm['tracking_id']);
        $this->assertSame('', $vm['tracking_url']);
        $this->assertSame('', $vm['carrier']);
    }

    public function testOnlyHttpTrackingUrlsAreKept()
    {
        $vm = ShipmentPresenter::toViewModel($this->shipment(['tracking_url' => 'javascript:alert(1)']), $this->credentials());
        $this->assertSame('', $vm['tracking_url']);

        $vm = ShipmentPresenter::toViewModel($this->shipment(['tracking_url' => 'http://track.example.org/x']), $this->credentials());
        $this->assertSame('http://track.example.org/x', $vm['tracking_url']);
    }

    public function testShipmentNumberFallsBackToId()
    {
        $vm = ShipmentPresenter::toViewModel($this->shipment(['shipment_number' => '']), $this->credentials());

        $this->assertSame('55', $vm['number']);
    }

    public function testPresentFiltersOutReturnsAndGarbage()
    {
        $vms = ShipmentPresenter::present([
            $this->shipment(['id' => 1]),
            $this->shipment(['id' => 2, 'type' => 'return']),
            'junk',
            $this->shipment(['id' => 3]),
        ], $this->credentials());

        $this->assertSame([1, 3], array_column($vms, 'id'));
    }
}
