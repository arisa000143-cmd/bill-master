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

final class Phase4AdminAndSubscriptionsTest extends TestCase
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

    public function testSubscriptionUpgradeVerificationAndPlanLimits(): void
    {
        // Regular user registers (gets Free plan: max 1 business)
        $reg = $this->callApi('POST', '/api/v1/auth/register', [
            'name' => 'Rohan Mehta',
            'email' => 'rohan@example.com',
            'password' => 'StrongPass@123',
        ]);
        $userToken = $reg['body']['data']['tokens']['access_token'];

        // Regular user cannot access admin routes
        $deniedAdmin = $this->callApi('GET', '/api/v1/admin/stats', [], ['authorization' => 'Bearer ' . $userToken]);
        $this->assertSame(403, $deniedAdmin['status']);

        // Create 1st business (allowed on Free)
        $b1 = $this->callApi('POST', '/api/v1/businesses', ['name' => 'Biz 1'], ['authorization' => 'Bearer ' . $userToken]);
        $this->assertSame(201, $b1['status']);

        // 2nd business blocked on Free
        $b2 = $this->callApi('POST', '/api/v1/businesses', ['name' => 'Biz 2'], ['authorization' => 'Bearer ' . $userToken]);
        $this->assertSame(403, $b2['status']);
        $this->assertSame('plan_limit_reached', $b2['body']['error']['code']);

        // Fetch plans and request upgrade to Pro
        $plans = $this->callApi('GET', '/api/v1/subscriptions/plans');
        $proPlanId = null;
        foreach ($plans['body']['data'] as $p) {
            if ($p['slug'] === 'pro') {
                $proPlanId = (int) $p['id'];
            }
        }
        $this->assertNotNull($proPlanId);

        $upg = $this->callApi('POST', '/api/v1/subscriptions/upgrade', [
            'plan_id' => $proPlanId,
            'billing_cycle' => 'monthly',
            'payment_reference' => 'UTR9988776655',
            'payment_method' => 'upi',
        ], ['authorization' => 'Bearer ' . $userToken]);
        $this->assertSame(201, $upg['status']);
        $subId = (int) $upg['body']['data']['id'];

        // Super Admin logs in and verifies payment
        $adminLogin = $this->callApi('POST', '/api/v1/auth/login', [
            'email' => 'superadmin@billmaster.local',
            'password' => 'Admin@123456',
        ]);
        $adminToken = $adminLogin['body']['data']['tokens']['access_token'];

        $verify = $this->callApi('POST', "/api/v1/admin/subscriptions/{$subId}/verify", [
            'action' => 'approve',
        ], ['authorization' => 'Bearer ' . $adminToken]);
        $this->assertSame(200, $verify['status']);
        $this->assertSame('active', $verify['body']['data']['status']);

        // Now user can create 2nd business on Pro plan!
        $b2After = $this->callApi('POST', '/api/v1/businesses', ['name' => 'Biz 2'], ['authorization' => 'Bearer ' . $userToken]);
        $this->assertSame(201, $b2After['status']);

        // Super Admin updates plan price dynamically
        $updPlan = $this->callApi('PUT', "/api/v1/admin/plans/{$proPlanId}", [
            'price_monthly' => 799.00,
        ], ['authorization' => 'Bearer ' . $adminToken]);
        $this->assertSame(200, $updPlan['status']);
        $this->assertEquals(799.00, (float) $updPlan['body']['data']['price_monthly']);
    }
}
