<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Services\PdfService;
use BillMaster\Validation\Validator;

final class PaymentController
{
    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $pdo = Database::connection();

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE business_id = :bid');
        $cnt->execute(['bid' => $businessId]);
        $total = (int) $cnt->fetchColumn();

        $stmt = $pdo->prepare('
            SELECT p.*,
                   CASE WHEN p.party_type = "customer" THEN c.name ELSE s.name END AS party_name
            FROM payments p
            LEFT JOIN customers c ON p.party_type = "customer" AND c.id = p.party_id AND c.business_id = p.business_id
            LEFT JOIN suppliers s ON p.party_type = "supplier" AND s.id = p.party_id AND s.business_id = p.business_id
            WHERE p.business_id = :bid
            ORDER BY p.payment_date DESC, p.id DESC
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
            'payment_direction' => 'required|in:in,out',
            'party_type' => 'required|in:customer,supplier',
            'party_id' => 'required|integer',
            'amount' => 'required|numeric',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,upi,bank_transfer,card,cheque,other',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $amount = number_format((float) $data['amount'], 2, '.', '');
        if (bccomp($amount, '0.00', 2) <= 0) {
            return Response::error('Payment amount must be greater than zero.', 422, 'validation_error');
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();

        $idempotencyKey = isset($data['idempotency_key']) ? Validator::sanitizeString((string) $data['idempotency_key']) : null;
        $refNum = isset($data['reference_number']) ? Validator::sanitizeString((string) $data['reference_number']) : null;

        // Duplicate payment prevention
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dupStmt = $pdo->prepare('SELECT id FROM payments WHERE business_id = :bid AND idempotency_key = :ikey LIMIT 1');
            $dupStmt->execute(['bid' => $businessId, 'ikey' => $idempotencyKey]);
            if ($dupStmt->fetch()) {
                return Response::error('Duplicate payment detected (idempotency key already used).', 409, 'duplicate_payment');
            }
        }
        if ($refNum !== null && $refNum !== '') {
            $refDup = $pdo->prepare('SELECT id FROM payments WHERE business_id = :bid AND party_id = :pid AND reference_number = :ref AND amount = :amt LIMIT 1');
            $refDup->execute(['bid' => $businessId, 'pid' => (int) $data['party_id'], 'ref' => $refNum, 'amt' => $amount]);
            if ($refDup->fetch()) {
                return Response::error("Duplicate payment with reference '{$refNum}' already exists.", 409, 'duplicate_payment');
            }
        }

        Database::beginTransaction();
        try {
            $invoiceId = !empty($data['invoice_id']) ? (int) $data['invoice_id'] : null;
            $purchaseId = !empty($data['purchase_id']) ? (int) $data['purchase_id'] : null;

            if ($invoiceId !== null) {
                $invStmt = $pdo->prepare('SELECT * FROM invoices WHERE id = :id AND business_id = :bid LIMIT 1');
                $invStmt->execute(['id' => $invoiceId, 'bid' => $businessId]);
                $inv = $invStmt->fetch();
                if (!$inv) {
                    Database::rollBack();
                    return Response::error('Invoice not found in this business.', 404, 'not_found');
                }
                if (bccomp($amount, (string) $inv['balance_due'], 2) > 0) {
                    Database::rollBack();
                    return Response::error('Payment exceeds invoice balance due.', 422, 'overpayment');
                }
                $newPaid = bcadd((string) $inv['amount_paid'], $amount, 2);
                $newBal = bcsub((string) $inv['grand_total'], $newPaid, 2);
                $status = bccomp($newBal, '0.00', 2) === 0 ? 'paid' : 'partial';

                $pdo->prepare('UPDATE invoices SET amount_paid = :paid, balance_due = :bal, payment_status = :status WHERE id = :id AND business_id = :bid')
                    ->execute(['paid' => $newPaid, 'bal' => $newBal, 'status' => $status, 'id' => $invoiceId, 'bid' => $businessId]);
            }

            if ($purchaseId !== null) {
                $purStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = :id AND business_id = :bid LIMIT 1');
                $purStmt->execute(['id' => $purchaseId, 'bid' => $businessId]);
                $pur = $purStmt->fetch();
                if (!$pur) {
                    Database::rollBack();
                    return Response::error('Purchase not found in this business.', 404, 'not_found');
                }
                if (bccomp($amount, (string) $pur['balance_due'], 2) > 0) {
                    Database::rollBack();
                    return Response::error('Payment exceeds purchase balance due.', 422, 'overpayment');
                }
                $newPaid = bcadd((string) $pur['amount_paid'], $amount, 2);
                $newBal = bcsub((string) $pur['grand_total'], $newPaid, 2);
                $status = bccomp($newBal, '0.00', 2) === 0 ? 'paid' : 'partial';

                $pdo->prepare('UPDATE purchases SET amount_paid = :paid, balance_due = :bal, payment_status = :status WHERE id = :id AND business_id = :bid')
                    ->execute(['paid' => $newPaid, 'bal' => $newBal, 'status' => $status, 'id' => $purchaseId, 'bid' => $businessId]);
            }

            $pdo->prepare('
                INSERT INTO payments (business_id, payment_direction, party_type, party_id, invoice_id, purchase_id, amount, payment_date, payment_method, reference_number, idempotency_key, notes, created_by)
                VALUES (:bid, :dir, :ptype, :pid, :iid, :pur_id, :amt, :pdate, :pm, :ref, :ikey, :notes, :uid)
            ')->execute([
                'bid' => $businessId,
                'dir' => $data['payment_direction'],
                'ptype' => $data['party_type'],
                'pid' => (int) $data['party_id'],
                'iid' => $invoiceId,
                'pur_id' => $purchaseId,
                'amt' => $amount,
                'pdate' => $data['payment_date'],
                'pm' => $data['payment_method'],
                'ref' => $refNum,
                'ikey' => $idempotencyKey,
                'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : ($invoiceId === null ? 'Advance / On-account payment' : null),
                'uid' => $request->user['id'],
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('payment.create', $request->user['id'], $businessId, 'payment', (string) $paymentId, ['amount' => $amount], $request->ip(), $request->userAgent());

        $row = $pdo->prepare('SELECT * FROM payments WHERE id = :id');
        $row->execute(['id' => $paymentId]);
        return Response::success($row->fetch(), 'Payment recorded.', 201);
    }

    public function receipt(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $paymentId = (int) $request->param('id');
        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = :id AND business_id = :bid LIMIT 1');
        $stmt->execute(['id' => $paymentId, 'bid' => $businessId]);
        $payment = $stmt->fetch();
        if (!$payment) {
            return Response::error('Payment not found.', 404, 'not_found');
        }

        $partyName = 'Party #' . $payment['party_id'];
        if ($payment['party_type'] === 'customer') {
            $pStmt = $pdo->prepare('SELECT name, phone FROM customers WHERE id = :id AND business_id = :bid');
            $pStmt->execute(['id' => $payment['party_id'], 'bid' => $businessId]);
            $party = $pStmt->fetch();
        } else {
            $pStmt = $pdo->prepare('SELECT name, phone FROM suppliers WHERE id = :id AND business_id = :bid');
            $pStmt->execute(['id' => $payment['party_id'], 'bid' => $businessId]);
            $party = $pStmt->fetch();
        }
        $partyName = $party['name'] ?? $partyName;

        $html = PdfService::generatePaymentReceiptHtml($request->business, $payment, $partyName);
        return Response::raw($html, 'text/html; charset=utf-8', 200);
    }
}
