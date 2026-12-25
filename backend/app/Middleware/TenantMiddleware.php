<?php

declare(strict_types=1);

namespace BillMaster\Middleware;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;

final class TenantMiddleware
{
    public static function requireBusiness(string $permission = '*'): callable
    {
        return function (Request $request) use ($permission): ?Response {
            if ($request->user === null) {
                return Response::error('Authentication required.', 401, 'unauthorized');
            }

            $businessIdRaw = $request->header('X-Business-Id')
                ?? $request->param('businessId')
                ?? $request->query('business_id');

            if ($businessIdRaw === null || !ctype_digit((string) $businessIdRaw)) {
                return Response::error('Valid X-Business-Id header is required for tenant isolation.', 400, 'business_id_required');
            }

            $businessId = (int) $businessIdRaw;
            $pdo = Database::connection();

            $stmt = $pdo->prepare('
                SELECT b.*, bu.role AS member_role, bu.is_active AS member_active
                FROM businesses b
                INNER JOIN business_users bu ON bu.business_id = b.id
                WHERE b.id = :business_id AND bu.user_id = :user_id
                LIMIT 1
            ');
            $stmt->execute([
                'business_id' => $businessId,
                'user_id' => $request->user['id'],
            ]);
            $row = $stmt->fetch();

            if (!$row || (int) $row['member_active'] !== 1) {
                return Response::error('You do not have access to this business.', 403, 'forbidden_tenant');
            }

            if ((int) $row['is_active'] !== 1) {
                return Response::error('This business is currently inactive.', 403, 'business_inactive');
            }

            $role = (string) $row['member_role'];
            if (!self::roleHasPermission($role, $permission)) {
                return Response::error("Role '{$role}' does not have permission '{$permission}'.", 403, 'forbidden_permission');
            }

            $request->business = $row;
            $request->businessRole = $role;

            return null;
        };
    }

    public static function roleHasPermission(string $role, string $permission): bool
    {
        if ($permission === '*') {
            return true;
        }
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $matrix = $config['role_permissions'] ?? [];
        $perms = $matrix[$role] ?? [];

        if (in_array('*', $perms, true) || in_array($permission, $perms, true)) {
            return true;
        }

        $prefix = explode('.', $permission)[0] . '.*';
        return in_array($prefix, $perms, true);
    }
}
