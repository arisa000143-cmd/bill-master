<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Validation\Validator;

final class AdController
{
    public function config(): Response
    {
        $pdo = Database::connection();
        $row = $pdo->query('SELECT * FROM ad_settings ORDER BY id ASC LIMIT 1')->fetch();
        if (!$row) {
            return Response::success([
                'ads_enabled' => false,
                'placements' => ['dashboard' => false, 'items' => false, 'customers' => false, 'reports' => false],
            ]);
        }

        $enabled = (int) $row['ads_enabled'] === 1;
        return Response::success([
            'ads_enabled' => $enabled,
            'android_app_id' => $row['android_app_id'],
            'banner_units' => [
                'dashboard' => ($enabled && (int) $row['placement_dashboard'] === 1) ? $row['android_banner_dashboard'] : null,
                'items' => ($enabled && (int) $row['placement_items'] === 1) ? $row['android_banner_items'] : null,
                'customers' => ($enabled && (int) $row['placement_customers'] === 1) ? $row['android_banner_customers'] : null,
                'reports' => ($enabled && (int) $row['placement_reports'] === 1) ? $row['android_banner_reports'] : null,
            ],
            'placements' => [
                'dashboard' => $enabled && (int) $row['placement_dashboard'] === 1,
                'items' => $enabled && (int) $row['placement_items'] === 1,
                'customers' => $enabled && (int) $row['placement_customers'] === 1,
                'reports' => $enabled && (int) $row['placement_reports'] === 1,
            ],
            'adsense_enabled' => (int) $row['adsense_enabled'] === 1,
            'adsense_client_id' => $row['adsense_client_id'],
            'consent_required' => (int) $row['consent_required'] === 1,
        ]);
    }

    public function recordEvent(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'platform' => 'required|in:android,web',
            'placement' => 'required|in:dashboard,items,customers,reports,public_web',
            'event_type' => 'required|in:impression,click,failed',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $pdo = Database::connection();
        $today = date('Y-m-d');
        $stmt = $pdo->prepare('SELECT id FROM ad_metrics WHERE platform = :p AND placement = :pl AND event_type = :et AND event_date = :d LIMIT 1');
        $stmt->execute([
            'p' => $data['platform'],
            'pl' => $data['placement'],
            'et' => $data['event_type'],
            'd' => $today,
        ]);
        $existing = $stmt->fetch();
        if ($existing) {
            $pdo->prepare('UPDATE ad_metrics SET event_count = event_count + 1 WHERE id = :id')->execute(['id' => $existing['id']]);
        } else {
            $pdo->prepare('INSERT INTO ad_metrics (platform, placement, event_type, event_date, event_count) VALUES (:p, :pl, :et, :d, 1)')
                ->execute([
                    'p' => $data['platform'],
                    'pl' => $data['placement'],
                    'et' => $data['event_type'],
                    'd' => $today,
                ]);
        }

        return Response::success(null, 'Ad metric recorded.');
    }

    public function adminGet(): Response
    {
        $pdo = Database::connection();
        $settings = $pdo->query('SELECT * FROM ad_settings ORDER BY id ASC LIMIT 1')->fetch();
        $metrics = $pdo->query('SELECT platform, placement, event_type, SUM(event_count) AS total FROM ad_metrics GROUP BY platform, placement, event_type')->fetchAll();
        return Response::success([
            'settings' => $settings,
            'metrics' => $metrics,
        ]);
    }

    public function adminUpdate(Request $request): Response
    {
        $data = $request->all();
        $pdo = Database::connection();
        $row = $pdo->query('SELECT * FROM ad_settings ORDER BY id ASC LIMIT 1')->fetch();
        if (!$row) {
            return Response::error('Ad settings row missing.', 500, 'missing_ad_settings');
        }

        $pdo->prepare('
            UPDATE ad_settings
            SET ads_enabled = :enabled,
                android_app_id = :app_id,
                android_banner_dashboard = :bd,
                android_banner_items = :bi,
                android_banner_customers = :bc,
                android_banner_reports = :br,
                placement_dashboard = :pd,
                placement_items = :pi,
                placement_customers = :pc,
                placement_reports = :pr,
                adsense_enabled = :ae,
                adsense_client_id = :ac,
                consent_required = :cr,
                updated_by = :uid
            WHERE id = :id
        ')->execute([
            'enabled' => array_key_exists('ads_enabled', $data) ? ((bool) $data['ads_enabled'] ? 1 : 0) : $row['ads_enabled'],
            'app_id' => isset($data['android_app_id']) ? Validator::sanitizeString((string) $data['android_app_id']) : $row['android_app_id'],
            'bd' => isset($data['android_banner_dashboard']) ? Validator::sanitizeString((string) $data['android_banner_dashboard']) : $row['android_banner_dashboard'],
            'bi' => isset($data['android_banner_items']) ? Validator::sanitizeString((string) $data['android_banner_items']) : $row['android_banner_items'],
            'bc' => isset($data['android_banner_customers']) ? Validator::sanitizeString((string) $data['android_banner_customers']) : $row['android_banner_customers'],
            'br' => isset($data['android_banner_reports']) ? Validator::sanitizeString((string) $data['android_banner_reports']) : $row['android_banner_reports'],
            'pd' => array_key_exists('placement_dashboard', $data) ? ((bool) $data['placement_dashboard'] ? 1 : 0) : $row['placement_dashboard'],
            'pi' => array_key_exists('placement_items', $data) ? ((bool) $data['placement_items'] ? 1 : 0) : $row['placement_items'],
            'pc' => array_key_exists('placement_customers', $data) ? ((bool) $data['placement_customers'] ? 1 : 0) : $row['placement_customers'],
            'pr' => array_key_exists('placement_reports', $data) ? ((bool) $data['placement_reports'] ? 1 : 0) : $row['placement_reports'],
            'ae' => array_key_exists('adsense_enabled', $data) ? ((bool) $data['adsense_enabled'] ? 1 : 0) : $row['adsense_enabled'],
            'ac' => array_key_exists('adsense_client_id', $data) ? Validator::sanitizeString((string) $data['adsense_client_id']) : $row['adsense_client_id'],
            'cr' => array_key_exists('consent_required', $data) ? ((bool) $data['consent_required'] ? 1 : 0) : $row['consent_required'],
            'uid' => $request->user['id'],
            'id' => $row['id'],
        ]);

        AuditService::log('admin.ads.update', $request->user['id'], null, 'ad_settings', (string) $row['id'], [], $request->ip(), $request->userAgent());
        return $this->adminGet();
    }
}
