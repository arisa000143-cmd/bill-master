<?php

declare(strict_types=1);

namespace BillMaster\Middleware;

use BillMaster\Core\Request;
use BillMaster\Core\Response;

final class SuperAdminMiddleware
{
    public static function requireSuperAdmin(Request $request): ?Response
    {
        if ($request->user === null) {
            return Response::error('Authentication required.', 401, 'unauthorized');
        }
        if (($request->user['system_role'] ?? '') !== 'super_admin') {
            return Response::error('Super Admin access required.', 403, 'forbidden_super_admin');
        }
        return null;
    }
}
