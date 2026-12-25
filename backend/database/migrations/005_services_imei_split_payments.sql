-- Migration 005: Services (no stock deduction), IMEI/Serial numbers, and Duplicate Payment Prevention

ALTER TABLE products ADD COLUMN item_type ENUM('product', 'service') NOT NULL DEFAULT 'product';
ALTER TABLE products ADD COLUMN imei_serial VARCHAR(120) NULL;

ALTER TABLE invoice_items ADD COLUMN imei_serial VARCHAR(120) NULL;

ALTER TABLE payments ADD COLUMN idempotency_key VARCHAR(100) NULL;
