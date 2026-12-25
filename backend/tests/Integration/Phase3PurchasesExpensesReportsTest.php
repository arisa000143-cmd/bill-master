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

final class Phase3PurchasesExpensesReportsTest extends TestCase
{
    private Router $router;
    private string $token;
    private string $businessId;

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
        $reg = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Kiran Verma',
            'email' => 'kiran@example.com',
            'password' => 'StrongPass@123',
        ]);
        $this->token = $reg['body']['data']['tokens']['access_token'];

        $biz = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'Verma Wholesale',
            'state' => 'Karnataka',
            'gst_registered' => true,
            'gstin' => '29AAPFU0939F1ZV',
        ], ['authorization' => 'Bearer ' . $this->token]);
        $this->businessId = (string) $biz['body']['data']['id'];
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

    public function testPurchasesExpensesPaymentsAndPnlFlow(): void
    {
        $h = ['authorization' => 'Bearer ' . $this->token, 'x-business-id' => $this->businessId];
        $today = date('Y-m-d');

        // 1. Create product with 0 stock
        $prod = $this->callApi('POST', '/api/v1/products', [
            'name' => 'Wireless Mouse',
            'purchase_price' => 400,
            'selling_price' => 700,
            'gst_rate' => 18,
            'opening_stock' => 0,
        ], $h);
        $prodId = (int) $prod['body']['data']['id'];

        // 2. Create supplier & record purchase of 10 units @ 400 + 18% GST = 4720
        $sup = $this->callApi('POST', '/api/v1/suppliers', ['name' => 'Tech Distributors'], $h);
        $supId = (int) $sup['body']['data']['id'];

        $pur = $this->callApi('POST', '/api/v1/purchases', [
            'supplier_id' => $supId,
            'purchase_type' => 'purchase_invoice',
            'purchase_date' => $today,
            'items' => [
                ['product_id' => $prodId, 'item_name' => 'Wireless Mouse', 'quantity' => 10, 'rate' => 400, 'gst_rate' => 18],
            ],
        ], $h);
        $this->assertSame(201, $pur['status']);

        // Stock should now be 10
        $prods = $this->callApi('GET', '/api/v1/products', [], $h);
        $this->assertEquals(10.0, (float) $prods['body']['data'][0]['current_stock']);

        // 3. Create customer & sell 5 units @ 700 + 18% GST = 3500 + 630 = 4130
        $cust = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Retail Buyer',
            'phone' => '9123456780',
            'address' => 'MG Road, Bengaluru',
            'state' => 'Karnataka',
        ], $h);
        $custId = (int) $cust['body']['data']['id'];

        $inv = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => $custId,
            'invoice_type' => 'gst_invoice',
            'invoice_date' => $today,
            'items' => [
                ['product_id' => $prodId, 'item_name' => 'Wireless Mouse', 'quantity' => 5, 'rate' => 700, 'gst_rate' => 18],
            ],
        ], $h);
        $this->assertSame(201, $inv['status']);
        $invId = (int) $inv['body']['data']['invoice']['id'];

        // 4. Record full customer payment of 4130
        $pay = $this->callApi('POST', '/api/v1/payments', [
            'payment_direction' => 'in',
            'party_type' => 'customer',
            'party_id' => $custId,
            'invoice_id' => $invId,
            'amount' => 4130,
            'payment_date' => $today,
            'payment_method' => 'upi',
        ], $h);
        $this->assertSame(201, $pay['status']);

        // 5. Record expense of 500
        $exp = $this->callApi('POST', '/api/v1/expenses', [
            'title' => 'Courier Charges',
            'amount' => 500,
            'expense_date' => $today,
            'payment_method' => 'cash',
        ], $h);
        $this->assertSame(201, $exp['status'], json_encode($exp['body']));

        // 6. Verify P&L and Dashboard
        $pnl = $this->callApi('GET', "/api/v1/reports/profit-loss?from={$today}&to={$today}", [], $h);
        $this->assertSame(200, $pnl['status']);
        $this->assertEquals(4130.00, (float) $pnl['body']['data']['gross_sales']);
        $this->assertEquals(630.00, (float) $pnl['body']['data']['tax_collected']);
        $this->assertEquals(3500.00, (float) $pnl['body']['data']['net_sales']);
        $this->assertEquals(4000.00, (float) $pnl['body']['data']['net_purchases']);
        $this->assertEquals(500.00, (float) $pnl['body']['data']['total_expenses']);
        $this->assertEquals(-1000.00, (float) $pnl['body']['data']['actual_net_profit']);

        $dash = $this->callApi('GET', '/api/v1/reports/dashboard', [], $h);
        $this->assertSame(200, $dash['status']);
        $this->assertEquals(4130.00, (float) $dash['body']['data']['today_sales']);
        $this->assertEquals(0.00, (float) $dash['body']['data']['pending_payments']);
    }
}
