<?php

declare(strict_types=1);

return [
    'name' => 'BILL MASTER',
    'tagline' => 'Smart Billing. Simple Business.',
    'version' => '1.0.0',
    'upload_max_bytes' => 2 * 1024 * 1024,
    'allowed_logo_mimes' => ['image/png', 'image/jpeg', 'image/webp'],
    'roles' => ['owner', 'manager', 'accountant', 'sales_staff'],
    'role_permissions' => [
        'owner' => ['*'],
        'manager' => [
            'business.read', 'business.update', 'business.members.manage',
            'customers.*', 'products.*', 'invoices.*', 'purchases.*',
            'expenses.*', 'payments.*', 'reports.*', 'dashboard.read',
        ],
        'accountant' => [
            'business.read',
            'customers.read', 'products.read',
            'invoices.read', 'invoices.create', 'invoices.update', 'invoices.pdf',
            'purchases.read', 'purchases.create',
            'expenses.*', 'payments.*', 'reports.*', 'dashboard.read',
        ],
        'sales_staff' => [
            'business.read',
            'customers.read', 'customers.create', 'customers.update',
            'products.read',
            'invoices.read', 'invoices.create', 'invoices.pdf',
            'payments.create', 'payments.read',
            'dashboard.read',
        ],
    ],
];
