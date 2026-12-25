<?php

declare(strict_types=1);

namespace BillMaster\Core;

use BillMaster\Controllers\AdController;
use BillMaster\Controllers\AdminController;
use BillMaster\Controllers\AuthController;
use BillMaster\Controllers\BusinessController;
use BillMaster\Controllers\CustomerController;
use BillMaster\Controllers\ExpenseController;
use BillMaster\Controllers\InvoiceController;
use BillMaster\Controllers\PaymentController;
use BillMaster\Controllers\ProductController;
use BillMaster\Controllers\PurchaseController;
use BillMaster\Controllers\ReportController;
use BillMaster\Controllers\SubscriptionController;
use BillMaster\Middleware\AuthMiddleware;
use BillMaster\Middleware\RateLimitMiddleware;
use BillMaster\Middleware\SuperAdminMiddleware;
use BillMaster\Middleware\TenantMiddleware;

final class App
{
    public static function buildRouter(): Router
    {
        $router = new Router();

        $rateLimit = fn (Request $req): ?Response => RateLimitMiddleware::check($req);
        $auth = fn (Request $req): ?Response => AuthMiddleware::requireAuth($req);

        // Health
        $router->get('/api/v1/health', fn (): Response => Response::success([
            'app' => 'BILL MASTER',
            'tagline' => 'Smart Billing. Simple Business.',
            'status' => 'healthy',
            'timestamp' => gmdate('c'),
        ]));

        // Auth endpoints
        $authCtrl = new AuthController();
        $router->post('/api/v1/auth/register', [$authCtrl, 'register'], [$rateLimit]);
        $router->post('/api/v1/auth/login', [$authCtrl, 'login'], [$rateLimit]);
        $router->post('/api/v1/auth/refresh', [$authCtrl, 'refresh'], [$rateLimit]);
        $router->post('/api/v1/auth/verify-email', [$authCtrl, 'verifyEmail'], [$rateLimit]);
        $router->get('/api/v1/auth/verify-email', [$authCtrl, 'verifyEmail'], [$rateLimit]);
        $router->post('/api/v1/auth/forgot-password', [$authCtrl, 'forgotPassword'], [$rateLimit]);
        $router->post('/api/v1/auth/reset-password', [$authCtrl, 'resetPassword'], [$rateLimit]);
        $router->post('/api/v1/auth/logout', [$authCtrl, 'logout'], [$rateLimit, $auth]);
        $router->get('/api/v1/auth/me', [$authCtrl, 'me'], [$rateLimit, $auth]);

        // Businesses (multi-business & tenant isolation)
        $bizCtrl = new BusinessController();
        $router->get('/api/v1/businesses', [$bizCtrl, 'index'], [$rateLimit, $auth]);
        $router->post('/api/v1/businesses', [$bizCtrl, 'store'], [$rateLimit, $auth]);
        $router->get('/api/v1/businesses/{businessId}', [$bizCtrl, 'show'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('business.read')]);
        $router->put('/api/v1/businesses/{businessId}', [$bizCtrl, 'update'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('business.update')]);
        $router->post('/api/v1/businesses/{businessId}/logo', [$bizCtrl, 'uploadLogo'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('business.update')]);
        $router->get('/api/v1/businesses/{businessId}/members', [$bizCtrl, 'listMembers'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('business.members.manage')]);
        $router->post('/api/v1/businesses/{businessId}/members', [$bizCtrl, 'addMember'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('business.members.manage')]);

        // Products & Inventory
        $prodCtrl = new ProductController();
        $router->get('/api/v1/products', [$prodCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.read')]);
        $router->post('/api/v1/products', [$prodCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.create')]);
        $router->put('/api/v1/products/{id}', [$prodCtrl, 'update'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.update')]);
        $router->delete('/api/v1/products/{id}', [$prodCtrl, 'destroy'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.delete')]);
        $router->post('/api/v1/products/{id}/stock-adjust', [$prodCtrl, 'adjustStock'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.update')]);
        $router->get('/api/v1/products/{id}/stock-history', [$prodCtrl, 'stockHistory'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.read')]);
        $router->get('/api/v1/stock-history', [$prodCtrl, 'stockHistory'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.read')]);
        $router->get('/api/v1/product-categories', [$prodCtrl, 'categories'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.read')]);
        $router->post('/api/v1/product-categories', [$prodCtrl, 'storeCategory'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('products.create')]);

        // Customers
        $custCtrl = new CustomerController();
        $router->get('/api/v1/customers', [$custCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.read')]);
        $router->post('/api/v1/customers', [$custCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.create')]);
        $router->post('/api/v1/customers/import', [$custCtrl, 'importContacts'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.create')]);
        $router->post('/api/v1/customers/walk-in', [$custCtrl, 'walkIn'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.create')]);
        $router->get('/api/v1/customers/{id}', [$custCtrl, 'show'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.read')]);
        $router->put('/api/v1/customers/{id}', [$custCtrl, 'update'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.update')]);
        $router->delete('/api/v1/customers/{id}', [$custCtrl, 'destroy'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.delete')]);
        $router->get('/api/v1/customers/{id}/ledger', [$custCtrl, 'ledger'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('customers.read')]);

        // Invoices & Billing
        $invCtrl = new InvoiceController();
        $router->get('/api/v1/invoices', [$invCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('invoices.read')]);
        $router->post('/api/v1/invoices', [$invCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('invoices.create')]);
        $router->get('/api/v1/invoices/{id}', [$invCtrl, 'show'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('invoices.read')]);
        $router->get('/api/v1/invoices/{id}/pdf', [$invCtrl, 'pdf'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('invoices.pdf')]);
        $router->get('/api/v1/invoices/{id}/print', [$invCtrl, 'printView'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('invoices.pdf')]);

        // Suppliers & Purchases
        $purCtrl = new PurchaseController();
        $router->get('/api/v1/suppliers', [$purCtrl, 'suppliers'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('purchases.read')]);
        $router->post('/api/v1/suppliers', [$purCtrl, 'storeSupplier'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('purchases.create')]);
        $router->get('/api/v1/suppliers/{id}/ledger', [$purCtrl, 'supplierLedger'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('purchases.read')]);
        $router->get('/api/v1/purchases', [$purCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('purchases.read')]);
        $router->post('/api/v1/purchases', [$purCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('purchases.create')]);

        // Expenses
        $expCtrl = new ExpenseController();
        $router->get('/api/v1/expense-categories', [$expCtrl, 'categories'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.read')]);
        $router->post('/api/v1/expense-categories', [$expCtrl, 'storeCategory'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.create')]);
        $router->get('/api/v1/expenses', [$expCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.read')]);
        $router->post('/api/v1/expenses', [$expCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.create')]);
        $router->delete('/api/v1/expenses/{id}', [$expCtrl, 'destroy'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.delete')]);
        $router->get('/api/v1/expenses/monthly-summary', [$expCtrl, 'monthlySummary'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('expenses.read')]);

        // Payments
        $payCtrl = new PaymentController();
        $router->get('/api/v1/payments', [$payCtrl, 'index'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('payments.read')]);
        $router->post('/api/v1/payments', [$payCtrl, 'store'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('payments.create')]);
        $router->get('/api/v1/payments/{id}/receipt', [$payCtrl, 'receipt'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('payments.read')]);

        // Dashboard & Accounting Reports
        $repCtrl = new ReportController();
        $router->get('/api/v1/reports/dashboard', [$repCtrl, 'dashboard'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('dashboard.read')]);
        $router->get('/api/v1/reports/sales', [$repCtrl, 'sales'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/purchases', [$repCtrl, 'purchases'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/profit-loss', [$repCtrl, 'profitAndLoss'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/gst-summary', [$repCtrl, 'gstSummary'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/outstanding', [$repCtrl, 'outstandingPayments'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/stock', [$repCtrl, 'stockReport'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);
        $router->get('/api/v1/reports/payment-collection', [$repCtrl, 'paymentCollection'], [$rateLimit, $auth, TenantMiddleware::requireBusiness('reports.read')]);

        // Subscriptions
        $subCtrl = new SubscriptionController();
        $router->get('/api/v1/subscriptions/plans', fn (): Response => $subCtrl->plans(), [$rateLimit]);
        $router->get('/api/v1/subscriptions/current', [$subCtrl, 'current'], [$rateLimit, $auth]);
        $router->post('/api/v1/subscriptions/upgrade', [$subCtrl, 'requestUpgrade'], [$rateLimit, $auth]);

        // Super Admin
        $adminCtrl = new AdminController();
        $superAdmin = fn (Request $req): ?Response => SuperAdminMiddleware::requireSuperAdmin($req);
        $router->get('/api/v1/admin/stats', fn (): Response => $adminCtrl->stats(), [$rateLimit, $auth, $superAdmin]);
        $router->get('/api/v1/admin/users', [$adminCtrl, 'users'], [$rateLimit, $auth, $superAdmin]);
        $router->patch('/api/v1/admin/users/{id}/suspend', [$adminCtrl, 'toggleSuspendUser'], [$rateLimit, $auth, $superAdmin]);
        $router->get('/api/v1/admin/businesses', [$adminCtrl, 'businesses'], [$rateLimit, $auth, $superAdmin]);
        $router->patch('/api/v1/admin/businesses/{id}/status', [$adminCtrl, 'toggleBusinessActive'], [$rateLimit, $auth, $superAdmin]);
        $router->get('/api/v1/admin/subscriptions', [$adminCtrl, 'subscriptions'], [$rateLimit, $auth, $superAdmin]);
        $router->post('/api/v1/admin/subscriptions/{id}/verify', [$adminCtrl, 'verifySubscription'], [$rateLimit, $auth, $superAdmin]);
        $router->put('/api/v1/admin/plans/{id}', [$adminCtrl, 'updatePlan'], [$rateLimit, $auth, $superAdmin]);
        $router->get('/api/v1/admin/settings', fn (): Response => $adminCtrl->getSettings(), [$rateLimit, $auth, $superAdmin]);
        $router->put('/api/v1/admin/settings', [$adminCtrl, 'updateSettings'], [$rateLimit, $auth, $superAdmin]);
        $router->get('/api/v1/admin/audit-logs', fn (): Response => $adminCtrl->auditLogs(), [$rateLimit, $auth, $superAdmin]);

        // Safe Advertisement Config & Admin Controls
        $adCtrl = new AdController();
        $router->get('/api/v1/ads/config', fn (): Response => $adCtrl->config(), [$rateLimit]);
        $router->post('/api/v1/ads/event', [$adCtrl, 'recordEvent'], [$rateLimit]);
        $router->get('/api/v1/admin/ads', fn (): Response => $adCtrl->adminGet(), [$rateLimit, $auth, $superAdmin]);
        $router->put('/api/v1/admin/ads', [$adCtrl, 'adminUpdate'], [$rateLimit, $auth, $superAdmin]);

        return $router;
    }
}
