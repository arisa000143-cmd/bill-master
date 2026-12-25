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

final class Phase5SimplifiedBillingAndAdsTest extends TestCase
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

    public function testSimpleCustomerImportDuplicatePhoneNonGstAndIsolatedNumbering(): void
    {
        $reg = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Amit Kumar',
            'email' => 'amit@example.com',
            'password' => 'StrongPass@123',
        ]);
        $token = $reg['body']['data']['tokens']['access_token'];

        // Business A: Non-GST registered
        $bizA = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'MNet Broadband',
            'gst_registered' => false,
            'invoice_prefix' => 'BM',
            'starting_invoice_number' => 1,
        ], ['authorization' => 'Bearer ' . $token]);
        $this->assertSame(201, $bizA['status']);
        $bizAId = (string) $bizA['body']['data']['id'];
        $hA = ['authorization' => 'Bearer ' . $token, 'x-business-id' => $bizAId];

        // Business B: Separate numbering sequence
        $bizB = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'Kumar Fiber',
            'gst_registered' => false,
            'invoice_prefix' => 'BM',
            'starting_invoice_number' => 1,
        ], ['authorization' => 'Bearer ' . $token]);
        $bizBId = (string) $bizB['body']['data']['id'];
        $hB = ['authorization' => 'Bearer ' . $token, 'x-business-id' => $bizBId];

        // Reject customer missing address
        $badCust = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Incomplete',
            'phone' => '9876543210',
        ], $hA);
        $this->assertSame(422, $badCust['status']);

        // Add 3-field customer
        $c1 = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Rahul Singh',
            'phone' => '+91 98765 43210',
            'address' => 'Sector 14, Noida',
        ], $hA);
        $this->assertSame(201, $c1['status']);
        $this->assertSame('9876543210', $c1['body']['data']['phone']);
        $custId = (int) $c1['body']['data']['id'];

        // Duplicate phone rejected
        $dup = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Duplicate Rahul',
            'phone' => '9876543210',
            'address' => 'Other address',
        ], $hA);
        $this->assertSame(409, $dup['status']);
        $this->assertSame('duplicate_phone', $dup['body']['error']['code']);

        // Batch contact import detects duplicate and imports new contact
        $imp = $this->callApi('POST', '/api/v1/customers/import', [
            'contacts' => [
                ['name' => 'Rahul Again', 'phone' => '9876543210'],
                ['name' => 'Sonia', 'phone' => '9988776655'],
            ],
        ], $hA);
        $this->assertSame(201, $imp['status']);
        $this->assertSame(1, $imp['body']['data']['imported_count']);
        $this->assertSame(1, $imp['body']['data']['duplicate_count']);

        // Non-GST business forces gst_invoice -> non_gst_invoice with 0 tax
        $inv1 = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => $custId,
            'invoice_type' => 'gst_invoice',
            'invoice_date' => date('Y-m-d'),
            'amount_paid' => 500,
            'payment_method' => 'upi',
            'items' => [
                ['item_name' => '100 Mbps Plan', 'quantity' => 1, 'rate' => 800, 'gst_rate' => 18],
            ],
        ], $hA);
        $this->assertSame(201, $inv1['status']);
        $this->assertSame('BM-000001', $inv1['body']['data']['invoice']['invoice_number']);
        $this->assertSame('non_gst_invoice', $inv1['body']['data']['invoice']['invoice_type']);
        $this->assertEquals(0.0, (float) $inv1['body']['data']['invoice']['total_tax']);
        $this->assertEquals(800.0, (float) $inv1['body']['data']['invoice']['grand_total']);
        $this->assertEquals(300.0, (float) $inv1['body']['data']['invoice']['balance_due']);

        // Second invoice in Business A -> BM-000002
        $inv2 = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => $custId,
            'invoice_date' => date('Y-m-d'),
            'items' => [['item_name' => 'Router', 'quantity' => 1, 'rate' => 1200]],
        ], $hA);
        $this->assertSame('BM-000002', $inv2['body']['data']['invoice']['invoice_number']);

        // Business B starts its own BM-000001 sequence
        $cB = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Cust B',
            'phone' => '9000011111',
            'address' => 'Delhi',
        ], $hB);
        $invB = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => (int) $cB['body']['data']['id'],
            'invoice_date' => date('Y-m-d'),
            'items' => [['item_name' => 'Plan', 'quantity' => 1, 'rate' => 600]],
        ], $hB);
        $this->assertSame('BM-000001', $invB['body']['data']['invoice']['invoice_number']);

        // Cannot delete customer with bills
        $delFail = $this->callApi('DELETE', "/api/v1/customers/{$custId}", [], $hA);
        $this->assertSame(409, $delFail['status']);

        // Customer profile summary
        $profile = $this->callApi('GET', "/api/v1/customers/{$custId}/ledger", [], $hA);
        $this->assertSame(2, $profile['body']['data']['summary']['total_bills']);
        $this->assertEquals(2000.0, (float) $profile['body']['data']['summary']['total_sales']);
        $this->assertEquals(500.0, (float) $profile['body']['data']['summary']['total_paid']);
        $this->assertEquals(1500.0, (float) $profile['body']['data']['summary']['pending_balance']);
    }

    public function testAdConfigAndSuperAdminControls(): void
    {
        $cfg = $this->callApi('GET', '/api/v1/ads/config');
        $this->assertSame(200, $cfg['status']);
        $this->assertTrue($cfg['body']['data']['ads_enabled']);
        $this->assertSame('ca-app-pub-3940256099942544/6300978111', $cfg['body']['data']['banner_units']['dashboard']);

        // Super Admin disables items placement
        $adminLogin = $this->callApi('POST', '/api/v1/auth/login', [
            'email' => 'superadmin@billmaster.local',
            'password' => 'Admin@123456',
        ]);
        $adminToken = $adminLogin['body']['data']['tokens']['access_token'];

        $upd = $this->callApi('PUT', '/api/v1/admin/ads', [
            'placement_items' => false,
        ], ['authorization' => 'Bearer ' . $adminToken]);
        $this->assertSame(200, $upd['status']);

        $cfgAfter = $this->callApi('GET', '/api/v1/ads/config');
        $this->assertFalse($cfgAfter['body']['data']['placements']['items']);
        $this->assertNull($cfgAfter['body']['data']['banner_units']['items']);
    }
}
