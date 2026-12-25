<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Services\AuthService;
use BillMaster\Validation\Validator;

final class AuthController
{
    public function register(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'name' => 'required|min:2|max:150',
            'email' => 'required|email|max:190',
            'password' => 'required|min:8|max:128',
            'phone' => 'max:30',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();

        // Check registration setting
        $setting = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'allow_registration'")->fetchColumn();
        if ($setting === '0') {
            return Response::error('New user registration is currently disabled.', 403, 'registration_disabled');
        }

        $email = strtolower(trim((string) $data['email']));
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $exists->execute(['email' => $email]);
        if ($exists->fetch()) {
            return Response::error('An account with this email already exists.', 409, 'email_exists');
        }

        $verificationToken = AuthService::generateToken(24);
        $hash = password_hash((string) $data['password'], PASSWORD_BCRYPT);

        Database::beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO users (name, email, phone, password_hash, system_role, is_active, is_suspended, email_verification_token)
                VALUES (:name, :email, :phone, :password_hash, :system_role, 1, 0, :verification_token)
            ');
            $stmt->execute([
                'name' => Validator::sanitizeString((string) $data['name']),
                'email' => $email,
                'phone' => isset($data['phone']) ? Validator::sanitizeString((string) $data['phone']) : null,
                'password_hash' => $hash,
                'system_role' => 'user',
                'verification_token' => $verificationToken,
            ]);
            $userId = (int) $pdo->lastInsertId();

            AuthService::assignFreePlanIfNone($userId);
            $tokens = AuthService::issueTokens($userId, (string) ($data['device_name'] ?? 'web'), $request->ip());

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('auth.register', $userId, null, 'user', (string) $userId, ['email' => $email], $request->ip(), $request->userAgent());

        return Response::success([
            'user' => [
                'id' => $userId,
                'name' => Validator::sanitizeString((string) $data['name']),
                'email' => $email,
                'system_role' => 'user',
                'email_verified' => false,
            ],
            'verification_token_preview' => $verificationToken,
            'tokens' => $tokens,
        ], 'Registration successful.', 201);
    }

    public function login(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'email' => 'required|email',
            'password' => 'required',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();
        $email = strtolower(trim((string) $data['email']));

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify((string) $data['password'], (string) $user['password_hash'])) {
            return Response::error('Invalid email or password.', 401, 'invalid_credentials');
        }

        if ((int) $user['is_suspended'] === 1 || (int) $user['is_active'] !== 1) {
            return Response::error('Your account has been suspended.', 403, 'account_suspended');
        }

        $pdo->prepare('UPDATE users SET last_login_at = :now WHERE id = :id')
            ->execute(['now' => date('Y-m-d H:i:s'), 'id' => $user['id']]);

        $tokens = AuthService::issueTokens((int) $user['id'], (string) ($data['device_name'] ?? 'web'), $request->ip());
        AuditService::log('auth.login', (int) $user['id'], null, 'user', (string) $user['id'], [], $request->ip(), $request->userAgent());

