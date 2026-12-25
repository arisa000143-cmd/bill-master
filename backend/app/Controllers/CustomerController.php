<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Validation\Validator;

final class CustomerController
{
    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $search = trim((string) ($request->query('search') ?? ''));

        $where = 'c.business_id = :bid';
        $params = ['bid' => $businessId];
        if ($search !== '') {
            $where .= ' AND (c.name LIKE :s OR c.phone LIKE :s OR c.gstin LIKE :s)';
            $params['s'] = '%' . $search . '%';
        }

        $pdo = Database::connection();
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE {$where}");
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();

        $sql = "
            SELECT c.*,
                   COALESCE(SUM(CASE WHEN i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note') THEN i.grand_total ELSE 0 END), 0) AS total_sales,
                   COALESCE(SUM(CASE WHEN i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note') THEN i.balance_due ELSE 0 END), 0) AS outstanding_balance
            FROM customers c
            LEFT JOIN invoices i ON i.customer_id = c.id AND i.business_id = c.business_id
            WHERE {$where}
            GROUP BY c.id
            ORDER BY c.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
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
        $rules = [
            'name' => 'required|min:1|max:190',
            'phone' => 'max:30',
            'email' => 'email|max:190',
            'opening_balance' => 'numeric',
        ];
        if (!empty($data['gstin'])) {
            $rules['gstin'] = 'gstin';
        }
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            INSERT INTO customers (business_id, name, phone, email, address, state, state_code, gstin, opening_balance)
            VALUES (:bid, :name, :phone, :email, :address, :state, :state_code, :gstin, :opening)
        ');
        $stmt->execute([
            'bid' => $businessId,
            'name' => Validator::sanitizeString((string) $data['name']),
            'phone' => isset($data['phone']) ? Validator::sanitizeString((string) $data['phone']) : null,
            'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : null,
            'address' => isset($data['address']) ? Validator::sanitizeString((string) $data['address']) : null,
            'state' => isset($data['state']) ? Validator::sanitizeString((string) $data['state']) : null,
            'state_code' => isset($data['state_code']) ? Validator::sanitizeString((string) $data['state_code']) : null,
            'gstin' => !empty($data['gstin']) ? strtoupper(trim((string) $data['gstin'])) : null,
            'opening' => number_format((float) ($data['opening_balance'] ?? 0), 2, '.', ''),
        ]);

        $id = (int) $pdo->lastInsertId();
        $row = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid');
        $row->execute(['id' => $id, 'bid' => $businessId]);
        return Response::success($row->fetch(), 'Customer created.', 201);
    }

    public function show(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $id = (int) $request->param('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid LIMIT 1');
        $stmt->execute(['id' => $id, 'bid' => $businessId]);
        $customer = $stmt->fetch();
        if (!$customer) {
            return Response::error('Customer not found.', 404, 'not_found');
        }
        return Response::success($customer);
    }

    public function update(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $id = (int) $request->param('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid LIMIT 1');
        $stmt->execute(['id' => $id, 'bid' => $businessId]);
        $customer = $stmt->fetch();
        if (!$customer) {
            return Response::error('Customer not found.', 404, 'not_found');
        }

        $data = $request->all();
        $pdo->prepare('
            UPDATE customers SET name = :name, phone = :phone, email = :email, address = :address, state = :state, gstin = :gstin
            WHERE id = :id AND business_id = :bid
        ')->execute([
            'name' => isset($data['name']) ? Validator::sanitizeString((string) $data['name']) : $customer['name'],
            'phone' => array_key_exists('phone', $data) ? Validator::sanitizeString((string) $data['phone']) : $customer['phone'],
            'email' => array_key_exists('email', $data) ? strtolower(trim((string) $data['email'])) : $customer['email'],
            'address' => array_key_exists('address', $data) ? Validator::sanitizeString((string) $data['address']) : $customer['address'],
            'state' => array_key_exists('state', $data) ? Validator::sanitizeString((string) $data['state']) : $customer['state'],
            'gstin' => array_key_exists('gstin', $data) ? (!empty($data['gstin']) ? strtoupper(trim((string) $data['gstin'])) : null) : $customer['gstin'],
            'id' => $id,
            'bid' => $businessId,
        ]);

        $updated = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid');
        $updated->execute(['id' => $id, 'bid' => $businessId]);
        return Response::success($updated->fetch(), 'Customer updated.');
    }

    public function destroy(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $id = (int) $request->param('id');
        $pdo = Database::connection();

        $invCheck = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE customer_id = :cid AND business_id = :bid');
        $invCheck->execute(['cid' => $id, 'bid' => $businessId]);
        if ((int) $invCheck->fetchColumn() > 0) {
            return Response::error('Cannot delete customer with existing invoices.', 409, 'customer_has_invoices');
        }

        $stmt = $pdo->prepare('DELETE FROM customers WHERE id = :id AND business_id = :bid');
        $stmt->execute(['id' => $id, 'bid' => $businessId]);
        if ($stmt->rowCount() === 0) {
            return Response::error('Customer not found.', 404, 'not_found');
        }
        return Response::success(null, 'Customer deleted.');
    }

    public function ledger(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $id = (int) $request->param('id');
        $pdo = Database::connection();

        $cStmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid LIMIT 1');
        $cStmt->execute(['id' => $id, 'bid' => $businessId]);
        $customer = $cStmt->fetch();
        if (!$customer) {
            return Response::error('Customer not found.', 404, 'not_found');
        }

        $invStmt = $pdo->prepare('
            SELECT id, invoice_number, invoice_type, invoice_date, due_date, grand_total, amount_paid, balance_due, payment_status
            FROM invoices
            WHERE customer_id = :cid AND business_id = :bid
            ORDER BY invoice_date DESC, id DESC
        ');
        $invStmt->execute(['cid' => $id, 'bid' => $businessId]);
        $invoices = $invStmt->fetchAll();

        $totalSales = 0.0;
        $totalPaid = 0.0;
        $outstanding = (float) $customer['opening_balance'];
        foreach ($invoices as $inv) {
            if (in_array($inv['invoice_type'], ['gst_invoice', 'non_gst_invoice', 'sales_invoice', 'debit_note'], true)) {
                $totalSales += (float) $inv['grand_total'];
                $totalPaid += (float) $inv['amount_paid'];
                $outstanding += (float) $inv['balance_due'];
            }
        }

        return Response::success([
            'customer' => $customer,
            'summary' => [
                'total_sales' => number_format($totalSales, 2, '.', ''),
                'total_paid' => number_format($totalPaid, 2, '.', ''),
                'outstanding_balance' => number_format($outstanding, 2, '.', ''),
            ],
            'invoices' => $invoices,
        ]);
    }
}
