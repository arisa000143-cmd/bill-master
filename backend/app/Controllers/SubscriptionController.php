<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Services\AuthService;
use BillMaster\Validation\Validator;

final class SubscriptionController
{
    public function plans(): Response
    {
        $plans = Database::connection()
            ->query('SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')
            ->fetchAll();

        foreach ($plans as &$p) {
            if (is_string($p['features_json'] ?? null)) {
                $p['features'] = json_decode($p['features_json'], true) ?: [];
            }
        }
        return Response::success($plans, 'Subscription plans fetched.');
    }

    public function current(Request $request): Response
    {
        $userId = (int) $request->user['id'];
        $plan = AuthService::getEffectivePlan($userId);

        $pdo = Database::connection();
        $subsStmt = $pdo->prepare('
            SELECT s.*, sp.name AS plan_name, sp.slug AS plan_slug
            FROM subscriptions s
            INNER JOIN subscription_plans sp ON sp.id = s.plan_id
            WHERE s.user_id = :uid
            ORDER BY s.id DESC LIMIT 10
        ');
        $subsStmt->execute(['uid' => $userId]);

        $bizCountStmt = $pdo->prepare('SELECT COUNT(*) FROM businesses WHERE owner_id = :uid');
        $bizCountStmt->execute(['uid' => $userId]);

        return Response::success([
            'effective_plan' => $plan,
            'usage' => [
                'businesses_used' => (int) $bizCountStmt->fetchColumn(),
            ],
            'history' => $subsStmt->fetchAll(),
        ]);
    }

    public function requestUpgrade(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'plan_id' => 'required|integer',
            'billing_cycle' => 'required|in:monthly,yearly',
            'payment_reference' => 'required|min:3|max:150',
            'payment_method' => 'required|max:50',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();
        $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 LIMIT 1');
        $planStmt->execute(['id' => (int) $data['plan_id']]);
        $plan = $planStmt->fetch();
        if (!$plan) {
            return Response::error('Subscription plan not found.', 404, 'not_found');
        }

        $amount = $data['billing_cycle'] === 'yearly' ? $plan['price_yearly'] : $plan['price_monthly'];
        $userId = (int) $request->user['id'];

        $pdo->prepare("
            INSERT INTO subscriptions (user_id, plan_id, status, billing_cycle, amount_paid, payment_reference, payment_method, notes)
            VALUES (:uid, :pid, 'pending', :cycle, :amt, :ref, :pm, :notes)
        ")->execute([
            'uid' => $userId,
            'pid' => (int) $plan['id'],
            'cycle' => $data['billing_cycle'],
            'amt' => $amount,
            'ref' => Validator::sanitizeString((string) $data['payment_reference']),
            'pm' => Validator::sanitizeString((string) $data['payment_method']),
            'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : null,
        ]);

        $subId = (int) $pdo->lastInsertId();
        AuditService::log('subscription.upgrade_requested', $userId, null, 'subscription', (string) $subId, ['plan' => $plan['slug']], $request->ip(), $request->userAgent());

        return Response::success([
            'id' => $subId,
            'status' => 'pending',
            'amount_due' => $amount,
            'plan' => $plan['name'],
        ], 'Upgrade request submitted for Super Admin verification.', 201);
    }
}
