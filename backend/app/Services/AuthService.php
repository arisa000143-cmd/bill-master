<?php

declare(strict_types=1);

namespace BillMaster\Services;

use BillMaster\Core\Database;
use BillMaster\Core\Env;

final class AuthService
{
    public static function hashToken(string $plainToken): string
    {
        $secret = Env::get('APP_SECRET', 'bill-master-dev-secret') ?? 'bill-master-dev-secret';
        return hash_hmac('sha256', $plainToken, $secret);
    }

    public static function generateToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function issueTokens(int $userId, string $deviceName = 'web', string $ip = '127.0.0.1'): array
    {
        $pdo = Database::connection();
        $accessPlain = self::generateToken(32);
        $refreshPlain = self::generateToken(32);

        $accessTtl = Env::getInt('TOKEN_TTL_SECONDS', 86400);
        $refreshTtl = Env::getInt('REFRESH_TOKEN_TTL_SECONDS', 2592000);

        $accessExpires = date('Y-m-d H:i:s', time() + $accessTtl);
        $refreshExpires = date('Y-m-d H:i:s', time() + $refreshTtl);

        $stmt = $pdo->prepare('
            INSERT INTO auth_tokens (user_id, token_hash, token_type, device_name, ip_address, expires_at)
            VALUES (:user_id, :token_hash, :token_type, :device_name, :ip_address, :expires_at)
        ');

        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => self::hashToken($accessPlain),
            'token_type' => 'access',
            'device_name' => substr($deviceName, 0, 150),
            'ip_address' => substr($ip, 0, 45),
            'expires_at' => $accessExpires,
        ]);

        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => self::hashToken($refreshPlain),
            'token_type' => 'refresh',
            'device_name' => substr($deviceName, 0, 150),
            'ip_address' => substr($ip, 0, 45),
            'expires_at' => $refreshExpires,
        ]);

        return [
            'access_token' => $accessPlain,
            'refresh_token' => $refreshPlain,
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'expires_at' => $accessExpires,
        ];
    }

    public static function assignFreePlanIfNone(int $userId): void
    {
        $pdo = Database::connection();
        $check = $pdo->prepare("SELECT id FROM subscriptions WHERE user_id = :user_id AND status = 'active' LIMIT 1");
        $check->execute(['user_id' => $userId]);
        if ($check->fetch()) {
            return;
        }

        $planStmt = $pdo->prepare("SELECT id FROM subscription_plans WHERE slug = 'free' LIMIT 1");
        $planStmt->execute();
        $plan = $planStmt->fetch();
        if (!$plan) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $end = date('Y-m-d H:i:s', strtotime('+10 years'));
        $ins = $pdo->prepare("
            INSERT INTO subscriptions (user_id, plan_id, status, billing_cycle, amount_paid, verified_at, starts_at, ends_at)
            VALUES (:user_id, :plan_id, 'active', 'monthly', 0.00, :verified_at, :starts_at, :ends_at)
        ");
        $ins->execute([
            'user_id' => $userId,
            'plan_id' => $plan['id'],
            'verified_at' => $now,
            'starts_at' => $now,
            'ends_at' => $end,
        ]);
    }

    public static function getEffectivePlan(int $userId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare("
            SELECT sp.*, s.status AS subscription_status, s.ends_at AS subscription_ends_at
            FROM subscriptions s
            INNER JOIN subscription_plans sp ON sp.id = s.plan_id
            WHERE s.user_id = :user_id AND s.status = 'active'
              AND (s.ends_at IS NULL OR s.ends_at >= :now)
            ORDER BY s.id DESC
            LIMIT 1
        ");
        $stmt->execute(['user_id' => $userId, 'now' => date('Y-m-d H:i:s')]);
        $row = $stmt->fetch();

        if ($row) {
            return $row;
        }

        // Fallback to Free plan limits if no active subscription
        $free = $pdo->query("SELECT * FROM subscription_plans WHERE slug = 'free' LIMIT 1")->fetch();
        return $free ?: [
            'slug' => 'free',
            'name' => 'Free',
            'max_businesses' => 1,
            'max_users_per_business' => 1,
            'max_invoices_per_month' => 50,
            'max_products' => 100,
            'features_json' => '["gst_invoicing","pdf_export","basic_reports"]',
        ];
    }
}
