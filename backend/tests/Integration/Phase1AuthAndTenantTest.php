<?php

declare(strict_types=1);

namespace BillMaster\Tests\Integration;

use BillMaster\Core\App;
use BillMaster\Core\Database;
use BillMaster\Core\Migrator;
use BillMaster\Core\Request;
use BillMaster\Core\Router;
use PDO;
use PHPUnit\Framework\TestCase;

final class Phase1AuthAndTenantTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        Database::reset();
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        Database::setConnection($pdo, 'sqlite');

        Migrator::run($pdo, 'sqlite', dirname(__DIR__, 2) . '/database/migrations');
        require dirname(__DIR__, 2) . '/database/seed.php';

        $this->router = App::buildRouter();
    }

    private function callApi(string $method, string $path, array $body = [], array $headers = []): array
    {
        $req = new Request($method, $path, [], $headers, $body);
        $res = $this->router->dispatch($req);
        return ['status' => $res->status(), 'body' => $res->body()];
    }

    public function testRegisterLoginVerifyResetAndLogout(): void
    {
        // Register
        $reg = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Aarav Sharma',
            'email' => 'aarav@example.com',
            'password' => 'StrongPass@123',
            'phone' => '9876543210',
        ]);
        $this->assertSame(201, $reg['status']);
        $this->assertTrue($reg['body']['success']);
        $token = $reg['body']['data']['tokens']['access_token'];
        $verifyToken = $reg['body']['data']['verification_token_preview'];

        // Verify email
        $ver = $this->callApi('POST', '/api/v1/auth/verify-email', ['token' => $verifyToken]);
        $this->assertSame(200, $ver['status']);

        // Me
        $me = $this->callApi('GET', '/api/v1/auth/me', [], ['authorization' => 'Bearer ' . $token]);
        $this->assertSame(200, $me['status']);
        $this->assertSame('aarav@example.com', $me['body']['data']['user']['email']);

        // Forgot & Reset password
        $forgot = $this->callApi('POST', '/api/v1/auth/forgot-password', ['email' => 'aarav@example.com']);
        $this->assertSame(200, $forgot['status']);
        $resetToken = $forgot['body']['data']['reset_token_preview'];

        $reset = $this->callApi('POST', '/api/v1/auth/reset-password', [
            'token' => $resetToken,
            'password' => 'NewStrongPass@456',
        ]);
        $this->assertSame(200, $reset['status']);

        // Old token should be revoked after password reset
        $meAfter = $this->callApi('GET', '/api/v1/auth/me', [], ['authorization' => 'Bearer ' . $token]);
        $this->assertSame(401, $meAfter['status']);

        // Login with new password
        $login = $this->callApi('POST', '/api/v1/auth/login', [
            'email' => 'aarav@example.com',
            'password' => 'NewStrongPass@456',
        ]);
        $this->assertSame(200, $login['status']);
        $newToken = $login['body']['data']['tokens']['access_token'];

        // Logout
        $logout = $this->callApi('POST', '/api/v1/auth/logout', [], ['authorization' => 'Bearer ' . $newToken]);
        $this->assertSame(200, $logout['status']);
    }

    public function testStrictTenantIsolationBetweenUsers(): void
    {
        $u1 = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Owner One',
            'email' => 'owner1@example.com',
            'password' => 'Password@123',
        ]);
        $t1 = $u1['body']['data']['tokens']['access_token'];

        $u2 = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Owner Two',
            'email' => 'owner2@example.com',
            'password' => 'Password@123',
        ]);
        $t2 = $u2['body']['data']['tokens']['access_token'];

        // Owner 1 creates a business
        $b1 = $this->callApi('POST', '/api/v1/businesses', [
            'name' => 'Sharma Traders',
            'gstin' => '27AAPFU0939F1ZV',
            'state' => 'Maharashtra',
        ], ['authorization' => 'Bearer ' . $t1]);
        $this->assertSame(201, $b1['status']);
        $b1Id = (string) $b1['body']['data']['id'];

        // Owner 1 can access Business 1
        $ok = $this->callApi('GET', "/api/v1/businesses/{$b1Id}", [], [
            'authorization' => 'Bearer ' . $t1,
            'x-business-id' => $b1Id,
        ]);
        $this->assertSame(200, $ok['status']);

        // Owner 2 MUST NOT access Business 1
        $denied = $this->callApi('GET', "/api/v1/businesses/{$b1Id}", [], [
            'authorization' => 'Bearer ' . $t2,
            'x-business-id' => $b1Id,
        ]);
        $this->assertSame(403, $denied['status']);
        $this->assertSame('forbidden_tenant', $denied['body']['error']['code']);
    }
}
