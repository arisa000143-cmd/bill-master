<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;

final class ReportController
{
    public function dashboard(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $pdo = Database::connection();
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');

        $todaySales = $this->scalar($pdo, "SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE business_id = :bid AND invoice_date = :d AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice')", ['bid' => $bid, 'd' => $today]);
        $monthSales = $this->scalar($pdo, "SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE business_id = :bid AND invoice_date >= :d AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice')", ['bid' => $bid, 'd' => $monthStart]);
        $totalSales = $this->scalar($pdo, "SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE business_id = :bid AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice')", ['bid' => $bid]);
        $paymentsReceived = $this->scalar($pdo, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE business_id = :bid AND payment_direction = 'in'", ['bid' => $bid]);
        $totalInvoices = (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM invoices WHERE business_id = :bid', ['bid' => $bid]);
        $pendingPayments = $this->scalar($pdo, "SELECT COALESCE(SUM(balance_due), 0) FROM invoices WHERE business_id = :bid AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note')", ['bid' => $bid]);
        $totalCustomers = (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM customers WHERE business_id = :bid', ['bid' => $bid]);
        $totalProducts = (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM products WHERE business_id = :bid AND is_active = 1', ['bid' => $bid]);
        $lowStockCount = (int) $this->scalar($pdo, "SELECT COUNT(*) FROM products WHERE business_id = :bid AND is_active = 1 AND item_type = 'product' AND current_stock <= low_stock_threshold", ['bid' => $bid]);
        $monthExpenses = $this->scalar($pdo, 'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = :bid AND expense_date >= :d', ['bid' => $bid, 'd' => $monthStart]);

        $overdueStmt = $pdo->prepare("
            SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, i.grand_total, i.balance_due, c.name AS customer_name, c.phone AS customer_phone
            FROM invoices i
            INNER JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = :bid AND i.balance_due > 0 AND i.due_date IS NOT NULL AND i.due_date < :today
            ORDER BY i.due_date ASC LIMIT 20
        ");
        $overdueStmt->execute(['bid' => $bid, 'today' => $today]);
        $overdueInvoices = $overdueStmt->fetchAll();

        $recentStmt = $pdo->prepare('
            SELECT i.id, i.invoice_number, i.invoice_type, i.invoice_date, i.grand_total, i.balance_due, i.payment_status, i.customer_id, c.name AS customer_name, c.phone AS customer_phone
            FROM invoices i
            INNER JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = :bid
            ORDER BY i.id DESC LIMIT 8
        ');
        $recentStmt->execute(['bid' => $bid]);

        $salesChartStmt = $pdo->prepare("
            SELECT invoice_date AS date, COALESCE(SUM(grand_total), 0) AS total
            FROM invoices
            WHERE business_id = :bid AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice')
            GROUP BY invoice_date
            ORDER BY invoice_date DESC LIMIT 14
        ");
        $salesChartStmt->execute(['bid' => $bid]);

        $expChartStmt = $pdo->prepare('
            SELECT expense_date AS date, COALESCE(SUM(amount), 0) AS total
            FROM expenses
            WHERE business_id = :bid
            GROUP BY expense_date
            ORDER BY expense_date DESC LIMIT 14
        ');
        $expChartStmt->execute(['bid' => $bid]);

        return Response::success([
            'today_sales' => number_format((float) $todaySales, 2, '.', ''),
            'monthly_sales' => number_format((float) $monthSales, 2, '.', ''),
            'total_sales' => number_format((float) $totalSales, 2, '.', ''),
            'payments_received' => number_format((float) $paymentsReceived, 2, '.', ''),
            'monthly_expenses' => number_format((float) $monthExpenses, 2, '.', ''),
            'monthly_estimated_profit' => number_format((float) $monthSales - (float) $monthExpenses, 2, '.', ''),
            'total_invoices' => $totalInvoices,
            'pending_payments' => number_format((float) $pendingPayments, 2, '.', ''),
            'outstanding_amount' => number_format((float) $pendingPayments, 2, '.', ''),
            'overdue_count' => count($overdueInvoices),
            'overdue_invoices' => $overdueInvoices,
            'total_customers' => $totalCustomers,
            'total_products' => $totalProducts,
            'low_stock_count' => $lowStockCount,
            'recent_transactions' => $recentStmt->fetchAll(),
            'sales_chart' => array_reverse($salesChartStmt->fetchAll()),
            'expense_chart' => array_reverse($expChartStmt->fetchAll()),
        ]);
    }

    public function sales(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $period = (string) ($request->query('period') ?? 'monthly'); // daily | monthly | yearly
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-d'));

        $pdo = Database::connection();
        $stmt = $pdo->prepare("
            SELECT i.invoice_date, i.invoice_number, i.invoice_type, c.name AS customer_name,
                   i.subtotal, i.discount_amount, i.total_tax, i.grand_total, i.amount_paid, i.balance_due, i.payment_status
            FROM invoices i
            INNER JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = :bid
              AND i.invoice_date BETWEEN :from AND :to
              AND i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','sales_return','credit_note','debit_note')
            ORDER BY i.invoice_date DESC, i.id DESC
        ");
        $stmt->execute(['bid' => $bid, 'from' => $from, 'to' => $to]);
        $rows = $stmt->fetchAll();

        $grossSales = 0.0;
        $returns = 0.0;
        $taxCollected = 0.0;
        foreach ($rows as $r) {
            if (in_array($r['invoice_type'], ['sales_return', 'credit_note'], true)) {
                $returns += (float) $r['grand_total'];
            } else {
                $grossSales += (float) $r['grand_total'];
                $taxCollected += (float) $r['total_tax'];
            }
        }
        $netSales = $grossSales - $returns - $taxCollected;

        return Response::success([
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'summary' => [
                'gross_sales' => number_format($grossSales, 2, '.', ''),
                'sales_returns' => number_format($returns, 2, '.', ''),
                'tax_collected' => number_format($taxCollected, 2, '.', ''),
                'net_sales_excl_tax' => number_format($netSales, 2, '.', ''),
            ],
            'rows' => $rows,
        ]);
    }

    public function purchases(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-d'));

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT p.*, s.name AS supplier_name
            FROM purchases p
            INNER JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = :bid AND p.purchase_date BETWEEN :from AND :to
            ORDER BY p.purchase_date DESC, p.id DESC
        ');
        $stmt->execute(['bid' => $bid, 'from' => $from, 'to' => $to]);
        $rows = $stmt->fetchAll();

        $total = 0.0;
        foreach ($rows as $r) {
            if ($r['purchase_type'] === 'purchase_invoice') {
                $total += (float) $r['grand_total'];
            } else {
                $total -= (float) $r['grand_total'];
            }
        }

        return Response::success([
            'from' => $from,
            'to' => $to,
            'net_purchases' => number_format($total, 2, '.', ''),
            'rows' => $rows,
        ]);
    }

    public function profitAndLoss(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-d'));
        $pdo = Database::connection();

        $grossSales = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE business_id = :bid AND invoice_date BETWEEN :f AND :t AND invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note')", ['bid' => $bid, 'f' => $from, 't' => $to]);
        $salesReturns = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(grand_total), 0) FROM invoices WHERE business_id = :bid AND invoice_date BETWEEN :f AND :t AND invoice_type IN ('sales_return','credit_note')", ['bid' => $bid, 'f' => $from, 't' => $to]);
        $taxCollected = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(total_tax), 0) FROM invoices WHERE business_id = :bid AND invoice_date BETWEEN :f AND :t AND invoice_type IN ('gst_invoice','sales_invoice','debit_note')", ['bid' => $bid, 'f' => $from, 't' => $to]);

        $netSales = ($grossSales - $salesReturns) - $taxCollected;

        $purchases = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(subtotal), 0) FROM purchases WHERE business_id = :bid AND purchase_date BETWEEN :f AND :t AND purchase_type = 'purchase_invoice'", ['bid' => $bid, 'f' => $from, 't' => $to]);
        $purchaseReturns = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(subtotal), 0) FROM purchases WHERE business_id = :bid AND purchase_date BETWEEN :f AND :t AND purchase_type = 'purchase_return'", ['bid' => $bid, 'f' => $from, 't' => $to]);
        $netPurchases = $purchases - $purchaseReturns;

        $expenses = (float) $this->scalar($pdo, 'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = :bid AND expense_date BETWEEN :f AND :t', ['bid' => $bid, 'f' => $from, 't' => $to]);

        $grossProfit = $netSales - $netPurchases;
        $actualProfit = $grossProfit - $expenses;

        return Response::success([
            'from' => $from,
            'to' => $to,
            'gross_sales' => number_format($grossSales, 2, '.', ''),
            'sales_returns' => number_format($salesReturns, 2, '.', ''),
            'tax_collected' => number_format($taxCollected, 2, '.', ''),
            'net_sales' => number_format($netSales, 2, '.', ''),
            'net_purchases' => number_format($netPurchases, 2, '.', ''),
            'gross_profit' => number_format($grossProfit, 2, '.', ''),
            'total_expenses' => number_format($expenses, 2, '.', ''),
            'actual_net_profit' => number_format($actualProfit, 2, '.', ''),
        ]);
    }

    public function gstSummary(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-d'));
        $pdo = Database::connection();

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(subtotal), 0) AS taxable_sales,
                   COALESCE(SUM(cgst_amount), 0) AS output_cgst,
                   COALESCE(SUM(sgst_amount), 0) AS output_sgst,
                   COALESCE(SUM(igst_amount), 0) AS output_igst,
                   COALESCE(SUM(total_tax), 0) AS total_output_gst
            FROM invoices
            WHERE business_id = :bid AND is_gst = 1 AND invoice_date BETWEEN :f AND :t
              AND invoice_type IN ('gst_invoice','sales_invoice','debit_note')
        ");
        $stmt->execute(['bid' => $bid, 'f' => $from, 't' => $to]);
        $out = $stmt->fetch() ?: [];

        $inGst = (float) $this->scalar($pdo, "SELECT COALESCE(SUM(tax_amount), 0) FROM purchases WHERE business_id = :bid AND purchase_date BETWEEN :f AND :t AND purchase_type = 'purchase_invoice'", ['bid' => $bid, 'f' => $from, 't' => $to]);
        $netGstPayable = (float) ($out['total_output_gst'] ?? 0) - $inGst;

        return Response::success([
            'from' => $from,
            'to' => $to,
            'output_gst' => $out,
            'input_gst_credit' => number_format($inGst, 2, '.', ''),
            'net_gst_payable' => number_format($netGstPayable, 2, '.', ''),
        ]);
    }

    public function outstandingPayments(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $pdo = Database::connection();
        $receivables = $pdo->prepare("
            SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, i.grand_total, i.amount_paid, i.balance_due, i.payment_status, c.name AS customer_name, c.phone
            FROM invoices i
            INNER JOIN customers c ON c.id = i.customer_id
            WHERE i.business_id = :bid AND i.balance_due > 0 AND i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note')
            ORDER BY i.due_date ASC, i.id ASC
        ");
        $receivables->execute(['bid' => $bid]);

        $payables = $pdo->prepare("
            SELECT p.id, p.purchase_number, p.purchase_date, p.due_date, p.grand_total, p.amount_paid, p.balance_due, p.payment_status, s.name AS supplier_name, s.phone
            FROM purchases p
            INNER JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = :bid AND p.balance_due > 0 AND p.purchase_type = 'purchase_invoice'
            ORDER BY p.due_date ASC, p.id ASC
        ");
        $payables->execute(['bid' => $bid]);

        return Response::success([
            'receivables' => $receivables->fetchAll(),
            'payables' => $payables->fetchAll(),
        ]);
    }

    public function stockReport(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $stmt = Database::connection()->prepare('
            SELECT id, name, sku, unit, purchase_price, selling_price, current_stock, low_stock_threshold,
                   (current_stock * purchase_price) AS stock_value_cost,
                   (current_stock * selling_price) AS stock_value_sale
            FROM products
            WHERE business_id = :bid AND is_active = 1
            ORDER BY name ASC
        ');
        $stmt->execute(['bid' => $bid]);
        return Response::success($stmt->fetchAll(), 'Stock report fetched.');
    }

    public function paymentCollection(Request $request): Response
    {
        $bid = (int) $request->business['id'];
        $from = (string) ($request->query('from') ?? date('Y-m-01'));
        $to = (string) ($request->query('to') ?? date('Y-m-d'));
        $stmt = Database::connection()->prepare('
            SELECT payment_method, payment_direction, COALESCE(SUM(amount), 0) AS total_amount, COUNT(*) AS transactions
            FROM payments
            WHERE business_id = :bid AND payment_date BETWEEN :f AND :t
            GROUP BY payment_method, payment_direction
        ');
        $stmt->execute(['bid' => $bid, 'f' => $from, 't' => $to]);
        return Response::success(['from' => $from, 'to' => $to, 'summary' => $stmt->fetchAll()]);
    }

    private function scalar(\PDO $pdo, string $sql, array $params): mixed
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
}
