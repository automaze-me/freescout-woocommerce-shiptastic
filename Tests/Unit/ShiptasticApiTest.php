<?php

namespace Modules\WooCommerceShiptastic\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Modules\WooCommerceShiptastic\Services\ShiptasticApi;

require_once __DIR__.'/Stubs.php';
require_once __DIR__.'/../../Services/ShiptasticApi.php';

class ShiptasticApiTest extends TestCase
{
    /** @var string[] URLs the fake transport received */
    private $requested = [];

    protected function setUp(): void
    {
        \Cache::$store = [];
        \Cache::$ttls = [];
        \Log::$errors = [];
        \WooCommerce::reset();
        $this->requested = [];
        ShiptasticApi::$transport = null;
    }

    protected function tearDown(): void
    {
        ShiptasticApi::$transport = null;
    }

    private function transport($status, $body)
    {
        $requested = &$this->requested;
        ShiptasticApi::$transport = function ($url) use ($status, $body, &$requested) {
            $requested[] = $url;

            return ['status' => $status, 'body' => $body];
        };
    }

    private function shipment($id, array $overrides = [])
    {
        return array_merge([
            'id' => $id, 'shipment_number' => (string) $id, 'order_id' => 1234, 'status' => 'shipped',
            'type' => 'simple', 'tracking_id' => 'T'.$id, 'tracking_url' => 'https://track.example.org/'.$id,
            'shipping_provider_title' => 'DHL', 'date_sent' => '2026-09-03T10:00:00',
        ], $overrides);
    }

    public function testCredentialsGlobalScope()
    {
        $c = ShiptasticApi::credentials(null);

        $this->assertSame('https://global.example.org/', $c['url']);
        $this->assertSame('gk', $c['key']);
        $this->assertSame('gs', $c['secret']);
        $this->assertSame('wp-json', $c['rest_path']);
        $this->assertSame('wp-admin', $c['admin_path']);
        $this->assertSame('global', $c['scope']);
    }

    public function testCredentialsMailboxScope()
    {
        \WooCommerce::$mailbox_enabled = true;

        $c = ShiptasticApi::credentials(wcst_test_mailbox(7));

        $this->assertSame('https://shop.example.org/', $c['url']);
        $this->assertSame('mk', $c['key']);
        $this->assertSame('ms', $c['secret']);
        $this->assertSame('7', $c['scope']);
    }

    public function testCredentialsFallBackToDefaultsForEmptyPaths()
    {
        \WooCommerce::$global_settings['woocommerce.rest_path'] = '';
        \WooCommerce::$global_settings['woocommerce.admin_path'] = '';

        $c = ShiptasticApi::credentials(null);

        $this->assertSame('wp-json', $c['rest_path']);
        $this->assertSame('wp-admin', $c['admin_path']);
    }

    public function testRequestUrlAndCacheKey()
    {
        $c = ShiptasticApi::credentials(null);

        $this->assertSame(
            'https://global.example.org/wp-json/wc/v3/shipments?consumer_key=gk&consumer_secret=gs&order_id=1234&per_page=10&type=simple',
            ShiptasticApi::requestUrl($c, 1234)
        );
        $this->assertSame('wcst_shipments_global_1234', ShiptasticApi::cacheKey('global', 1234));
        $this->assertSame('wcst_shipments_7_1234', ShiptasticApi::cacheKey('7', 1234));
    }

