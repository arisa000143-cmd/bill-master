<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Validation\Validator;

final class ExpenseController
{
    public function categories(Request $request): Response
    {
        $stmt = Database::connection()->prepare('SELECT * FROM expense_categories WHERE business_id = :bid ORDER BY name ASC');
        $stmt->execute(['bid' => $request->business['id']]);
        return Response::success($stmt->fetchAll(), 'Expense categories fetched.');
    }

    public function storeCategory(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, ['name' => 'required|min:1|max:120']);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO expense_categories (business_id, name) VALUES (:bid, :name)')
            ->execute(['bid' => $request->business['id'], 'name' => Validator::sanitizeString((string) $data['name'])]);
        return Response::success(['id' => (int) $pdo->lastInsertId(), 'name' => $data['name']], 'Expense category created.', 201);
    }

    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $pdo = Database::connection();

        $cnt = $pdo->prepare('SELECT COUNT(*) FROM expenses WHERE business_id = :bid');
        $cnt->execute(['bid' => $businessId]);
        $total = (int) $cnt->fetchColumn();

        $stmt = $pdo->prepare('
            SELECT e.*, ec.name AS category_name
            FROM expenses e
            LEFT JOIN expense_categories ec ON ec.id = e.category_id AND ec.business_id = e.business_id
            WHERE e.business_id = :bid
            ORDER BY e.expense_date DESC, e.id DESC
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
            'title' => 'required|min:1|max:190',
            'amount' => 'required|numeric',
            'expense_date' => 'required|date',
            'payment_method' => 'in:cash,upi,bank_transfer,card,cheque,other',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }
        if ((float) $data['amount'] <= 0) {
            return Response::error('Expense amount must be greater than zero.', 422, 'validation_error');
        }

        $pdo = Database::connection();
        $pdo->prepare('
            INSERT INTO expenses (business_id, category_id, title, amount, expense_date, payment_method, reference_number, notes, created_by)
            VALUES (:bid, :cid, :title, :amt, :edate, :pm, :ref, :notes, :uid)
        ')->execute([
            'bid' => $request->business['id'],
            'cid' => !empty($data['category_id']) ? (int) $data['category_id'] : null,
            'title' => Validator::sanitizeString((string) $data['title']),
            'amt' => number_format((float) $data['amount'], 2, '.', ''),
            'edate' => $data['expense_date'],
            'pm' => $data['payment_method'] ?? 'cash',
            'ref' => isset($data['reference_number']) ? Validator::sanitizeString((string) $data['reference_number']) : null,
            'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : null,
            'uid' => $request->user['id'],
        ]);

        $id = (int) $pdo->lastInsertId();
        $row = $pdo->prepare('SELECT * FROM expenses WHERE id = :id');
        $row->execute(['id' => $id]);
        return Response::success($row->fetch(), 'Expense recorded.', 201);
    }

    public function destroy(Request $request): Response
    {
        $stmt = Database::connection()->prepare('DELETE FROM expenses WHERE id = :id AND business_id = :bid');
        $stmt->execute(['id' => (int) $request->param('id'), 'bid' => $request->business['id']]);
        if ($stmt->rowCount() === 0) {
            return Response::error('Expense not found.', 404, 'not_found');
        }
        return Response::success(null, 'Expense deleted.');
    }

    public function monthlySummary(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $month = (string) ($request->query('month') ?? date('Y-m'));
        $start = $month . '-01';
        $end = date('Y-m-t', strtotime($start));

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT COALESCE(ec.name, "Uncategorized") AS category, COALESCE(SUM(e.amount), 0) AS total_amount, COUNT(*) AS entries
            FROM expenses e
            LEFT JOIN expense_categories ec ON ec.id = e.category_id
            WHERE e.business_id = :bid AND e.expense_date BETWEEN :start AND :end
            GROUP BY ec.name
            ORDER BY total_amount DESC
        ');
        $stmt->execute(['bid' => $businessId, 'start' => $start, 'end' => $end]);
        $byCategory = $stmt->fetchAll();

        $total = 0.0;
        foreach ($byCategory as $row) {
            $total += (float) $row['total_amount'];
        }

        return Response::success([
            'month' => $month,
            'total_expenses' => number_format($total, 2, '.', ''),
            'by_category' => $byCategory,
        ]);
    }
}
