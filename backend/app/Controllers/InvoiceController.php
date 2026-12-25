<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Services\PdfService;
use BillMaster\Validation\Validator;

final class InvoiceController
{
    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();

        $where = 'i.business_id = :bid';
        $params = ['bid' => $businessId];

        if ($type = $request->query('invoice_type')) {
            $where .= ' AND i.invoice_type = :type';
            $params['type'] = $type;
        }
        if ($status = $request->query('payment_status')) {
            $where .= ' AND i.payment_status = :status';
            $params['status'] = $status;
        }
        if ($cid = $request->query('customer_id')) {
            $where .= ' AND i.customer_id = :cid';
            $params['cid'] = (int) $cid;
        }
        if ($search = trim((string) ($request->query('search') ?? ''))) {
            $where .= ' AND (i.invoice_number LIKE :s OR c.name LIKE :s OR c.phone LIKE :s)';
            $params['s'] = '%' . $search . '%';
        }

        $pdo = Database::connection();
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM invoices i INNER JOIN customers c ON c.id = i.customer_id WHERE {$where}");
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT i.*, c.name AS customer_name, c.phone AS customer_phone
            FROM invoices i
            INNER JOIN customers c ON c.id = i.customer_id
            WHERE {$where}
            ORDER BY i.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $pg['per_page'], \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], \PDO::PARAM_INT);
        $stmt->execute();

        return Response::paginated($stmt->fetchAll(), $total, $pg['page'], $pg['per_page']);
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $isWalkIn = !empty($data['walk_in']);
        $rules = [
            'invoice_type' => 'in:gst_invoice,non_gst_invoice,estimate,proforma,sales_invoice,sales_return,credit_note,debit_note',
            'invoice_date' => 'required|date',
            'items' => 'required|array',
            'payment_method' => 'in:cash,upi,bank_transfer,card,cheque,split,other',
        ];
        if (!$isWalkIn) {
            $rules['customer_id'] = 'required|integer';
        }
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }
        if (count($data['items']) === 0) {
            return Response::error('At least one line item is required.', 422, 'validation_error');
        }

        $business = $request->business;
        $businessId = (int) $business['id'];
        $pdo = Database::connection();

        if ($isWalkIn && empty($data['customer_id'])) {
            $wStmt = $pdo->prepare("SELECT * FROM customers WHERE business_id = :bid AND phone = '0000000000' LIMIT 1");
            $wStmt->execute(['bid' => $businessId]);
            $customer = $wStmt->fetch();
            if (!$customer) {
                $pdo->prepare("INSERT INTO customers (business_id, name, phone, address) VALUES (:bid, 'Walk-in Customer', '0000000000', 'Counter Sale')")
                    ->execute(['bid' => $businessId]);
                $wId = (int) $pdo->lastInsertId();
                $wStmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id');
                $wStmt->execute(['id' => $wId]);
                $customer = $wStmt->fetch();
            }
            $data['customer_id'] = (int) $customer['id'];
        } else {
            // Verify customer belongs to this business
            $custStmt = $pdo->prepare('SELECT * FROM customers WHERE id = :cid AND business_id = :bid LIMIT 1');
            $custStmt->execute(['cid' => (int) $data['customer_id'], 'bid' => $businessId]);
            $customer = $custStmt->fetch();
            if (!$customer) {
                return Response::error('Customer not found in this business.', 404, 'customer_not_found');
            }
        }

        // Enforce Indian GST law: Non-GST registered business cannot issue GST tax invoices
        $bizGstRegistered = (int) ($business['gst_registered'] ?? 0) === 1;
        $requestedType = (string) ($data['invoice_type'] ?? ($bizGstRegistered ? 'gst_invoice' : 'non_gst_invoice'));
        if (!$bizGstRegistered && $requestedType === 'gst_invoice') {
            $requestedType = 'non_gst_invoice';
        }
        $isGst = $bizGstRegistered && $requestedType !== 'non_gst_invoice' && (($data['is_gst'] ?? true) !== false);

        $bizState = strtolower(trim((string) ($business['state'] ?? '')));
        $custState = strtolower(trim((string) ($data['place_of_supply'] ?? $customer['state'] ?? $bizState)));
        $isInterState = ($bizState !== '' && $custState !== '' && $bizState !== $custState);

        Database::beginTransaction();
        try {
            // Atomic, locked invoice number generation per business (never reused)
            $lockSql = Database::driver() === 'mysql'
                ? 'SELECT invoice_prefix, next_invoice_number FROM businesses WHERE id = :bid FOR UPDATE'
                : 'SELECT invoice_prefix, next_invoice_number FROM businesses WHERE id = :bid';
            $lockStmt = $pdo->prepare($lockSql);
            $lockStmt->execute(['bid' => $businessId]);
            $seqRow = $lockStmt->fetch();

            $prefix = ($seqRow['invoice_prefix'] ?? 'BM') ?: 'BM';
            $nextNum = max(1, (int) ($seqRow['next_invoice_number'] ?? 1));
            $invoiceNumber = sprintf('%s-%06d', $prefix, $nextNum);

            $pdo->prepare('UPDATE businesses SET next_invoice_number = :nxt WHERE id = :bid')
                ->execute(['nxt' => $nextNum + 1, 'bid' => $businessId]);

            $subtotal = '0.00';
            $totalCgst = '0.00';
            $totalSgst = '0.00';
            $totalIgst = '0.00';
            $preparedItems = [];

            $affectsStockOut = in_array($requestedType, ['gst_invoice', 'non_gst_invoice', 'sales_invoice'], true);
            $affectsStockIn = in_array($requestedType, ['sales_return', 'credit_note'], true);

            foreach ($data['items'] as $idx => $rawItem) {
                if (empty($rawItem['item_name']) || !is_numeric($rawItem['quantity'] ?? null) || !is_numeric($rawItem['rate'] ?? null)) {
                    Database::rollBack();
                    return Response::error("Invalid item at index {$idx}.", 422, 'validation_error');
                }
                $qty = number_format((float) $rawItem['quantity'], 3, '.', '');
                $rate = number_format((float) $rawItem['rate'], 2, '.', '');
                if (bccomp($qty, '0', 3) <= 0 || bccomp($rate, '0', 2) < 0) {
                    Database::rollBack();
                    return Response::error("Item quantity must be > 0 and rate >= 0 at index {$idx}.", 422, 'validation_error');
                }

                $lineGross = bcmul($qty, $rate, 4);
                $lineDisc = number_format(max(0.0, (float) ($rawItem['discount_amount'] ?? 0)), 2, '.', '');
                $taxable = bcsub($lineGross, $lineDisc, 2);
                if (bccomp($taxable, '0', 2) < 0) {
                    $taxable = '0.00';
                }

                $gstRate = $isGst ? number_format(max(0.0, (float) ($rawItem['gst_rate'] ?? 0)), 2, '.', '') : '0.00';
                $taxAmt = bcdiv(bcmul($taxable, $gstRate, 4), '100', 2);

                $cgst = '0.00';
                $sgst = '0.00';
                $igst = '0.00';
                if ($isGst && bccomp($taxAmt, '0', 2) > 0) {
                    if ($isInterState) {
                        $igst = $taxAmt;
                    } else {
                        $cgst = bcdiv($taxAmt, '2', 2);
                        $sgst = bcsub($taxAmt, $cgst, 2);
                    }
                }
                $lineTotal = bcadd($taxable, bcadd($cgst, bcadd($sgst, $igst, 2), 2), 2);

                $subtotal = bcadd($subtotal, $taxable, 2);
                $totalCgst = bcadd($totalCgst, $cgst, 2);
                $totalSgst = bcadd($totalSgst, $sgst, 2);
                $totalIgst = bcadd($totalIgst, $igst, 2);

                $productId = !empty($rawItem['product_id']) ? (int) $rawItem['product_id'] : null;
                $imeiSerial = isset($rawItem['imei_serial']) ? Validator::sanitizeString((string) $rawItem['imei_serial']) : null;
                if ($productId !== null) {
                    $pStmt = $pdo->prepare('SELECT id, item_type, current_stock, name, imei_serial FROM products WHERE id = :pid AND business_id = :bid AND is_active = 1 LIMIT 1');
                    $pStmt->execute(['pid' => $productId, 'bid' => $businessId]);
                    $prod = $pStmt->fetch();
                    if (!$prod) {
                        Database::rollBack();
                        return Response::error("Product ID {$productId} not found in this business.", 404, 'product_not_found');
                    }
                    if ($imeiSerial === null && !empty($prod['imei_serial'])) {
                        $imeiSerial = (string) $prod['imei_serial'];
                    }

                    $isService = ($prod['item_type'] ?? 'product') === 'service';
                    if (!$isService && ($affectsStockOut || $affectsStockIn)) {
                        $delta = $affectsStockOut ? -(float) $qty : (float) $qty;
                        $newStock = (float) $prod['current_stock'] + $delta;
                        if ($affectsStockOut && $newStock < 0) {
                            Database::rollBack();
                            return Response::error("Insufficient stock for '{$prod['name']}'. Available: {$prod['current_stock']}", 422, 'insufficient_stock');
                        }
                        $pdo->prepare('UPDATE products SET current_stock = :s WHERE id = :pid AND business_id = :bid')
                            ->execute(['s' => number_format($newStock, 3, '.', ''), 'pid' => $productId, 'bid' => $businessId]);

                        $preparedItems[] = ['stock_delta' => $delta, 'stock_after' => $newStock] + [
                            'product_id' => $productId,
                            'item_name' => Validator::sanitizeString((string) $rawItem['item_name']),
                            'hsn_sac' => isset($rawItem['hsn_sac']) ? Validator::sanitizeString((string) $rawItem['hsn_sac']) : null,
                            'imei_serial' => $imeiSerial,
                            'quantity' => $qty,
                            'unit' => Validator::sanitizeString((string) ($rawItem['unit'] ?? 'PCS')) ?: 'PCS',
                            'rate' => $rate,
                            'discount_amount' => $lineDisc,
                            'taxable_amount' => $taxable,
                            'gst_rate' => $gstRate,
                            'cgst_amount' => $cgst,
                            'sgst_amount' => $sgst,
                            'igst_amount' => $igst,
                            'line_total' => $lineTotal,
                        ];
                        continue;
                    }
                }

                $preparedItems[] = [
                    'product_id' => $productId,
                    'item_name' => Validator::sanitizeString((string) $rawItem['item_name']),
                    'hsn_sac' => isset($rawItem['hsn_sac']) ? Validator::sanitizeString((string) $rawItem['hsn_sac']) : null,
                    'imei_serial' => $imeiSerial,
                    'quantity' => $qty,
                    'unit' => Validator::sanitizeString((string) ($rawItem['unit'] ?? 'PCS')) ?: 'PCS',
                    'rate' => $rate,
                    'discount_amount' => $lineDisc,
                    'taxable_amount' => $taxable,
                    'gst_rate' => $gstRate,
                    'cgst_amount' => $cgst,
                    'sgst_amount' => $sgst,
                    'igst_amount' => $igst,
                    'line_total' => $lineTotal,
                ];
            }

            $discType = ($data['discount_type'] ?? 'flat') === 'percent' ? 'percent' : 'flat';
            $discVal = number_format(max(0.0, (float) ($data['discount_value'] ?? 0)), 2, '.', '');
            $invoiceDisc = $discType === 'percent'
                ? bcdiv(bcmul($subtotal, $discVal, 4), '100', 2)
                : $discVal;
            if (bccomp($invoiceDisc, $subtotal, 2) > 0) {
                $invoiceDisc = $subtotal;
            }

            $totalTax = bcadd($totalCgst, bcadd($totalSgst, $totalIgst, 2), 2);
            $grandTotal = bcadd(bcsub($subtotal, $invoiceDisc, 2), $totalTax, 2);

            $paymentSplits = is_array($data['payment_splits'] ?? null) ? $data['payment_splits'] : [];
            if ($paymentSplits !== []) {
                $splitSum = '0.00';
                foreach ($paymentSplits as $sp) {
                    $spAmt = number_format(max(0.0, (float) ($sp['amount'] ?? 0)), 2, '.', '');
                    $splitSum = bcadd($splitSum, $spAmt, 2);
                }
                $amountPaid = $splitSum;
            } else {
                $amountPaid = number_format(max(0.0, (float) ($data['amount_paid'] ?? 0)), 2, '.', '');
            }
            if (bccomp($amountPaid, $grandTotal, 2) > 0) {
                $amountPaid = $grandTotal;
            }
            $balanceDue = bcsub($grandTotal, $amountPaid, 2);
            $payStatus = bccomp($balanceDue, '0.00', 2) === 0 ? 'paid' : (bccomp($amountPaid, '0.00', 2) > 0 ? 'partial' : 'unpaid');

            $invStmt = $pdo->prepare('
                INSERT INTO invoices
                (business_id, customer_id, invoice_number, invoice_type, is_gst, invoice_date, due_date, place_of_supply,
                 subtotal, discount_type, discount_value, discount_amount, cgst_amount, sgst_amount, igst_amount, total_tax,
                 grand_total, amount_paid, balance_due, payment_status, notes, terms, created_by)
                VALUES
                (:bid, :cid, :inv_num, :inv_type, :is_gst, :inv_date, :due_date, :pos,
                 :subtotal, :disc_type, :disc_val, :disc_amt, :cgst, :sgst, :igst, :total_tax,
                 :grand_total, :amt_paid, :bal_due, :pay_status, :notes, :terms, :uid)
            ');
            $invStmt->execute([
                'bid' => $businessId,
                'cid' => (int) $data['customer_id'],
                'inv_num' => $invoiceNumber,
                'inv_type' => $requestedType,
                'is_gst' => $isGst ? 1 : 0,
                'inv_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'pos' => $custState !== '' ? $custState : null,
                'subtotal' => $subtotal,
                'disc_type' => $discType,
                'disc_val' => $discVal,
                'disc_amt' => $invoiceDisc,
                'cgst' => $totalCgst,
                'sgst' => $totalSgst,
                'igst' => $totalIgst,
                'total_tax' => $totalTax,
                'grand_total' => $grandTotal,
                'amt_paid' => $amountPaid,
                'bal_due' => $balanceDue,
                'pay_status' => $payStatus,
                'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : null,
                'terms' => isset($data['terms']) ? Validator::sanitizeString((string) $data['terms']) : $business['invoice_terms'],
                'uid' => $request->user['id'],
            ]);
            $invoiceId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare('
                INSERT INTO invoice_items
                (invoice_id, business_id, product_id, item_name, hsn_sac, imei_serial, quantity, unit, rate, discount_amount, taxable_amount, gst_rate, cgst_amount, sgst_amount, igst_amount, line_total)
                VALUES
                (:iid, :bid, :pid, :name, :hsn, :imei, :qty, :unit, :rate, :disc, :taxable, :gst_rate, :cgst, :sgst, :igst, :total)
            ');
            $moveStmt = $pdo->prepare('
                INSERT INTO stock_movements (business_id, product_id, movement_type, quantity_delta, balance_after, reference_type, reference_id, notes, created_by)
                VALUES (:bid, :pid, :mtype, :delta, :bal, :rtype, :rid, :notes, :uid)
            ');

            foreach ($preparedItems as $item) {
                $itemStmt->execute([
                    'iid' => $invoiceId,
                    'bid' => $businessId,
                    'pid' => $item['product_id'],
                    'name' => $item['item_name'],
                    'hsn' => $item['hsn_sac'],
                    'imei' => $item['imei_serial'] ?? null,
                    'qty' => $item['quantity'],
                    'unit' => $item['unit'],
                    'rate' => $item['rate'],
                    'disc' => $item['discount_amount'],
                    'taxable' => $item['taxable_amount'],
                    'gst_rate' => $item['gst_rate'],
                    'cgst' => $item['cgst_amount'],
                    'sgst' => $item['sgst_amount'],
                    'igst' => $item['igst_amount'],
                    'total' => $item['line_total'],
                ]);

                if (isset($item['stock_delta']) && $item['product_id'] !== null) {
                    $moveStmt->execute([
                        'bid' => $businessId,
                        'pid' => $item['product_id'],
                        'mtype' => $affectsStockOut ? 'sale' : 'sale_return',
                        'delta' => number_format((float) $item['stock_delta'], 3, '.', ''),
                        'bal' => number_format((float) $item['stock_after'], 3, '.', ''),
                        'rtype' => 'invoice',
                        'rid' => $invoiceId,
                        'notes' => "Invoice {$invoiceNumber}",
                        'uid' => $request->user['id'],
                    ]);
                }
            }

            $payInsert = $pdo->prepare("
                INSERT INTO payments (business_id, payment_direction, party_type, party_id, invoice_id, amount, payment_date, payment_method, reference_number, notes, created_by)
                VALUES (:bid, 'in', 'customer', :cid, :iid, :amt, :pdate, :pm, :ref, :notes, :uid)
            ");
            if ($paymentSplits !== []) {
                foreach ($paymentSplits as $sp) {
                    $spAmt = number_format(max(0.0, (float) ($sp['amount'] ?? 0)), 2, '.', '');
                    if (bccomp($spAmt, '0.00', 2) <= 0) {
                        continue;
                    }
                    $spMethod = in_array(($sp['method'] ?? 'cash'), ['cash', 'upi', 'bank_transfer', 'card', 'cheque', 'other'], true) ? $sp['method'] : 'cash';
                    $payInsert->execute([
                        'bid' => $businessId,
                        'cid' => (int) $data['customer_id'],
                        'iid' => $invoiceId,
                        'amt' => $spAmt,
                        'pdate' => $data['invoice_date'],
                        'pm' => $spMethod,
                        'ref' => isset($sp['reference_number']) ? Validator::sanitizeString((string) $sp['reference_number']) : null,
                        'notes' => "Split payment for {$invoiceNumber}",
                        'uid' => $request->user['id'],
                    ]);
                }
            } elseif (bccomp($amountPaid, '0.00', 2) > 0) {
                $payInsert->execute([
                    'bid' => $businessId,
                    'cid' => (int) $data['customer_id'],
                    'iid' => $invoiceId,
                    'amt' => $amountPaid,
                    'pdate' => $data['invoice_date'],
                    'pm' => $data['payment_method'] ?? 'cash',
                    'ref' => isset($data['payment_reference']) ? Validator::sanitizeString((string) $data['payment_reference']) : null,
                    'notes' => "Initial payment for {$invoiceNumber}",
                    'uid' => $request->user['id'],
                ]);
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('invoice.create', $request->user['id'], $businessId, 'invoice', (string) $invoiceId, ['invoice_number' => $invoiceNumber], $request->ip(), $request->userAgent());

        return $this->fetchInvoiceResponse($invoiceId, $businessId, 'Invoice created.', 201);
    }

    public function show(Request $request): Response
    {
        return $this->fetchInvoiceResponse((int) $request->param('id'), (int) $request->business['id']);
    }

    public function pdf(Request $request): Response
    {
        $loaded = $this->loadInvoiceGraph((int) $request->param('id'), (int) $request->business['id']);
        if ($loaded === null) {
            return Response::error('Invoice not found.', 404, 'not_found');
        }

        $pdfBytes = PdfService::generateInvoicePdf($request->business, $loaded['customer'], $loaded['invoice'], $loaded['items']);
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $loaded['invoice']['invoice_number']) . '.pdf';

        return Response::raw($pdfBytes, 'application/pdf', 200, [
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    public function printView(Request $request): Response
    {
        $loaded = $this->loadInvoiceGraph((int) $request->param('id'), (int) $request->business['id']);
        if ($loaded === null) {
            return Response::error('Invoice not found.', 404, 'not_found');
        }
        $mode = (string) ($request->query('mode') ?? 'a4');
        $html = PdfService::generatePrintHtml($request->business, $loaded['customer'], $loaded['invoice'], $loaded['items'], $mode);
        return Response::raw($html, 'text/html; charset=utf-8', 200);
    }

    private function loadInvoiceGraph(int $invoiceId, int $businessId): ?array
    {
        $pdo = Database::connection();
        $invStmt = $pdo->prepare('SELECT * FROM invoices WHERE id = :id AND business_id = :bid LIMIT 1');
        $invStmt->execute(['id' => $invoiceId, 'bid' => $businessId]);
        $invoice = $invStmt->fetch();
        if (!$invoice) {
            return null;
        }

        $custStmt = $pdo->prepare('SELECT * FROM customers WHERE id = :cid AND business_id = :bid LIMIT 1');
        $custStmt->execute(['cid' => $invoice['customer_id'], 'bid' => $businessId]);
        $customer = $custStmt->fetch() ?: [];

        $itemStmt = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id = :iid AND business_id = :bid ORDER BY id ASC');
        $itemStmt->execute(['iid' => $invoiceId, 'bid' => $businessId]);
        $items = $itemStmt->fetchAll();

        return ['invoice' => $invoice, 'customer' => $customer, 'items' => $items];
    }

    private function fetchInvoiceResponse(int $invoiceId, int $businessId, string $message = 'OK', int $status = 200): Response
    {
        $loaded = $this->loadInvoiceGraph($invoiceId, $businessId);
        if ($loaded === null) {
            return Response::error('Invoice not found.', 404, 'not_found');
        }
        return Response::success($loaded, $message, $status);
    }
}
