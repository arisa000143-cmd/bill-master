<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use BillMaster\Core\Database;
use BillMaster\Core\Env;

Env::load();
$pdo = Database::connection();

// Seed default subscription plans (prices configurable by Super Admin, not hardcoded in business logic)
$plans = [
    [
        'slug' => 'free',
        'name' => 'Free',
        'description' => 'Starter plan for solo proprietors getting started with digital billing.',
        'price_monthly' => 0.00,
        'price_yearly' => 0.00,
        'max_businesses' => 1,
        'max_users_per_business' => 1,
        'max_invoices_per_month' => 50,
        'max_products' => 100,
        'features_json' => json_encode(['gst_invoicing', 'pdf_export', 'basic_reports']),
        'sort_order' => 1,
    ],
    [
        'slug' => 'basic',
        'name' => 'Basic',
        'description' => 'Essential billing and inventory management for growing small businesses.',
        'price_monthly' => 299.00,
        'price_yearly' => 2999.00,
        'max_businesses' => 2,
        'max_users_per_business' => 3,
        'max_invoices_per_month' => 500,
        'max_products' => 1000,
        'features_json' => json_encode(['gst_invoicing', 'pdf_export', 'thermal_print', 'inventory', 'expenses', 'gst_reports']),
        'sort_order' => 2,
    ],
    [
        'slug' => 'pro',
        'name' => 'Pro',
        'description' => 'Multi-user, multi-business billing with full accounting and purchase workflows.',
        'price_monthly' => 699.00,
        'price_yearly' => 6999.00,
        'max_businesses' => 5,
        'max_users_per_business' => 10,
        'max_invoices_per_month' => 5000,
        'max_products' => 10000,
        'features_json' => json_encode(['gst_invoicing', 'pdf_export', 'thermal_print', 'inventory', 'expenses', 'purchases', 'gst_reports', 'pnl_reports', 'android_sync']),
        'sort_order' => 3,
    ],
    [
        'slug' => 'premium',
        'name' => 'Premium',
        'description' => 'Unlimited scale for enterprises managing multiple branches and teams.',
        'price_monthly' => 1499.00,
        'price_yearly' => 14999.00,
        'max_businesses' => 25,
        'max_users_per_business' => 50,
        'max_invoices_per_month' => 100000,
        'max_products' => 100000,
        'features_json' => json_encode(['gst_invoicing', 'pdf_export', 'thermal_print', 'inventory', 'expenses', 'purchases', 'gst_reports', 'pnl_reports', 'android_sync', 'priority_support', 'audit_logs']),
        'sort_order' => 4,
    ],
];

$stmt = $pdo->prepare('SELECT id FROM subscription_plans WHERE slug = :slug');
$insertPlan = $pdo->prepare('
    INSERT INTO subscription_plans
    (slug, name, description, price_monthly, price_yearly, currency, max_businesses, max_users_per_business, max_invoices_per_month, max_products, features_json, is_active, sort_order)
    VALUES
    (:slug, :name, :description, :price_monthly, :price_yearly, :currency, :max_businesses, :max_users_per_business, :max_invoices_per_month, :max_products, :features_json, 1, :sort_order)
');

foreach ($plans as $plan) {
    $stmt->execute(['slug' => $plan['slug']]);
    if (!$stmt->fetch()) {
        $insertPlan->execute([
            'slug' => $plan['slug'],
            'name' => $plan['name'],
            'description' => $plan['description'],
            'price_monthly' => $plan['price_monthly'],
            'price_yearly' => $plan['price_yearly'],
            'currency' => 'INR',
            'max_businesses' => $plan['max_businesses'],
            'max_users_per_business' => $plan['max_users_per_business'],
            'max_invoices_per_month' => $plan['max_invoices_per_month'],
            'max_products' => $plan['max_products'],
            'features_json' => $plan['features_json'],
            'sort_order' => $plan['sort_order'],
        ]);
    }
}

// Seed default system settings
$defaultSettings = [
    'app_name' => 'BILL MASTER',
    'app_tagline' => 'Smart Billing. Simple Business.',
    'default_currency' => 'INR',
    'require_email_verification' => '0',
    'allow_registration' => '1',
    'manual_payment_instructions' => 'Pay via UPI/Bank Transfer and submit your UTR/Transaction Reference for Super Admin verification.',
];

$checkSetting = $pdo->prepare('SELECT setting_key FROM system_settings WHERE setting_key = :k');
$insertSetting = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, :v)');
foreach ($defaultSettings as $k => $v) {
    $checkSetting->execute(['k' => $k]);
    if (!$checkSetting->fetch()) {
        $insertSetting->execute(['k' => $k, 'v' => $v]);
    }
}

// Seed initial Super Admin if none exists (credentials via env or default dev-only bootstrap)
$adminEmail = Env::get('SEED_ADMIN_EMAIL', 'superadmin@billmaster.local');
$adminPassword = Env::get('SEED_ADMIN_PASSWORD', 'Admin@123456');

$checkAdmin = $pdo->prepare('SELECT id FROM users WHERE email = :email');
$checkAdmin->execute(['email' => $adminEmail]);
if (!$checkAdmin->fetch()) {
    $insertAdmin = $pdo->prepare('
        INSERT INTO users (name, email, password_hash, system_role, is_active, is_suspended, email_verified_at)
        VALUES (:name, :email, :password_hash, :system_role, 1, 0, CURRENT_TIMESTAMP)
    ');
    $insertAdmin->execute([
        'name' => 'Super Admin',
        'email' => $adminEmail,
        'password_hash' => password_hash($adminPassword, PASSWORD_BCRYPT),
        'system_role' => 'super_admin',
    ]);
}

// Seed default safe Ad Settings (official Google test IDs)
$hasAdSettings = (int) $pdo->query('SELECT COUNT(*) FROM ad_settings')->fetchColumn();
if ($hasAdSettings === 0) {
    $pdo->exec("
        INSERT INTO ad_settings (ads_enabled, placement_dashboard, placement_items, placement_customers, placement_reports, adsense_enabled, consent_required)
        VALUES (1, 1, 1, 1, 1, 0, 1)
    ");
}

echo "Seed completed successfully.\n";
