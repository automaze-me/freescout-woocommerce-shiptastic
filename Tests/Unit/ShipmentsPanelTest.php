<?php

namespace Modules\WooCommerceShiptastic\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Modules\WooCommerceShiptastic\Services\ShipmentsPanel;
use Modules\WooCommerceShiptastic\Services\ShiptasticApi;

require_once __DIR__.'/Stubs.php';
require_once __DIR__.'/../../Services/WcOrders.php';
require_once __DIR__.'/../../Services/ShiptasticApi.php';
require_once __DIR__.'/../../Services/ShipmentPresenter.php';
require_once __DIR__.'/../../Services/ShipmentsPanel.php';

class ShipmentsPanelTest extends TestCase
{
    /** @var array url => ['status' => int, 'body' => string] */
    private $routes = [];
    /** @var string[] */
    private $requested = [];

    protected function setUp(): void
    {
        \Cache::$store = [];
        \Cache::$ttls = [];
        \Log::$errors = [];
        \WooCommerce::reset();
        $this->routes = [];
        $this->requested = [];

        $routes = &$this->routes;
        $requested = &$this->requested;
        ShiptasticApi::$transport = function ($url) use (&$routes, &$requested) {
            $requested[] = $url;
            $order_id = [];
            preg_match('/order_id=(\d+)/', $url, $order_id);

            return $routes[$order_id[1]] ?? ['status' => 200, 'body' => '[]'];
        };
    }

    protected function tearDown(): void
    {
        ShiptasticApi::$transport = null;
    }

    private function order($id, $date)
    {
        return ['id' => $id, 'number' => (string) $id, 'date_created' => $date, 'currency' => 'EUR'];
    }

    private function shipment($id, $order_id, array $overrides = [])
    {
        return array_merge([
            'id' => $id, 'shipment_number' => $order_id.'-'.$id, 'order_id' => $order_id, 'status' => 'shipped',
            'type' => 'simple', 'tracking_id' => 'T'.$id, 'tracking_url' => 'https://track.example.org/'.$id,
            'shipping_provider_title' => 'DHL', 'date_sent' => '2026-09-03T10:00:00',
        ], $overrides);
    }

    public function testFromCacheIsIncompleteWhenOrdersAreNotCached()
    {
        $result = ShipmentsPanel::fromCache(['a@example.org']);

        $this->assertFalse($result['all_cached']);
        $this->assertSame([], $result['groups']);
        $this->assertSame([], $this->requested, 'fromCache() must never call the API');
    }

    public function testFromCacheIsIncompleteWhenAnyShipmentListIsNotCached()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-01-01'), $this->order(2, '2026-02-01')];
        \Cache::$store['wcst_shipments_global_2'] = [$this->shipment(20, 2)];

        $result = ShipmentsPanel::fromCache(['a@example.org']);

        $this->assertFalse($result['all_cached']);
        $this->assertSame([], $this->requested);
    }

    public function testFromCacheBuildsGroupsWhenEverythingIsCached()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-01-01'), $this->order(2, '2026-02-01')];
        \Cache::$store['wcst_shipments_global_1'] = [];
        \Cache::$store['wcst_shipments_global_2'] = [$this->shipment(20, 2), $this->shipment(21, 2, ['type' => 'return'])];

        $result = ShipmentsPanel::fromCache(['a@example.org']);

        $this->assertTrue($result['all_cached']);
        $this->assertSame([2, 1], array_column($result['groups'], 'id'));
        $this->assertSame('2', $result['groups'][0]['number']);
        $this->assertSame([20], array_column($result['groups'][0]['shipments'], 'id'));
        $this->assertSame('2-20', $result['groups'][0]['shipments'][0]['number']);
        $this->assertFalse($result['groups'][0]['error']);
        $this->assertSame([], $result['groups'][1]['shipments']);
    }

    public function testLoadFetchesOrdersAndShipmentsAndFillsCaches()
    {
        \WooCommerce::$responses['a@example.org'] = ['error' => '', 'data' => [$this->order(1, '2026-01-01')]];
        $this->routes[1] = ['status' => 200, 'body' => json_encode([$this->shipment(10, 1)])];

        $result = ShipmentsPanel::load(['a@example.org']);

        $this->assertSame([1], array_column($result['groups'], 'id'));
        $this->assertSame([10], array_column($result['groups'][0]['shipments'], 'id'));
        $this->assertArrayHasKey('wc_orders_a@example.org', \Cache::$store);
        $this->assertArrayHasKey('wcst_shipments_global_1', \Cache::$store);
        $this->assertCount(1, $this->requested);

        // Second load: everything cached, no API calls.
        ShipmentsPanel::load(['a@example.org']);
        $this->assertCount(1, $this->requested);
        $this->assertCount(1, \WooCommerce::$searched);
    }

    public function testLoadWithRefreshRefetchesShipmentsButNotOrders()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-01-01')];
        \Cache::$store['wcst_shipments_global_1'] = [];
        $this->routes[1] = ['status' => 200, 'body' => json_encode([$this->shipment(10, 1)])];

        $result = ShipmentsPanel::load(['a@example.org'], null, true);

        $this->assertSame([], \WooCommerce::$searched);
        $this->assertCount(1, $this->requested);
        $this->assertSame([10], array_column($result['groups'][0]['shipments'], 'id'));
    }

    public function testLoadMarksFailedOrdersAndKeepsGoing()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-02-01'), $this->order(2, '2026-01-01')];
        $this->routes[1] = ['status' => 500, 'body' => 'boom'];
        $this->routes[2] = ['status' => 200, 'body' => json_encode([$this->shipment(20, 2)])];

        $result = ShipmentsPanel::load(['a@example.org']);

        $this->assertTrue($result['groups'][0]['error']);
        $this->assertSame([], $result['groups'][0]['shipments']);
        $this->assertFalse($result['groups'][1]['error']);
        $this->assertSame([20], array_column($result['groups'][1]['shipments'], 'id'));
        $this->assertArrayNotHasKey('wcst_shipments_global_1', \Cache::$store);
    }

    public function testLoadWithNoOrdersYieldsNoGroups()
    {
        \WooCommerce::$responses['a@example.org'] = ['error' => '', 'data' => []];

        $result = ShipmentsPanel::load(['a@example.org']);

        $this->assertSame([], $result['groups']);
        $this->assertSame([], $this->requested);
    }

    public function testLoadStopsCallingTheShopAfterATransportFailure()
    {
        \Cache::$store['wc_orders_a@example.org'] = [
            $this->order(1, '2026-01-01'), $this->order(2, '2026-02-01'), $this->order(3, '2026-03-01'),
        ];

        $requested = &$this->requested;
        ShiptasticApi::$transport = function ($url) use (&$requested) {
            $requested[] = $url;
            throw new \RuntimeException('timeout');
        };

        $result = ShipmentsPanel::load(['a@example.org']);

        $this->assertTrue($result['groups'][0]['error']);
        $this->assertTrue($result['groups'][1]['error']);
        $this->assertTrue($result['groups'][2]['error']);
        $this->assertCount(1, $this->requested, 'one connect timeout is enough evidence, must not retry every order');
    }
}
