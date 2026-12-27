<?php

declare(strict_types=1);

namespace HiTechCloud\Reseller\Tests;

use HiTechCloud\Reseller\HostBill\ClientFactory;
use HiTechCloud\Reseller\HostBill\Links;
use HiTechCloud\Reseller\HostBill\Settings;
use HiTechCloud\Reseller\Tests\Support\HostBillDb;
use HiTechCloud\Reseller\Tests\Support\MockApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Drives the HostBill Hosting module hitechcloud_storage as HostBill would (connect, setAccount,
 * product options, Create/Suspend/…), against a mocked User API.
 */
final class ModuleTest extends TestCase
{
    /** key => [routes (any-of), needs input, client]. Generated from the group. */
    private const ACTIONS = [
        'show_credentials' => [['GET /service/@id/s3/credentials'], false, true],
        'bucket_create' => [['POST /service/@id/s3/buckets'], true, true],
        'bucket_delete' => [['DELETE /service/@id/s3/buckets/@bucket'], true, true],
        'subuser_create' => [['POST /service/@id/s3/subusers'], true, true],
        'subuser_delete' => [['DELETE /service/@id/s3/subusers/@subuser'], true, true],
        'rotate_key' => [['POST /service/@id/s3/key'], false, true],
    ];

    private MockApi $api;

    protected function setUp(): void
    {
        HostBillDb::reset();
        Settings::forget();
        $this->api = new MockApi();
        ClientFactory::setTestHandler($this->api->handler(), static function (): void {
        });
    }

    protected function tearDown(): void
    {
        ClientFactory::setTestHandler(null);
    }

    private function module(array $options = [], array $account = []): \hitechcloud_storage
    {
        $m = new \hitechcloud_storage();
        $m->connect(['host' => 'ote.hitechcloud.vn', 'password' => 'hbuat_testtokentesttoken']);
        $m->setTestOptions($options + ['product_id' => '1234', 'cycle' => 'auto', 'on_suspend' => 'local', 'on_terminate' => 'end', 'auto_pay' => '1', 'client_actions' => '1', 'option_map' => '']);
        $m->setAccount($account + ['id' => 77, 'client_id' => 5, 'billingcycle' => 'Annually', 'domain' => 'example.com', 'status' => 'Active']);
        $m->setAccountConfig(['csr' => ['value' => "-----BEGIN CERTIFICATE REQUEST-----\nMIIB\n-----END CERTIFICATE REQUEST-----"]]);

        return $m;
    }

    public function testCreateOrdersPaysAndFillsDetails(): void
    {
        $order = ['order_num' => 'O1', 'invoice_id' => 991, 'items' => [['id' => 700000077]]];
        $this->api->on('POST /order/1234', $order)->on('POST /certificate/order', $order)->on('POST /invoice/991/credit', ['success' => true]);
        $m = $this->module();
        self::assertTrue($m->Create(), implode('; ', $m->getLastError()));
        self::assertContains('POST /order/1234', $this->api->calls());
        self::assertSame('700000077', $m->getDetails()['option1']['value']);
        $this->assertSame('Bearer hbuat_testtokentesttoken', $this->api->requests[0]['headers']['Authorization'][0]);
    }

    public function testUnpaidOrderIsAnErrorAndRetryOnlyPays(): void
    {
        $this->api->on('POST /order/1234', ['order_num' => 'O1', 'invoice_id' => 991, 'items' => [['id' => 700000077]]])
            ->on('POST /certificate/order', ['order_num' => 'O1', 'invoice_id' => 991, 'items' => [['id' => 700000077]]])
            ->on('POST /invoice/991/credit', ['error' => ['Insufficient credit']]);
        $m = $this->module();
        self::assertFalse($m->Create());
        self::assertStringContainsString('Insufficient credit', implode(' ', $m->getLastError()));
        $this->api->on('POST /invoice/991/credit', ['success' => true]);
        self::assertTrue($this->module()->Create());
        self::assertCount(1, array_filter($this->api->calls(), static fn ($c) => in_array($c, ['POST /order/1234', 'POST /certificate/order'], true)));
    }

