-- Migration 004: GST Optional Business Settings, Atomic Invoice Sequences & Safe Ad Controls

ALTER TABLE businesses ADD COLUMN gst_registered TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE businesses ADD COLUMN starting_invoice_number INT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE businesses ADD COLUMN financial_year_label VARCHAR(20) NULL;

-- Update default invoice prefix to BM for new businesses
-- (Existing businesses keep their configured prefix)

CREATE TABLE IF NOT EXISTS ad_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ads_enabled TINYINT(1) NOT NULL DEFAULT 1,
    android_app_id VARCHAR(120) NOT NULL DEFAULT 'ca-app-pub-3940256099942544~3347511713',
    android_banner_dashboard VARCHAR(120) NOT NULL DEFAULT 'ca-app-pub-3940256099942544/6300978111',
    android_banner_items VARCHAR(120) NOT NULL DEFAULT 'ca-app-pub-3940256099942544/6300978111',
    android_banner_customers VARCHAR(120) NOT NULL DEFAULT 'ca-app-pub-3940256099942544/6300978111',
    android_banner_reports VARCHAR(120) NOT NULL DEFAULT 'ca-app-pub-3940256099942544/6300978111',
    placement_dashboard TINYINT(1) NOT NULL DEFAULT 1,
    placement_items TINYINT(1) NOT NULL DEFAULT 1,
    placement_customers TINYINT(1) NOT NULL DEFAULT 1,
    placement_reports TINYINT(1) NOT NULL DEFAULT 1,
    adsense_enabled TINYINT(1) NOT NULL DEFAULT 0,
    adsense_client_id VARCHAR(120) NULL,
    consent_required TINYINT(1) NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ad_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform ENUM('android', 'web') NOT NULL,
    placement VARCHAR(50) NOT NULL,
    event_type ENUM('impression', 'click', 'failed') NOT NULL,
    event_date DATE NOT NULL,
    event_count INT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_ad_metric_day (platform, placement, event_type, event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
