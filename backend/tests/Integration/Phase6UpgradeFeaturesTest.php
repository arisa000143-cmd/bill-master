<?php

declare(strict_types=1);

namespace BillMaster\Tests\Integration;

use BillMaster\Core\App;
use BillMaster\Core\Database;
use BillMaster\Core\Migrator;
use BillMaster\Core\Request;
use BillMaster\Core\Router;
use PDO;
use PHPUnit\Framework\TestCase;

final class Phase6UpgradeFeaturesTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        Database::reset();
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        Database::setConnection($pdo, 'sqlite');

        Migrator::run($pdo, 'sqlite', dirname(__DIR__, 2) . '/database/migrations');
        require dirname(__DIR__, 2) . '/database/seed.php';
        $this->router = App::buildRouter();
    }

    private function callApi(string $method, string $path, array $body = [], array $headers = []): array
    {
        $parts = explode('?', $path, 2);
        $query = [];
        if (isset($parts[1])) {
            parse_str($parts[1], $query);
        }
        $req = new Request($method, $parts[0], $query, $headers, $body);
        $res = $this->router->dispatch($req);
        return ['status' => $res->status(), 'body' => $res->body()];
    }

    public function testServicesImeiWalkInSplitAndDuplicatePaymentPrevention(): void
    {
        $reg = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Vikram',
            'email' => 'vikram@example.com',
            'password' => 'StrongPass@123',
        ]);
        $token = $reg['body']['data']['tokens']['access_token'];

        $biz = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'Vikram Mobile & Fiber',
            'gst_registered' => false,
            'invoice_prefix' => 'BM',
        ], ['authorization' => 'Bearer ' . $token]);
        $bizId = (string) $biz['body']['data']['id'];
        $h = ['authorization' => 'Bearer ' . $token, 'x-business-id' => $bizId];

        // 1. Create a Service (no stock deduction) and a Product with IMEI
        $srv = $this->callApi('POST', '/api/v1/products', [
            'name' => '100 Mbps Broadband Plan',
            'item_type' => 'service',
            'selling_price' => 800,
        ], $h);
        $this->assertSame(201, $srv['status']);
        $srvId = (int) $srv['body']['data']['id'];

        $phone = $this->callApi('POST', '/api/v1/products', [
            'name' => '5G Router',
            'item_type' => 'product',
            'imei_serial' => 'SN-99887766',
            'hsn_sac' => '8517',
            'selling_price' => 2000,
            'opening_stock' => 5,
        ], $h);
        $this->assertSame(201, $phone['status']);
        $phoneId = (int) $phone['body']['data']['id'];

        // 2. Walk-in customer invoice with Service + Split Payment (500 cash + 300 upi = 800)
        $walkInInv = $this->callApi('POST', '/api/v1/invoices', [
            'walk_in' => true,
            'invoice_date' => date('Y-m-d'),
            'payment_method' => 'split',
            'payment_splits' => [
                ['method' => 'cash', 'amount' => 500],
                ['method' => 'upi', 'amount' => 300, 'reference_number' => 'UPI-101'],
            ],
            'items' => [
                ['product_id' => $srvId, 'item_name' => '100 Mbps Broadband Plan', 'quantity' => 1, 'rate' => 800],
            ],
        ], $h);
        $this->assertSame(201, $walkInInv['status']);
        $this->assertEquals(800.0, (float) $walkInInv['body']['data']['invoice']['amount_paid']);
        $this->assertSame('paid', $walkInInv['body']['data']['invoice']['payment_status']);

        // 3. Overdue invoice for a regular customer
        $cust = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Ramesh',
            'phone' => '9876500001',
            'address' => 'Mumbai',
        ], $h);
        $custId = (int) $cust['body']['data']['id'];

        $inv2 = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => $custId,
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'amount_paid' => 400,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $phoneId, 'item_name' => '5G Router', 'quantity' => 1, 'rate' => 2000],
            ],
        ], $h);
        $this->assertSame(201, $inv2['status']);
        $this->assertSame('SN-99887766', $inv2['body']['data']['items'][0]['imei_serial']);

        // 4. Duplicate payment prevention
        $p1 = $this->callApi('POST', '/api/v1/payments', [
            'payment_direction' => 'in',
            'party_type' => 'customer',
            'party_id' => $custId,
            'amount' => 500,
            'payment_date' => date('Y-m-d'),
            'payment_method' => 'upi',
            'reference_number' => 'UTR-DUPLICATE-1',
            'idempotency_key' => 'key-123',
        ], $h);
        $this->assertSame(201, $p1['status']);
        $payId = (int) $p1['body']['data']['id'];

        $pDup = $this->callApi('POST', '/api/v1/payments', [
            'payment_direction' => 'in',
            'party_type' => 'customer',
            'party_id' => $custId,
            'amount' => 500,
            'payment_date' => date('Y-m-d'),
            'payment_method' => 'upi',
            'reference_number' => 'UTR-DUPLICATE-1',
            'idempotency_key' => 'key-123',
        ], $h);
        $this->assertSame(409, $pDup['status']);
        $this->assertSame('duplicate_payment', $pDup['body']['error']['code']);

        // 5. Payment receipt HTML
        $receipt = $this->callApi('GET', "/api/v1/payments/{$payId}/receipt", [], $h);
        $this->assertSame(200, $receipt['status']);
        $this->assertStringContainsString('Payment Receipt', (string) $receipt['body']);

        // 6. Customer Ledger unified transactions & date filter
        $ledger = $this->callApi('GET', "/api/v1/customers/{$custId}/ledger", [], $h);
        $this->assertSame(200, $ledger['status']);
        $this->assertNotEmpty($ledger['body']['data']['transactions']);
        $this->assertEquals(900.0, (float) $ledger['body']['data']['summary']['total_paid']);

        // 7. Dashboard metrics (total_sales, payments_received, overdue_count)
        $dash = $this->callApi('GET', '/api/v1/reports/dashboard', [], $h);
        $this->assertSame(200, $dash['status']);
        $this->assertEquals(2800.0, (float) $dash['body']['data']['total_sales']);
        $this->assertEquals(1700.0, (float) $dash['body']['data']['payments_received']);
        $this->assertSame(1, $dash['body']['data']['overdue_count']);
    }
}
