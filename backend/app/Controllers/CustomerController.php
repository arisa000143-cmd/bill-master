<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Validation\Validator;

final class CustomerController
{
    public static function normalizePhone(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) > 10 && str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');
        }
        return $digits;
    }

    public static function isValidPhone(string $digits): bool
    {
        return (bool) preg_match('/^[0-9]{7,15}$/', $digits);
    }

    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $search = trim((string) ($request->query('search') ?? ''));

        $where = 'c.business_id = :bid';
        $params = ['bid' => $businessId];
        if ($search !== '') {
            $where .= ' AND (c.name LIKE :s OR c.phone LIKE :s OR c.address LIKE :s)';
            $params['s'] = '%' . $search . '%';
        }

        $pdo = Database::connection();
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE {$where}");
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();

        $sql = "
            SELECT c.*,
                   COUNT(i.id) AS total_bills,
                   COALESCE(SUM(CASE WHEN i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note') THEN i.grand_total ELSE 0 END), 0) AS total_sales,
                   COALESCE(SUM(CASE WHEN i.invoice_type IN ('gst_invoice','non_gst_invoice','sales_invoice','debit_note') THEN i.amount_paid ELSE 0 END), 0) AS total_paid,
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
        $errors = Validator::validate($data, [
            'name' => 'required|min:1|max:190',
            'phone' => 'required|min:7|max:30',
            'address' => 'required|min:1|max:500',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed. Name, Phone Number, and Address are required.', 422, 'validation_error', $errors);
        }

        $phone = self::normalizePhone((string) $data['phone']);
        if (!self::isValidPhone($phone)) {
            return Response::error('Please enter a valid mobile number (7-15 digits).', 422, 'invalid_phone');
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();

        $dupStmt = $pdo->prepare('SELECT id, name FROM customers WHERE business_id = :bid AND phone = :phone LIMIT 1');
        $dupStmt->execute(['bid' => $businessId, 'phone' => $phone]);
        if ($existing = $dupStmt->fetch()) {
            return Response::error("A customer with phone {$phone} already exists ({$existing['name']}).", 409, 'duplicate_phone');
        }

        $stmt = $pdo->prepare('
            INSERT INTO customers (business_id, name, phone, address, state)
            VALUES (:bid, :name, :phone, :address, :state)
        ');
        $stmt->execute([
            'bid' => $businessId,
            'name' => Validator::sanitizeString((string) $data['name']),
            'phone' => $phone,
            'address' => Validator::sanitizeString((string) $data['address']),
            'state' => isset($data['state']) ? Validator::sanitizeString((string) $data['state']) : null,
        ]);

        $id = (int) $pdo->lastInsertId();
        $row = $pdo->prepare('SELECT * FROM customers WHERE id = :id AND business_id = :bid');
        $row->execute(['id' => $id, 'bid' => $businessId]);
        return Response::success($row->fetch(), 'Customer created.', 201);
    }

    public function importContacts(Request $request): Response
    {
        $contacts = $request->input('contacts');
        if (!is_array($contacts) || count($contacts) === 0) {
            return Response::error('contacts array is required.', 422, 'validation_error');
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();
        $checkStmt = $pdo->prepare('SELECT id FROM customers WHERE business_id = :bid AND phone = :phone LIMIT 1');
        $insStmt = $pdo->prepare('INSERT INTO customers (business_id, name, phone, address) VALUES (:bid, :name, :phone, :address)');

        $imported = [];
        $duplicates = [];
        $invalid = [];

        foreach ($contacts as $c) {
            $name = Validator::sanitizeString((string) ($c['name'] ?? ''));
            $phone = self::normalizePhone((string) ($c['phone'] ?? ''));
            $address = Validator::sanitizeString((string) ($c['address'] ?? '')) ?: '';

            if ($name === '' || !self::isValidPhone($phone)) {
                $invalid[] = ['name' => $name, 'phone' => $c['phone'] ?? ''];
                continue;
            }

            $checkStmt->execute(['bid' => $businessId, 'phone' => $phone]);
            if ($checkStmt->fetch()) {
                $duplicates[] = ['name' => $name, 'phone' => $phone];
                continue;
            }

            $insStmt->execute([
                'bid' => $businessId,
                'name' => $name,
                'phone' => $phone,
                'address' => $address,
            ]);
            $imported[] = ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'phone' => $phone];
        }

        return Response::success([
            'imported_count' => count($imported),
            'duplicate_count' => count($duplicates),
            'invalid_count' => count($invalid),
            'imported' => $imported,
            'duplicates' => $duplicates,
            'invalid' => $invalid,
        ], 'Contacts import completed.', 201);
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
        $newPhone = array_key_exists('phone', $data) ? self::normalizePhone((string) $data['phone']) : (string) $customer['phone'];
        if (!self::isValidPhone($newPhone)) {
            return Response::error('Please enter a valid mobile number (7-15 digits).', 422, 'invalid_phone');
        }

        if ($newPhone !== (string) $customer['phone']) {
            $dupStmt = $pdo->prepare('SELECT id FROM customers WHERE business_id = :bid AND phone = :phone AND id != :id LIMIT 1');
            $dupStmt->execute(['bid' => $businessId, 'phone' => $newPhone, 'id' => $id]);
            if ($dupStmt->fetch()) {
                return Response::error("Another customer already uses phone {$newPhone}.", 409, 'duplicate_phone');
            }
        }

        $pdo->prepare('
            UPDATE customers SET name = :name, phone = :phone, address = :address, state = :state
            WHERE id = :id AND business_id = :bid
        ')->execute([
            'name' => isset($data['name']) ? Validator::sanitizeString((string) $data['name']) : $customer['name'],
            'phone' => $newPhone,
            'address' => array_key_exists('address', $data) ? Validator::sanitizeString((string) $data['address']) : $customer['address'],
            'state' => array_key_exists('state', $data) ? Validator::sanitizeString((string) $data['state']) : $customer['state'],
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
            return Response::error('Cannot delete customer with existing bills or invoices.', 409, 'customer_has_invoices');
        }

        $payCheck = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE party_type = 'customer' AND party_id = :cid AND business_id = :bid");
        $payCheck->execute(['cid' => $id, 'bid' => $businessId]);
        if ((int) $payCheck->fetchColumn() > 0) {
            return Response::error('Cannot delete customer with existing payment records.', 409, 'customer_has_payments');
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
            SELECT id, invoice_number, invoice_type, is_gst, invoice_date, due_date, grand_total, amount_paid, balance_due, payment_status
            FROM invoices
            WHERE customer_id = :cid AND business_id = :bid
            ORDER BY invoice_date DESC, id DESC
        ');
        $invStmt->execute(['cid' => $id, 'bid' => $businessId]);
        $invoices = $invStmt->fetchAll();

        $totalSales = 0.0;
        $totalPaid = 0.0;
        $outstanding = (float) ($customer['opening_balance'] ?? 0);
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
                'total_bills' => count($invoices),
                'total_sales' => number_format($totalSales, 2, '.', ''),
                'total_paid' => number_format($totalPaid, 2, '.', ''),
                'outstanding_balance' => number_format($outstanding, 2, '.', ''),
                'pending_balance' => number_format($outstanding, 2, '.', ''),
            ],
            'invoices' => $invoices,
        ]);
    }
}
