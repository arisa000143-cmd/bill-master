<?php

declare(strict_types=1);

namespace BillMaster\Middleware;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuthService;

final class AuthMiddleware
{
    public static function requireAuth(Request $request): ?Response
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return Response::error('Authentication required.', 401, 'unauthorized');
        }

        $pdo = Database::connection();
        $hash = AuthService::hashToken($token);

        $stmt = $pdo->prepare("
            SELECT u.id, u.name, u.email, u.phone, u.system_role, u.is_active, u.is_suspended, u.email_verified_at,
                   t.id AS token_id, t.expires_at, t.revoked_at
            FROM auth_tokens t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = :token_hash AND t.token_type = 'access'
            LIMIT 1
        ");
        $stmt->execute(['token_hash' => $hash]);
        $row = $stmt->fetch();

        if (!$row || $row['revoked_at'] !== null) {
            return Response::error('Invalid or revoked access token.', 401, 'invalid_token');
        }

        if (strtotime((string) $row['expires_at']) < time()) {
            return Response::error('Access token has expired.', 401, 'token_expired');
        }

        if ((int) $row['is_suspended'] === 1 || (int) $row['is_active'] !== 1) {
            return Response::error('Your account is suspended or inactive.', 403, 'account_suspended');
        }

        $request->user = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'system_role' => $row['system_role'],
            'email_verified_at' => $row['email_verified_at'],
            'token_id' => (int) $row['token_id'],
        ];

        return null;
    }
}
