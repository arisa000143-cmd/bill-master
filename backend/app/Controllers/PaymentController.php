<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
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
            SELECT * FROM payments
            WHERE business_id = :bid
            ORDER BY payment_date DESC, id DESC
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
                INSERT INTO payments (business_id, payment_direction, party_type, party_id, invoice_id, purchase_id, amount, payment_date, payment_method, reference_number, notes, created_by)
                VALUES (:bid, :dir, :ptype, :pid, :iid, :pur_id, :amt, :pdate, :pm, :ref, :notes, :uid)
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
                'ref' => isset($data['reference_number']) ? Validator::sanitizeString((string) $data['reference_number']) : null,
                'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : null,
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
}
