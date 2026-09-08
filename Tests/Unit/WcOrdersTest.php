<?php

namespace Modules\WooCommerceShiptastic\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Modules\WooCommerceShiptastic\Services\WcOrders;

require_once __DIR__.'/Stubs.php';
require_once __DIR__.'/../../Services/WcOrders.php';

class WcOrdersTest extends TestCase
{
    protected function setUp(): void
    {
        \Cache::$store = [];
        \Cache::$ttls = [];
        \Log::$errors = [];
        \WooCommerce::reset();
    }

    private function order($id, $date)
    {
        return ['id' => $id, 'number' => (string) $id, 'date_created' => $date, 'currency' => 'EUR'];
    }

    public function testCacheKeyMatchesThePaidModuleForGlobalAndMailboxScope()
    {
        $this->assertSame('wc_orders_a@example.org', WcOrders::cacheKey('a@example.org'));

        \WooCommerce::$mailbox_enabled = true;
        $this->assertSame('wc_orders_7_a@example.org', WcOrders::cacheKey('a@example.org', wcst_test_mailbox(7)));

        // Mailbox present but without its own settings → global key.
        \WooCommerce::$mailbox_enabled = false;
        $this->assertSame('wc_orders_a@example.org', WcOrders::cacheKey('a@example.org', wcst_test_mailbox(7)));
    }

    public function testMergeDedupesSortsNewestFirstAndCaps()
    {
        $lists = [
            [$this->order(1, '2026-01-01T10:00:00'), $this->order(2, '2026-03-01T10:00:00')],
            [$this->order(2, '2026-03-01T10:00:00'), $this->order(3, '2026-02-01T10:00:00'),
             $this->order(4, '2026-04-01T10:00:00'), $this->order(5, '2026-05-01T10:00:00'),
             $this->order(6, '2026-06-01T10:00:00')],
            'garbage',
            [['no-id' => true]],
        ];

        $ids = array_column(WcOrders::merge($lists), 'id');

        $this->assertSame([6, 5, 4, 2, 3], $ids);
    }

    public function testCachedReportsAllCachedOnlyWhenEveryEmailIsCached()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-01-01T10:00:00')];

        $result = WcOrders::cached(['a@example.org', 'b@example.org']);
        $this->assertFalse($result['all_cached']);
        $this->assertSame([1], array_column($result['orders'], 'id'));
        $this->assertSame([], \WooCommerce::$searched, 'cached() must never call the API');

        \Cache::$store['wc_orders_b@example.org'] = [];
        $result = WcOrders::cached(['a@example.org', 'b@example.org']);
        $this->assertTrue($result['all_cached']);
    }

    public function testFetchUsesCacheFillsMissesAndCachesEmptyResults()
    {
        \Cache::$store['wc_orders_a@example.org'] = [$this->order(1, '2026-01-01T10:00:00')];
        \WooCommerce::$responses['b@example.org'] = ['error' => '', 'data' => [$this->order(2, '2026-02-01T10:00:00')]];
        \WooCommerce::$responses['c@example.org'] = ['error' => '', 'data' => []];

        $orders = WcOrders::fetch(['a@example.org', 'b@example.org', 'c@example.org']);

        $this->assertSame(['b@example.org', 'c@example.org'], \WooCommerce::$searched);
        $this->assertSame([2, 1], array_column($orders, 'id'));
        $this->assertSame([], \Cache::$store['wc_orders_c@example.org']);

        // Cached for the same 60 minutes the official module uses.
        $this->assertInstanceOf(\Carbon\Carbon::class, \Cache::$ttls['wc_orders_b@example.org']);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes(\Cache::$ttls['wc_orders_b@example.org']), 1);
    }

    public function testFetchLogsErrorsAndDoesNotCacheThem()
    {
        \WooCommerce::$responses['a@example.org'] = ['error' => 'HTTP Status Code: 500', 'data' => []];

        $orders = WcOrders::fetch(['a@example.org']);

        $this->assertSame([], $orders);
        $this->assertCount(1, \Log::$errors);
        $this->assertArrayNotHasKey('wc_orders_a@example.org', \Cache::$store);
    }

    public function testFetchUsesMailboxKeyWhenMailboxHasOwnSettings()
    {
        \WooCommerce::$mailbox_enabled = true;
        \WooCommerce::$responses['a@example.org'] = ['error' => '', 'data' => [$this->order(9, '2026-01-01T10:00:00')]];

        WcOrders::fetch(['a@example.org'], wcst_test_mailbox(7));

        $this->assertArrayHasKey('wc_orders_7_a@example.org', \Cache::$store);
    }
}
