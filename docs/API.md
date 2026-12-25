# BILL MASTER — REST API v1 Documentation

Base URL: `/api/v1`

All JSON responses follow a consistent envelope:
```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

## Headers
- `Authorization: Bearer <access_token>` (required for all authenticated endpoints)
- `X-Business-Id: <business_id>` (required for all business-scoped endpoints; enforced on backend)

## Endpoints

### Authentication (`/api/v1/auth/`)
- `POST /auth/register` — Register new user, assign Free plan, issue Bearer tokens
- `POST /auth/login` — Authenticate and issue access/refresh tokens
- `POST /auth/logout` — Revoke current access token
- `POST /auth/refresh` — Rotate refresh token
- `GET /auth/me` — Current user, effective plan, and accessible businesses
- `POST /auth/verify-email` — Verify email with token
- `POST /auth/forgot-password` — Generate password reset token
- `POST /auth/reset-password` — Reset password and revoke existing sessions

### Multi-Business (`/api/v1/businesses/`)
- `GET /businesses` — List businesses accessible to current user
- `POST /businesses` — Create business (enforces plan `max_businesses`)
- `GET /businesses/{businessId}` — Get business details
- `PUT /businesses/{businessId}` — Update business settings
- `POST /businesses/{businessId}/logo` — Upload business logo (PNG/JPEG/WebP, max 2MB)
- `GET /businesses/{businessId}/members` — List business team members
- `POST /businesses/{businessId}/members` — Invite/assign member role (`manager`, `accountant`, `sales_staff`)

### Products & Inventory
- `GET /products` — Paginated product list (`?search=`, `?low_stock=1`)
- `POST /products` — Create product (enforces plan `max_products`)
- `PUT /products/{id}` — Update product
- `DELETE /products/{id}` — Soft-delete product
- `POST /products/{id}/stock-adjust` — Adjust stock (`adjustment_in` | `adjustment_out`)
- `GET /products/{id}/stock-history` — Stock movement history
- `GET /product-categories` / `POST /product-categories`

### Customers (`/api/v1/customers/`)
- `GET /customers` — Paginated customers with total sales & outstanding balance
- `POST /customers` — Create customer
- `GET /customers/{id}` / `PUT /customers/{id}` / `DELETE /customers/{id}`
- `GET /customers/{id}/ledger` — Customer ledger, summary, and invoices

### Billing & Invoices (`/api/v1/invoices/`)
- `GET /invoices` — Paginated invoices (`?invoice_type=`, `?payment_status=`, `?search=`)
- `POST /invoices` — Transactional invoice creation (`gst_invoice`, `non_gst_invoice`, `estimate`, `proforma`, `sales_invoice`, `sales_return`, `credit_note`, `debit_note`) with automatic numbering, CGST/SGST/IGST calculation, and stock updates
- `GET /invoices/{id}` — Invoice with line items and customer
- `GET /invoices/{id}/pdf` — Download generated PDF (`application/pdf`)
- `GET /invoices/{id}/print?mode=a4|thermal` — Printable A4 or 80mm thermal HTML

### Purchases & Suppliers
- `GET /suppliers` / `POST /suppliers`
- `GET /suppliers/{id}/ledger` — Supplier ledger & payable summary
- `GET /purchases` / `POST /purchases` — Purchase invoice & return with transactional stock updates

### Expenses & Payments
- `GET /expense-categories` / `POST /expense-categories`
- `GET /expenses` / `POST /expenses` / `DELETE /expenses/{id}`
- `GET /expenses/monthly-summary`
- `GET /payments` / `POST /payments` — Record customer/supplier payment and update invoice/purchase balance

### Accounting Reports (`/api/v1/reports/`)
- `GET /reports/dashboard` — KPIs, charts, recent transactions
- `GET /reports/sales` — Daily/monthly/yearly sales with gross, tax, and net breakdown
- `GET /reports/purchases` — Purchase summary
- `GET /reports/profit-loss` — Gross sales, returns, tax collected, net sales, purchases, expenses, actual net profit
- `GET /reports/gst-summary` — Output CGST/SGST/IGST vs Input GST credit
- `GET /reports/outstanding` — Receivables & payables
- `GET /reports/stock` — Stock valuation report
- `GET /reports/payment-collection` — Collection grouped by payment method

### Subscriptions & Super Admin
- `GET /subscriptions/plans` — Active configurable plans
- `GET /subscriptions/current` — Current plan & usage
- `POST /subscriptions/upgrade` — Submit manual payment reference
- `GET /admin/stats` — Platform statistics
- `GET /admin/users` / `PATCH /admin/users/{id}/suspend`
- `GET /admin/businesses` / `PATCH /admin/businesses/{id}/status`
- `GET /admin/subscriptions` / `POST /admin/subscriptions/{id}/verify`
- `PUT /admin/plans/{id}` — Update plan prices and limits
- `GET /admin/settings` / `PUT /admin/settings`
- `GET /admin/audit-logs`
