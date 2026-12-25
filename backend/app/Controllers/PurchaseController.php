<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Validation\Validator;

final class PurchaseController
{
    public function suppliers(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();
        $stmt = $pdo->prepare("
            SELECT s.*,
                   COALESCE(SUM(CASE WHEN p.purchase_type = 'purchase_invoice' THEN p.grand_total ELSE 0 END), 0) AS total_purchases,
                   COALESCE(SUM(CASE WHEN p.purchase_type = 'purchase_invoice' THEN p.balance_due ELSE 0 END), 0) AS outstanding_payable
            FROM suppliers s
            LEFT JOIN purchases p ON p.supplier_id = s.id AND p.business_id = s.business_id
            WHERE s.business_id = :bid
            GROUP BY s.id
            ORDER BY s.id DESC
        ");
        $stmt->execute(['bid' => $businessId]);
        return Response::success($stmt->fetchAll(), 'Suppliers fetched.');
    }

    public function storeSupplier(Request $request): Response
    {
        $data = $request->all();
        $rules = ['name' => 'required|min:1|max:190', 'email' => 'email|max:190', 'opening_balance' => 'numeric'];
        if (!empty($data['gstin'])) {
            $rules['gstin'] = 'gstin';
        }
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            INSERT INTO suppliers (business_id, name, phone, email, address, state, gstin, opening_balance)
            VALUES (:bid, :name, :phone, :email, :address, :state, :gstin, :opening)
        ');
        $stmt->execute([
            'bid' => $request->business['id'],
            'name' => Validator::sanitizeString((string) $data['name']),
            'phone' => isset($data['phone']) ? Validator::sanitizeString((string) $data['phone']) : null,
            'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : null,
            'address' => isset($data['address']) ? Validator::sanitizeString((string) $data['address']) : null,
            'state' => isset($data['state']) ? Validator::sanitizeString((string) $data['state']) : null,
            'gstin' => !empty($data['gstin']) ? strtoupper(trim((string) $data['gstin'])) : null,
            'opening' => number_format((float) ($data['opening_balance'] ?? 0), 2, '.', ''),
        ]);

        $id = (int) $pdo->lastInsertId();
        $row = $pdo->prepare('SELECT * FROM suppliers WHERE id = :id');
        $row->execute(['id' => $id]);
        return Response::success($row->fetch(), 'Supplier created.', 201);
    }

    public function supplierLedger(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $id = (int) $request->param('id');
        $pdo = Database::connection();

        $sStmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = :id AND business_id = :bid LIMIT 1');
        $sStmt->execute(['id' => $id, 'bid' => $businessId]);
        $supplier = $sStmt->fetch();
        if (!$supplier) {
            return Response::error('Supplier not found.', 404, 'not_found');
        }

        $pStmt = $pdo->prepare('SELECT * FROM purchases WHERE supplier_id = :sid AND business_id = :bid ORDER BY purchase_date DESC, id DESC');
        $pStmt->execute(['sid' => $id, 'bid' => $businessId]);
        $purchases = $pStmt->fetchAll();

        $totalPurchases = 0.0;
        $outstanding = (float) $supplier['opening_balance'];
        foreach ($purchases as $p) {
            if ($p['purchase_type'] === 'purchase_invoice') {
                $totalPurchases += (float) $p['grand_total'];
                $outstanding += (float) $p['balance_due'];
            }
        }

        return Response::success([
            'supplier' => $supplier,
            'summary' => [
                'total_purchases' => number_format($totalPurchases, 2, '.', ''),
                'outstanding_payable' => number_format($outstanding, 2, '.', ''),
            ],
            'purchases' => $purchases,
        ]);
    }

    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $pdo = Database::connection();

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE business_id = :bid');
        $cnt->execute(['bid' => $businessId]);
        $total = (int) $cnt->fetchColumn();

        $stmt = $pdo->prepare('
            SELECT p.*, s.name AS supplier_name
            FROM purchases p
            INNER JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.business_id = :bid
            ORDER BY p.id DESC
            LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':bid', $businessId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $pg['per_page'], \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], \PDO::PARAM_INT);
        $stmt->execute();

        return Response::paginated($stmt->fetchAll(), $total, $pg['page'], $pg['per_page']);
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'supplier_id' => 'required|integer',
            'purchase_type' => 'required|in:purchase_invoice,purchase_return',
            'purchase_date' => 'required|date',
            'items' => 'required|array',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();

        $supStmt = $pdo->prepare('SELECT id FROM suppliers WHERE id = :sid AND business_id = :bid LIMIT 1');
        $supStmt->execute(['sid' => (int) $data['supplier_id'], 'bid' => $businessId]);
        if (!$supStmt->fetch()) {
            return Response::error('Supplier not found in this business.', 404, 'supplier_not_found');
        }

        $isReturn = $data['purchase_type'] === 'purchase_return';
        $purchaseNum = trim((string) ($data['purchase_number'] ?? ('PUR-' . time() . '-' . random_int(10, 99))));