        return Response::success([
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'system_role' => $user['system_role'],
                'email_verified' => $user['email_verified_at'] !== null,
            ],
            'tokens' => $tokens,
        ], 'Login successful.');
    }

    public function logout(Request $request): Response
    {
        $pdo = Database::connection();
        $tokenId = $request->user['token_id'] ?? null;
        if ($tokenId !== null) {
            $pdo->prepare('UPDATE auth_tokens SET revoked_at = :now WHERE id = :id')
                ->execute(['now' => date('Y-m-d H:i:s'), 'id' => $tokenId]);
        }
        AuditService::log('auth.logout', $request->user['id'] ?? null, null, 'user', (string) ($request->user['id'] ?? ''), [], $request->ip(), $request->userAgent());
        return Response::success(null, 'Logged out successfully.');
    }

    public function refresh(Request $request): Response
    {
        $refreshToken = (string) ($request->input('refresh_token') ?? '');
        if ($refreshToken === '') {
            return Response::error('refresh_token is required.', 422, 'validation_error');
        }

        $pdo = Database::connection();
        $hash = AuthService::hashToken($refreshToken);
        $stmt = $pdo->prepare("
            SELECT t.*, u.is_active, u.is_suspended
            FROM auth_tokens t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = :hash AND t.token_type = 'refresh'
            LIMIT 1
        ");
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();

        if (!$row || $row['revoked_at'] !== null || strtotime((string) $row['expires_at']) < time()) {
            return Response::error('Invalid or expired refresh token.', 401, 'invalid_refresh_token');
        }
        if ((int) $row['is_suspended'] === 1 || (int) $row['is_active'] !== 1) {
            return Response::error('Account is suspended.', 403, 'account_suspended');
        }

        // Rotate refresh token
        $pdo->prepare('UPDATE auth_tokens SET revoked_at = :now WHERE id = :id')
            ->execute(['now' => date('Y-m-d H:i:s'), 'id' => $row['id']]);

        $tokens = AuthService::issueTokens((int) $row['user_id'], (string) ($row['device_name'] ?? 'web'), $request->ip());
        return Response::success(['tokens' => $tokens], 'Token refreshed.');
    }

    public function me(Request $request): Response
    {
        $userId = (int) $request->user['id'];
        $plan = AuthService::getEffectivePlan($userId);

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT b.id, b.name, b.gstin, b.state, b.logo_path, bu.role
            FROM businesses b
            INNER JOIN business_users bu ON bu.business_id = b.id
            WHERE bu.user_id = :user_id AND bu.is_active = 1 AND b.is_active = 1
            ORDER BY b.id ASC
        ');
        $stmt->execute(['user_id' => $userId]);

        return Response::success([
            'user' => $request->user,
            'plan' => $plan,
            'businesses' => $stmt->fetchAll(),
        ]);
    }

    public function verifyEmail(Request $request): Response
    {
        $token = (string) ($request->input('token') ?? $request->query('token') ?? '');
        if ($token === '') {
            return Response::error('Verification token is required.', 422, 'validation_error');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email_verification_token = :token LIMIT 1');
        $stmt->execute(['token' => $token]);
        $user = $stmt->fetch();

        if (!$user) {
            return Response::error('Invalid verification token.', 400, 'invalid_token');
        }

        $pdo->prepare('UPDATE users SET email_verified_at = :now, email_verification_token = NULL WHERE id = :id')
            ->execute(['now' => date('Y-m-d H:i:s'), 'id' => $user['id']]);

        return Response::success(null, 'Email verified successfully.');
    }

    public function forgotPassword(Request $request): Response
    {
        $email = strtolower(trim((string) ($request->input('email') ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::error('Valid email is required.', 422, 'validation_error');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        $resetToken = null;
        if ($user) {
            $resetToken = AuthService::generateToken(24);
            $expires = date('Y-m-d H:i:s', time() + 3600);
            $pdo->prepare('UPDATE users SET password_reset_token = :token, password_reset_expires_at = :exp WHERE id = :id')
                ->execute(['token' => $resetToken, 'exp' => $expires, 'id' => $user['id']]);
            AuditService::log('auth.forgot_password', (int) $user['id'], null, 'user', (string) $user['id'], [], $request->ip(), $request->userAgent());
        }

        return Response::success([
            'reset_token_preview' => $resetToken,
        ], 'If an account exists for that email, a password reset token has been generated.');
    }

    public function resetPassword(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'token' => 'required',
            'password' => 'required|min:8|max:128',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, password_reset_expires_at FROM users WHERE password_reset_token = :token LIMIT 1');
        $stmt->execute(['token' => (string) $data['token']]);
        $user = $stmt->fetch();

        if (!$user || strtotime((string) $user['password_reset_expires_at']) < time()) {
            return Response::error('Invalid or expired password reset token.', 400, 'invalid_token');
        }

        $pdo->prepare('UPDATE users SET password_hash = :hash, password_reset_token = NULL, password_reset_expires_at = NULL WHERE id = :id')
            ->execute([
                'hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
                'id' => $user['id'],
            ]);

        // Revoke existing tokens on password reset
        $pdo->prepare('UPDATE auth_tokens SET revoked_at = :now WHERE user_id = :uid AND revoked_at IS NULL')
            ->execute(['now' => date('Y-m-d H:i:s'), 'uid' => $user['id']]);

        AuditService::log('auth.reset_password', (int) $user['id'], null, 'user', (string) $user['id'], [], $request->ip(), $request->userAgent());
        return Response::success(null, 'Password has been reset successfully.');
    }
}