    public function testSuspendTerminateRenewal(): void
    {
        Links::save(Links::SERVICE, 77, 'ote', ['remote_id' => 700000077]);
        $this->api->fallback = ['success' => true, 'vms' => [['id' => 'vm1']]];
        self::assertTrue($this->module()->Suspend());
        self::assertNotSame('', (string) Links::find(Links::SERVICE, 77, 'ote')['note']);
        $this->api->on('GET /service/700000077', ['service' => ['id' => 700000077, 'status' => 'Active']])
            ->on('POST /service/700000077/cancel', ['success' => true])
            ->on('POST /service/700000077/renew', ['invoice_id' => 992])
            ->on('POST /invoice/992/credit', ['success' => true]);
        self::assertTrue($this->module(['on_terminate' => 'immediate'])->Terminate());
        self::assertTrue($this->api->bodyOf('POST /service/700000077/cancel')['immediate']);
        self::assertTrue($this->module()->Renewal());
        self::assertContains('POST /invoice/992/credit', $this->api->calls());
    }

    public function testManualLinkFromDetails(): void
    {
        $m = $this->module();
        $m->setTestDetails(['option1' => '700000123']);
        $m->hcParams();
        self::assertSame(700000123, (int) Links::find(Links::SERVICE, 77, 'ote')['remote_id']);
    }

    public function testChangePackageRefusedWhenNotOffered(): void
    {
        Links::save(Links::SERVICE, 77, 'ote', ['remote_id' => 700000077, 'product_id' => 1234]);
        $this->api->on('GET /service/700000077/upgrade', ['upgrades' => [['id' => 1]]]);
        $m = $this->module(['product_id' => '5555']);
        self::assertFalse($m->ChangePackage());
        self::assertStringContainsString('does not offer', implode(' ', $m->getLastError()));
    }

    public function testClientViewListsOnlyRoutesOfTheService(): void
    {
        Links::save(Links::SERVICE, 77, 'ote', ['remote_id' => 700000077]);
        $methods = [];
        foreach (self::ACTIONS as $a) {
            foreach (explode(' + ', $a[0][0]) as $r) {
                [$verb, $route] = explode(' ', $r, 2);
                $methods[] = ['method' => $verb, 'route' => $route];
            }
        }
        $this->api->on('GET /service/700000077/methods', ['methods' => $methods])
            ->on('GET /service/700000077', ['service' => ['id' => 700000077, 'status' => 'Active', 'password' => 'hidden-pass']]);
        $this->api->fallback = ['success' => true];
        $vars = $this->module()->hcClientView(false, 'vietnamese');
        self::assertSame('', $vars['hc_error']);
        self::assertStringNotContainsString('hidden-pass', (string) json_encode($vars));
        $shown = array_column($vars['hc_actions'], 'key');
        foreach (self::ACTIONS as $key => $a) {
            if ($a[2]) {
                self::assertContains($key, $shown);
            }
        }
        $this->api->on('GET /service/700000077/methods', ['methods' => []]);
        self::assertSame([], $this->module()->hcClientView(false, 'english')['hc_actions']);
    }

    /** @return iterable<string, array{string}> */
    public static function clientActions(): iterable
    {
        foreach (self::ACTIONS as $key => $a) {
            if ($a[2] && !$a[1]) {
                yield $key => [$key];
            }
        }
        yield 'none' => [''];
    }

    #[DataProvider('clientActions')]
    public function testClientActionNeedsTokenThenCallsUpstream(string $key): void
    {
        if ($key === '') {
            self::assertTrue(true);

            return;
        }
        Links::save(Links::SERVICE, 77, 'ote', ['remote_id' => 700000077]);
        $methods = [];
        foreach (explode(' + ', self::ACTIONS[$key][0][0]) as $r) {
            [$verb, $route] = explode(' ', $r, 2);
            $methods[] = ['method' => $verb, 'route' => $route];
        }
        $this->api->on('GET /service/700000077/methods', ['methods' => $methods])
            ->on('GET /service/700000077', ['service' => ['id' => 700000077, 'status' => 'Active']]);
        $this->api->fallback = ['success' => true, 'vms' => [['id' => 'vm1']], 'url' => 'https://console.example/x', 'details' => ['key' => 'LIC-1']];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['hc_action' => $key];
        $before = count($this->api->requests);
        $refused = $this->module()->hcClientView(false, 'english');
        self::assertNull($refused['hc_result']);
        $vars = $this->module()->hcClientView(true, 'english');
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        self::assertIsArray($vars['hc_result']);
        self::assertGreaterThan($before + 4, count($this->api->requests));
    }

    public function testTestConnection(): void
    {
        $this->api->on('GET /details', ['client' => ['id' => 1]]);
        self::assertTrue($this->module()->testConnection());
    }
}