        Database::beginTransaction();
        try {
            $subtotal = '0.00';
            $totalTax = '0.00';
            $prepared = [];

            foreach ($data['items'] as $item) {
                $qty = number_format((float) ($item['quantity'] ?? 0), 3, '.', '');
                $rate = number_format((float) ($item['rate'] ?? 0), 2, '.', '');
                $gst = number_format((float) ($item['gst_rate'] ?? 0), 2, '.', '');
                $lineBase = bcmul($qty, $rate, 2);
                $lineTax = bcdiv(bcmul($lineBase, $gst, 4), '100', 2);
                $lineTotal = bcadd($lineBase, $lineTax, 2);

                $subtotal = bcadd($subtotal, $lineBase, 2);
                $totalTax = bcadd($totalTax, $lineTax, 2);

                $productId = !empty($item['product_id']) ? (int) $item['product_id'] : null;
                $stockAfter = null;
                $delta = $isReturn ? -(float) $qty : (float) $qty;

                if ($productId !== null) {
                    $pStmt = $pdo->prepare('SELECT id, current_stock FROM products WHERE id = :pid AND business_id = :bid AND is_active = 1 LIMIT 1');
                    $pStmt->execute(['pid' => $productId, 'bid' => $businessId]);
                    $prod = $pStmt->fetch();
                    if (!$prod) {
                        Database::rollBack();
                        return Response::error("Product ID {$productId} not found.", 404, 'product_not_found');
                    }
                    $stockAfter = (float) $prod['current_stock'] + $delta;
                    if ($stockAfter < 0) {
                        Database::rollBack();
                        return Response::error('Insufficient stock for purchase return.', 422, 'insufficient_stock');
                    }
                    $pdo->prepare('UPDATE products SET current_stock = :s WHERE id = :pid AND business_id = :bid')
                        ->execute(['s' => number_format($stockAfter, 3, '.', ''), 'pid' => $productId, 'bid' => $businessId]);
                }

                $prepared[] = [
                    'product_id' => $productId,
                    'item_name' => Validator::sanitizeString((string) ($item['item_name'] ?? 'Item')),
                    'quantity' => $qty,
                    'rate' => $rate,
                    'gst_rate' => $gst,
                    'tax_amount' => $lineTax,
                    'line_total' => $lineTotal,
                    'delta' => $delta,
                    'stock_after' => $stockAfter,
                ];
            }

            $grandTotal = bcadd($subtotal, $totalTax, 2);
            $amountPaid = number_format(max(0.0, (float) ($data['amount_paid'] ?? 0)), 2, '.', '');
            if (bccomp($amountPaid, $grandTotal, 2) > 0) {
                $amountPaid = $grandTotal;
            }
            $balanceDue = bcsub($grandTotal, $amountPaid, 2);
            $status = bccomp($balanceDue, '0.00', 2) === 0 ? 'paid' : (bccomp($amountPaid, '0.00', 2) > 0 ? 'partial' : 'unpaid');

            $pdo->prepare('
                INSERT INTO purchases (business_id, supplier_id, purchase_number, purchase_type, purchase_date, due_date, subtotal, tax_amount, grand_total, amount_paid, balance_due, payment_status, notes, created_by)
                VALUES (:bid, :sid, :pnum, :ptype, :pdate, :ddate, :sub, :tax, :grand, :paid, :bal, :status, :notes, :uid)
            ')->execute([
                'bid' => $businessId,
                'sid' => (int) $data['supplier_id'],
                'pnum' => $purchaseNum,
                'ptype' => $data['purchase_type'],
                'pdate' => $data['purchase_date'],
                'ddate' => $data['due_date'] ?? null,
                'sub' => $subtotal,
                'tax' => $totalTax,
                'grand' => $grandTotal,
                'paid' => $amountPaid,
                'bal' => $balanceDue,
                'status' => $status,
                'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : null,
                'uid' => $request->user['id'],
            ]);
            $purchaseId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare('
                INSERT INTO purchase_items (purchase_id, business_id, product_id, item_name, quantity, rate, gst_rate, tax_amount, line_total)
                VALUES (:pid, :bid, :prod_id, :name, :qty, :rate, :gst, :tax, :total)
            ');
            $moveStmt = $pdo->prepare('
                INSERT INTO stock_movements (business_id, product_id, movement_type, quantity_delta, balance_after, reference_type, reference_id, notes, created_by)
                VALUES (:bid, :prod_id, :mtype, :delta, :bal, :rtype, :rid, :notes, :uid)
            ');

            foreach ($prepared as $it) {
                $itemStmt->execute([
                    'pid' => $purchaseId,
                    'bid' => $businessId,
                    'prod_id' => $it['product_id'],
                    'name' => $it['item_name'],
                    'qty' => $it['quantity'],
                    'rate' => $it['rate'],
                    'gst' => $it['gst_rate'],
                    'tax' => $it['tax_amount'],
                    'total' => $it['line_total'],
                ]);
                if ($it['product_id'] !== null && $it['stock_after'] !== null) {
                    $moveStmt->execute([
                        'bid' => $businessId,
                        'prod_id' => $it['product_id'],
                        'mtype' => $isReturn ? 'purchase_return' : 'purchase',
                        'delta' => number_format((float) $it['delta'], 3, '.', ''),
                        'bal' => number_format((float) $it['stock_after'], 3, '.', ''),
                        'rtype' => 'purchase',
                        'rid' => $purchaseId,
                        'notes' => "Purchase {$purchaseNum}",
                        'uid' => $request->user['id'],
                    ]);
                }
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        $row = $pdo->prepare('SELECT * FROM purchases WHERE id = :id');
        $row->execute(['id' => $purchaseId]);
        return Response::success($row->fetch(), 'Purchase recorded.', 201);
    }
}
