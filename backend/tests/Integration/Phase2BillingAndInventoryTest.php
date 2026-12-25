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

final class Phase2BillingAndInventoryTest extends TestCase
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
            'name' => 'Priya Patel',
            'email' => 'priya@example.com',
            'password' => 'StrongPass@123',
        ]);
        $this->token = $reg['body']['data']['tokens']['access_token'];

        $biz = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'Patel Electronics',
            'state' => 'Gujarat',
            'gst_registered' => true,
            'gstin' => '24AAPFU0939F1ZV',
            'invoice_prefix' => 'PE',
        ], ['authorization' => 'Bearer ' . $this->token]);
        $this->businessId = (string) $biz['body']['data']['id'];
    }

    private function callApi(string $method, string $path, array $body = [], array $headers = []): array
    {
        $parts = explode('?', $path, 2);
        $cleanPath = $parts[0];
        $query = [];
        if (isset($parts[1])) {
            parse_str($parts[1], $query);
        }
        $req = new Request($method, $cleanPath, $query, $headers, $body);
        $res = $this->router->dispatch($req);
        return ['status' => $res->status(), 'body' => $res->body(), 'headers' => $res->headers()];
    }

    public function testGstInvoiceStockDeductionAndPdfGeneration(): void
    {
        $h = [
            'authorization' => 'Bearer ' . $this->token,
            'x-business-id' => $this->businessId,
        ];

        // Create product with 10 opening stock
        $prod = $this->callApi('POST', '/api/v1/products', [
            'name' => 'LED Monitor 24"',
            'sku' => 'MON-24',
            'purchase_price' => 7000,
            'selling_price' => 10000,
            'gst_rate' => 18,
            'opening_stock' => 10,
            'low_stock_threshold' => 3,
        ], $h);
        $this->assertSame(201, $prod['status']);
        $prodId = (int) $prod['body']['data']['id'];

        // Create intra-state customer (Gujarat) with 3 mandatory fields
        $cust = $this->callApi('POST', '/api/v1/customers', [
            'name' => 'Mehta Corp',
            'phone' => '9988776655',
            'address' => '12 CG Road, Ahmedabad',
            'state' => 'Gujarat',
        ], $h);
        $this->assertSame(201, $cust['status']);
        $custId = (int) $cust['body']['data']['id'];

        // Create GST invoice for 2 monitors @ 10000 with 18% GST = 20000 + 3600 = 23600
        $inv = $this->callApi('POST', '/api/v1/invoices', [
            'customer_id' => $custId,
            'invoice_type' => 'gst_invoice',
            'invoice_date' => '2026-12-24',
            'amount_paid' => 10000,
            'items' => [
                [
                    'product_id' => $prodId,
                    'item_name' => 'LED Monitor 24"',
                    'quantity' => 2,
                    'rate' => 10000,
                    'gst_rate' => 18,
                ],
            ],
        ], $h);

        $this->assertSame(201, $inv['status']);
        $invoice = $inv['body']['data']['invoice'];
        $this->assertSame('PE-000001', $invoice['invoice_number']);
        $this->assertEquals(20000.00, (float) $invoice['subtotal']);
        $this->assertEquals(1800.00, (float) $invoice['cgst_amount']);
        $this->assertEquals(1800.00, (float) $invoice['sgst_amount']);
        $this->assertEquals(0.00, (float) $invoice['igst_amount']);
        $this->assertEquals(23600.00, (float) $invoice['grand_total']);
        $this->assertEquals(13600.00, (float) $invoice['balance_due']);
        $this->assertSame('partial', $invoice['payment_status']);

        // Verify stock dropped from 10 to 8
        $prods = $this->callApi('GET', '/api/v1/products', [], $h);
        $this->assertEquals(8.0, (float) $prods['body']['data'][0]['current_stock']);

        // Verify PDF generation
        $pdf = $this->callApi('GET', "/api/v1/invoices/{$invoice['id']}/pdf", [], $h);
        $this->assertSame(200, $pdf['status']);
        $this->assertStringStartsWith('%PDF-1.4', (string) $pdf['body']);

        // Verify A4 and Thermal print HTML
        $thermal = $this->callApi('GET', "/api/v1/invoices/{$invoice['id']}/print?mode=thermal", [], $h);
        $this->assertSame(200, $thermal['status']);
        $this->assertStringContainsString('80mm', (string) $thermal['body']);

        // Verify Customer Ledger
        $ledger = $this->callApi('GET', "/api/v1/customers/{$custId}/ledger", [], $h);
        $this->assertSame(200, $ledger['status']);
        $this->assertSame('23600.00', $ledger['body']['data']['summary']['total_sales']);
        $this->assertSame('13600.00', $ledger['body']['data']['summary']['outstanding_balance']);
    }
}