    public function testFetchParsesAndCachesShipments()
    {
        $this->transport(200, json_encode([$this->shipment(11), $this->shipment(12), 'junk', ['no' => 'id']]));

        $result = ShiptasticApi::fetch(1234);

        $this->assertSame('', $result['error']);
        $this->assertSame([11, 12], array_column($result['shipments'], 'id'));
        $this->assertSame([11, 12], array_column(\Cache::$store['wcst_shipments_global_1234'], 'id'));
        $this->assertCount(1, $this->requested);
        $this->assertStringStartsWith('https://global.example.org/wp-json/wc/v3/shipments?', $this->requested[0]);
        // Cached for 60 minutes, like the orders.
        $this->assertInstanceOf(\Carbon\Carbon::class, \Cache::$ttls['wcst_shipments_global_1234']);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes(\Cache::$ttls['wcst_shipments_global_1234']), 1);
    }

    public function testFetchCachesEmptyLists()
    {
        $this->transport(200, '[]');

        $result = ShiptasticApi::fetch(1234);

        $this->assertSame([], $result['shipments']);
        $this->assertSame([], \Cache::$store['wcst_shipments_global_1234']);
    }

    public function testFetchUnwrapsShiptasticsWrappedCollectionItems()
    {
        // Real Shiptastic responses wrap every shipment in {data, headers, status}.
        $this->transport(200, json_encode([
            ['data' => $this->shipment(11), 'headers' => [], 'status' => 200],
            ['data' => ['no' => 'id'], 'headers' => [], 'status' => 200],
            $this->shipment(12),
        ]));

        $result = ShiptasticApi::fetch(1234);

        $this->assertSame('', $result['error']);
        $this->assertSame([11, 12], array_column($result['shipments'], 'id'));
        $this->assertSame('11', $result['shipments'][0]['shipment_number']);
        $this->assertSame([11, 12], array_column(\Cache::$store['wcst_shipments_global_1234'], 'id'));
    }

    public function testFetchTreats404AsErrorAndDoesNotCache()
    {
        $this->transport(404, json_encode(['code' => 'rest_no_route', 'message' => 'No route']));

        $result = ShiptasticApi::fetch(1234);

        $this->assertSame([], $result['shipments']);
        $this->assertStringContainsString('404', $result['error']);
        $this->assertStringContainsString('rest_no_route', $result['error']);
        $this->assertArrayNotHasKey('wcst_shipments_global_1234', \Cache::$store);
        $this->assertCount(1, \Log::$errors);
        $this->assertStringNotContainsString('consumer_secret=gs', \Log::$errors[0], 'secrets must not be logged');
        $this->assertFalse($result['transport']);
    }

    public function testFetchTreatsGarbageBodyAsError()
    {
        $this->transport(200, '<html>maintenance</html>');

        $result = ShiptasticApi::fetch(1234);

        $this->assertNotSame('', $result['error']);
        $this->assertStringContainsString('invalid response body', $result['error']);
        $this->assertArrayNotHasKey('wcst_shipments_global_1234', \Cache::$store);
    }

    public function testFetchTreatsObjectBodyAsError()
    {
        $this->transport(200, json_encode(['code' => 'rest_forbidden', 'message' => 'x']));

        $result = ShiptasticApi::fetch(1234);

        $this->assertNotSame('', $result['error']);
        $this->assertArrayNotHasKey('wcst_shipments_global_1234', \Cache::$store);
    }

    public function testFetchCatchesTransportExceptions()
    {
        ShiptasticApi::$transport = function ($url) {
            throw new \RuntimeException('timeout');
        };

        $result = ShiptasticApi::fetch(1234);

        $this->assertSame('timeout', $result['error']);
        $this->assertCount(1, \Log::$errors);
        $this->assertTrue($result['transport']);
    }

    public function testCachedAndForget()
    {
        $this->assertNull(ShiptasticApi::cached(1234));

        \Cache::$store['wcst_shipments_global_1234'] = [$this->shipment(11)];
        $this->assertSame([11], array_column(ShiptasticApi::cached(1234), 'id'));

        \Cache::$store['wcst_shipments_global_1235'] = [];
        ShiptasticApi::forget([1234, 1235]);

        $this->assertSame([], \Cache::$store);
    }

    public function testMailboxScopeUsesMailboxCacheKey()
    {
        \WooCommerce::$mailbox_enabled = true;
        $this->transport(200, json_encode([$this->shipment(11)]));

        ShiptasticApi::fetch(1234, wcst_test_mailbox(7));

        $this->assertArrayHasKey('wcst_shipments_7_1234', \Cache::$store);
        $this->assertStringStartsWith('https://shop.example.org/', $this->requested[0]);
    }
}
