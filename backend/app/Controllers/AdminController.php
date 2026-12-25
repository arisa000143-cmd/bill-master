<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Validation\Validator;

final class AdminController
{
    public function stats(): Response
    {
        $pdo = Database::connection();
        $now = date('Y-m-d H:i:s');
        return Response::success([
            'total_users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'suspended_users' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_suspended = 1')->fetchColumn(),
            'total_businesses' => (int) $pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn(),
            'active_businesses' => (int) $pdo->query('SELECT COUNT(*) FROM businesses WHERE is_active = 1')->fetchColumn(),
            'active_subscriptions' => (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND (ends_at IS NULL OR ends_at >= '{$now}')")->fetchColumn(),
            'pending_subscriptions' => (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'pending'")->fetchColumn(),
            'expired_subscriptions' => (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'expired' OR (status = 'active' AND ends_at < '{$now}')")->fetchColumn(),
            'total_invoices' => (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn(),
            'subscription_revenue' => number_format((float) $pdo->query("SELECT COALESCE(SUM(amount_paid), 0) FROM subscriptions WHERE status = 'active'")->fetchColumn(), 2, '.', ''),
        ]);
    }

    public function users(Request $request): Response
    {
        $pg = $request->pagination();
        $pdo = Database::connection();
        $total = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $stmt = $pdo->prepare('
            SELECT id, name, email, phone, system_role, is_active, is_suspended, email_verified_at, last_login_at, created_at
            FROM users ORDER BY id DESC LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':limit', $pg['per_page'], \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        return Response::paginated($stmt->fetchAll(), $total, $pg['page'], $pg['per_page']);
    }

    public function toggleSuspendUser(Request $request): Response
    {
        $targetId = (int) $request->param('id');
        if ($targetId === (int) $request->user['id']) {
            return Response::error('Cannot suspend your own Super Admin account.', 422, 'cannot_suspend_self');
        }
        $suspend = (bool) ($request->input('is_suspended') ?? true);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('UPDATE users SET is_suspended = :s WHERE id = :id');
        $stmt->execute(['s' => $suspend ? 1 : 0, 'id' => $targetId]);
        if ($stmt->rowCount() === 0) {
            return Response::error('User not found.', 404, 'not_found');
        }
        if ($suspend) {
            $pdo->prepare('UPDATE auth_tokens SET revoked_at = :now WHERE user_id = :uid AND revoked_at IS NULL')
                ->execute(['now' => date('Y-m-d H:i:s'), 'uid' => $targetId]);
        }
        AuditService::log('admin.user.suspend', $request->user['id'], null, 'user', (string) $targetId, ['is_suspended' => $suspend], $request->ip(), $request->userAgent());
        return Response::success(['user_id' => $targetId, 'is_suspended' => $suspend], 'User status updated.');
    }

    public function businesses(Request $request): Response
    {
        $pg = $request->pagination();
        $pdo = Database::connection();
        $total = (int) $pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
        $stmt = $pdo->prepare('
            SELECT b.*, u.name AS owner_name, u.email AS owner_email
            FROM businesses b
            INNER JOIN users u ON u.id = b.owner_id
            ORDER BY b.id DESC LIMIT :limit OFFSET :offset
        ');
        $stmt->bindValue(':limit', $pg['per_page'], \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], \PDO::PARAM_INT);
        $stmt->execute();
        return Response::paginated($stmt->fetchAll(), $total, $pg['page'], $pg['per_page']);
    }

    public function toggleBusinessActive(Request $request): Response
    {
        $bid = (int) $request->param('id');
        $active = (bool) ($request->input('is_active') ?? true);
        $stmt = Database::connection()->prepare('UPDATE businesses SET is_active = :a WHERE id = :id');
        $stmt->execute(['a' => $active ? 1 : 0, 'id' => $bid]);
        if ($stmt->rowCount() === 0) {
            return Response::error('Business not found.', 404, 'not_found');
        }
        AuditService::log('admin.business.status', $request->user['id'], $bid, 'business', (string) $bid, ['is_active' => $active], $request->ip(), $request->userAgent());
        return Response::success(['business_id' => $bid, 'is_active' => $active], 'Business status updated.');
    }

    public function subscriptions(Request $request): Response
    {
        $status = $request->query('status');
        $pdo = Database::connection();
        $sql = '
            SELECT s.*, u.name AS user_name, u.email AS user_email, sp.name AS plan_name, sp.slug AS plan_slug
            FROM subscriptions s
            INNER JOIN users u ON u.id = s.user_id
            INNER JOIN subscription_plans sp ON sp.id = s.plan_id
        ';
        $params = [];
        if ($status) {
            $sql .= ' WHERE s.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY s.id DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return Response::success($stmt->fetchAll(), 'Subscriptions fetched.');
    }

    public function verifySubscription(Request $request): Response
    {
        $subId = (int) $request->param('id');
        $action = (string) ($request->input('action') ?? 'approve'); // approve | reject
        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT * FROM subscriptions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $subId]);
        $sub = $stmt->fetch();
        if (!$sub) {
            return Response::error('Subscription not found.', 404, 'not_found');
        }

        if ($action === 'reject') {
            $pdo->prepare("UPDATE subscriptions SET status = 'cancelled', verified_by = :vby, verified_at = :vat WHERE id = :id")
                ->execute(['vby' => $request->user['id'], 'vat' => date('Y-m-d H:i:s'), 'id' => $subId]);
            return Response::success(['id' => $subId, 'status' => 'cancelled'], 'Subscription rejected.');
        }

        $now = date('Y-m-d H:i:s');
        $ends = $sub['billing_cycle'] === 'yearly'
            ? date('Y-m-d H:i:s', strtotime('+1 year'))
            : date('Y-m-d H:i:s', strtotime('+1 month'));

        Database::beginTransaction();
        try {
            // Expire previous active subscriptions for this user
            $pdo->prepare("UPDATE subscriptions SET status = 'expired' WHERE user_id = :uid AND status = 'active' AND id != :id")
                ->execute(['uid' => $sub['user_id'], 'id' => $subId]);

            $pdo->prepare("UPDATE subscriptions SET status = 'active', verified_by = :vby, verified_at = :vat, starts_at = :sat, ends_at = :eat WHERE id = :id")
                ->execute([
                    'vby' => $request->user['id'],
                    'vat' => $now,
                    'sat' => $now,
                    'eat' => $ends,
                    'id' => $subId,
                ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('admin.subscription.verify', $request->user['id'], null, 'subscription', (string) $subId, ['action' => 'approve'], $request->ip(), $request->userAgent());
        return Response::success(['id' => $subId, 'status' => 'active', 'ends_at' => $ends], 'Subscription verified and activated.');
    }

    public function updatePlan(Request $request): Response
    {
        $planId = (int) $request->param('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();
        if (!$plan) {
            return Response::error('Plan not found.', 404, 'not_found');
        }

        $data = $request->all();
        $pdo->prepare('
            UPDATE subscription_plans
            SET name = :name,
                description = :desc,
                price_monthly = :pm,
                price_yearly = :py,
                max_businesses = :mb,
                max_users_per_business = :mu,
                max_invoices_per_month = :mi,
                max_products = :mp,
                features_json = :fj,
                is_active = :active
            WHERE id = :id
        ')->execute([
            'name' => isset($data['name']) ? Validator::sanitizeString((string) $data['name']) : $plan['name'],
            'desc' => array_key_exists('description', $data) ? Validator::sanitizeString((string) $data['description']) : $plan['description'],
            'pm' => isset($data['price_monthly']) ? number_format((float) $data['price_monthly'], 2, '.', '') : $plan['price_monthly'],
            'py' => isset($data['price_yearly']) ? number_format((float) $data['price_yearly'], 2, '.', '') : $plan['price_yearly'],
            'mb' => isset($data['max_businesses']) ? (int) $data['max_businesses'] : $plan['max_businesses'],
            'mu' => isset($data['max_users_per_business']) ? (int) $data['max_users_per_business'] : $plan['max_users_per_business'],
            'mi' => isset($data['max_invoices_per_month']) ? (int) $data['max_invoices_per_month'] : $plan['max_invoices_per_month'],
            'mp' => isset($data['max_products']) ? (int) $data['max_products'] : $plan['max_products'],
            'fj' => isset($data['features']) ? json_encode($data['features']) : $plan['features_json'],
            'active' => isset($data['is_active']) ? ((bool) $data['is_active'] ? 1 : 0) : $plan['is_active'],
            'id' => $planId,
        ]);

        $updated = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = :id');
        $updated->execute(['id' => $planId]);
        return Response::success($updated->fetch(), 'Subscription plan updated.');
    }

    public function getSettings(): Response
    {
        $rows = Database::connection()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[$r['setting_key']] = $r['setting_value'];
        }
        return Response::success($map, 'System settings fetched.');
    }

    public function updateSettings(Request $request): Response
    {
        $data = $request->all();
        $pdo = Database::connection();
        $check = $pdo->prepare('SELECT setting_key FROM system_settings WHERE setting_key = :k');
        $upd = $pdo->prepare('UPDATE system_settings SET setting_value = :v, updated_by = :u WHERE setting_key = :k');
        $ins = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (:k, :v, :u)');

        foreach ($data as $k => $v) {
            $key = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $k) ?? '';
            if ($key === '') {
                continue;
            }
            $check->execute(['k' => $key]);
            if ($check->fetch()) {
                $upd->execute(['k' => $key, 'v' => (string) $v, 'u' => $request->user['id']]);
            } else {
                $ins->execute(['k' => $key, 'v' => (string) $v, 'u' => $request->user['id']]);
            }
        }
        return $this->getSettings();
    }

    public function auditLogs(): Response
    {
        $rows = Database::connection()
            ->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 100')
            ->fetchAll();
        return Response::success($rows, 'Audit logs fetched.');
    }
}
