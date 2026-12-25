<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Validation\Validator;

final class BusinessController
{
    public function index(Request $request): Response
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT b.*, bu.role AS my_role
            FROM businesses b
            INNER JOIN business_users bu ON bu.business_id = b.id
            WHERE bu.user_id = :user_id AND bu.is_active = 1
            ORDER BY b.id ASC
        ');
        $stmt->execute(['user_id' => $request->user['id']]);
        return Response::success($stmt->fetchAll(), 'Businesses fetched.');
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $gstRegistered = !empty($data['gst_registered']) && $data['gst_registered'] !== '0' && $data['gst_registered'] !== false;
        $rules = [
            'name' => 'required|min:2|max:190',
            'email' => 'email|max:190',
            'phone' => 'max:30',
            'state' => 'max:100',
            'business_type' => 'max:100',
            'invoice_prefix' => 'max:20',
            'starting_invoice_number' => 'integer',
            'financial_year_start_month' => 'integer',
        ];
        if ($gstRegistered && !empty($data['gstin'])) {
            $rules['gstin'] = 'gstin';
        }
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }
        if ($gstRegistered && empty($data['gstin'])) {
            return Response::error('GSTIN is required when GST Registered is YES.', 422, 'validation_error', ['gstin' => ['GSTIN is required for GST registered businesses.']]);
        }

        $userId = (int) $request->user['id'];
        $pdo = Database::connection();
        $startingNum = max(1, (int) ($data['starting_invoice_number'] ?? $data['next_invoice_number'] ?? 1));
        $prefix = strtoupper(Validator::sanitizeString((string) ($data['invoice_prefix'] ?? 'BM')) ?: 'BM');

        Database::beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO businesses
                (owner_id, name, address, phone, email, gst_registered, gstin, state, state_code, business_type, invoice_prefix, starting_invoice_number, next_invoice_number, invoice_terms, financial_year_start_month, financial_year_label, currency, is_active)
                VALUES
                (:owner_id, :name, :address, :phone, :email, :gst_reg, :gstin, :state, :state_code, :business_type, :invoice_prefix, :start_num, :next_num, :invoice_terms, :fy_month, :fy_label, :currency, 1)
            ');
            $stmt->execute([
                'owner_id' => $userId,
                'name' => Validator::sanitizeString((string) $data['name']),
                'address' => isset($data['address']) ? Validator::sanitizeString((string) $data['address']) : null,
                'phone' => isset($data['phone']) ? Validator::sanitizeString((string) $data['phone']) : null,
                'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : null,
                'gst_reg' => $gstRegistered ? 1 : 0,
                'gstin' => ($gstRegistered && !empty($data['gstin'])) ? strtoupper(trim((string) $data['gstin'])) : null,
                'state' => isset($data['state']) ? Validator::sanitizeString((string) $data['state']) : null,
                'state_code' => isset($data['state_code']) ? Validator::sanitizeString((string) $data['state_code']) : null,
                'business_type' => isset($data['business_type']) ? Validator::sanitizeString((string) $data['business_type']) : null,
                'invoice_prefix' => $prefix,
                'start_num' => $startingNum,
                'next_num' => $startingNum,
                'invoice_terms' => isset($data['invoice_terms']) ? Validator::sanitizeString((string) $data['invoice_terms']) : 'Thank you for your business.',
                'fy_month' => max(1, min(12, (int) ($data['financial_year_start_month'] ?? 4))),
                'fy_label' => isset($data['financial_year_label']) ? Validator::sanitizeString((string) $data['financial_year_label']) : null,
                'currency' => strtoupper(Validator::sanitizeString((string) ($data['currency'] ?? 'INR')) ?: 'INR'),
            ]);
            $businessId = (int) $pdo->lastInsertId();

            $pdo->prepare('
                INSERT INTO business_users (business_id, user_id, role, is_active, invited_by)
                VALUES (:business_id, :user_id, :role, 1, :invited_by)
            ')->execute([
                'business_id' => $businessId,
                'user_id' => $userId,
                'role' => 'owner',
                'invited_by' => $userId,
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('business.create', $userId, $businessId, 'business', (string) $businessId, ['name' => $data['name'], 'gst_registered' => $gstRegistered], $request->ip(), $request->userAgent());

        $biz = $pdo->prepare('SELECT * FROM businesses WHERE id = :id');
        $biz->execute(['id' => $businessId]);
        return Response::success($biz->fetch(), 'Business created successfully.', 201);
    }

    public function show(Request $request): Response
    {
        return Response::success($request->business, 'Business details.');
    }

    public function update(Request $request): Response
    {
        $data = $request->all();
        $biz = $request->business;
        $gstRegistered = array_key_exists('gst_registered', $data)
            ? (!empty($data['gst_registered']) && $data['gst_registered'] !== '0' && $data['gst_registered'] !== false)
            : ((int) ($biz['gst_registered'] ?? 0) === 1);

        $rules = [
            'name' => 'min:2|max:190',
            'email' => 'email|max:190',
            'phone' => 'max:30',
            'invoice_prefix' => 'max:20',
            'starting_invoice_number' => 'integer',
            'financial_year_start_month' => 'integer',
        ];
        if ($gstRegistered && !empty($data['gstin'])) {
            $rules['gstin'] = 'gstin';
        }
        $errors = Validator::validate($data, $rules);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $newGstin = array_key_exists('gstin', $data)
            ? (!empty($data['gstin']) ? strtoupper(trim((string) $data['gstin'])) : null)
            : $biz['gstin'];
        if (!$gstRegistered) {
            $newGstin = null;
        } elseif (empty($newGstin)) {
            return Response::error('GSTIN is required when GST Registered is YES.', 422, 'validation_error', ['gstin' => ['GSTIN is required.']]);
        }

        $nextNum = (int) $biz['next_invoice_number'];
        $startNum = (int) ($biz['starting_invoice_number'] ?? 1);
        if (isset($data['starting_invoice_number'])) {
            $requestedStart = max(1, (int) $data['starting_invoice_number']);
            $startNum = $requestedStart;
            if ($requestedStart > $nextNum) {
                $nextNum = $requestedStart;
            }
        }

        $pdo = Database::connection();
        $pdo->prepare('
            UPDATE businesses
            SET name = :name,
                address = :address,
                phone = :phone,
                email = :email,
                gst_registered = :gst_reg,
                gstin = :gstin,
                state = :state,
                state_code = :state_code,
                business_type = :business_type,
                invoice_prefix = :invoice_prefix,
                starting_invoice_number = :start_num,
                next_invoice_number = :next_num,
                invoice_terms = :invoice_terms,
                financial_year_start_month = :fy_month,
                financial_year_label = :fy_label,
                currency = :currency
            WHERE id = :id
        ')->execute([
            'name' => isset($data['name']) ? Validator::sanitizeString((string) $data['name']) : $biz['name'],
            'address' => array_key_exists('address', $data) ? Validator::sanitizeString((string) $data['address']) : $biz['address'],
            'phone' => array_key_exists('phone', $data) ? Validator::sanitizeString((string) $data['phone']) : $biz['phone'],
            'email' => array_key_exists('email', $data) ? strtolower(trim((string) $data['email'])) : $biz['email'],
            'gst_reg' => $gstRegistered ? 1 : 0,
            'gstin' => $newGstin,
            'state' => array_key_exists('state', $data) ? Validator::sanitizeString((string) $data['state']) : $biz['state'],
            'state_code' => array_key_exists('state_code', $data) ? Validator::sanitizeString((string) $data['state_code']) : $biz['state_code'],
            'business_type' => array_key_exists('business_type', $data) ? Validator::sanitizeString((string) $data['business_type']) : $biz['business_type'],
            'invoice_prefix' => isset($data['invoice_prefix']) ? strtoupper(Validator::sanitizeString((string) $data['invoice_prefix'])) : $biz['invoice_prefix'],
            'start_num' => $startNum,
            'next_num' => $nextNum,
            'invoice_terms' => array_key_exists('invoice_terms', $data) ? Validator::sanitizeString((string) $data['invoice_terms']) : $biz['invoice_terms'],
            'fy_month' => isset($data['financial_year_start_month']) ? max(1, min(12, (int) $data['financial_year_start_month'])) : $biz['financial_year_start_month'],
            'fy_label' => array_key_exists('financial_year_label', $data) ? Validator::sanitizeString((string) $data['financial_year_label']) : ($biz['financial_year_label'] ?? null),
            'currency' => isset($data['currency']) ? strtoupper(Validator::sanitizeString((string) $data['currency'])) : $biz['currency'],
            'id' => $biz['id'],
        ]);

        AuditService::log('business.update', $request->user['id'], (int) $biz['id'], 'business', (string) $biz['id'], [], $request->ip(), $request->userAgent());

        $updated = $pdo->prepare('SELECT * FROM businesses WHERE id = :id');
        $updated->execute(['id' => $biz['id']]);
        return Response::success($updated->fetch(), 'Business updated.');
    }

    public function listMembers(Request $request): Response
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT bu.id, bu.role, bu.is_active, bu.created_at, u.id AS user_id, u.name, u.email, u.phone
            FROM business_users bu
            INNER JOIN users u ON u.id = bu.user_id
            WHERE bu.business_id = :business_id
            ORDER BY bu.id ASC
        ');
        $stmt->execute(['business_id' => $request->business['id']]);
        return Response::success($stmt->fetchAll(), 'Business members fetched.');
    }

    public function addMember(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'email' => 'required|email',
            'role' => 'required|in:manager,accountant,sales_staff',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();
        $userStmt = $pdo->prepare('SELECT id, name, email FROM users WHERE email = :email LIMIT 1');
        $userStmt->execute(['email' => strtolower(trim((string) $data['email']))]);
        $targetUser = $userStmt->fetch();

        if (!$targetUser) {
            return Response::error('User with this email is not registered yet.', 404, 'user_not_found');
        }

        $exists = $pdo->prepare('SELECT id FROM business_users WHERE business_id = :bid AND user_id = :uid');
        $exists->execute(['bid' => $businessId, 'uid' => $targetUser['id']]);
        if ($exists->fetch()) {
            $pdo->prepare('UPDATE business_users SET role = :role, is_active = 1 WHERE business_id = :bid AND user_id = :uid')
                ->execute(['role' => $data['role'], 'bid' => $businessId, 'uid' => $targetUser['id']]);
        } else {
            $pdo->prepare('
                INSERT INTO business_users (business_id, user_id, role, is_active, invited_by)
                VALUES (:bid, :uid, :role, 1, :inviter)
            ')->execute([
                'bid' => $businessId,
                'uid' => $targetUser['id'],
                'role' => $data['role'],
                'inviter' => $request->user['id'],
            ]);
        }

        AuditService::log('business.member.add', $request->user['id'], $businessId, 'user', (string) $targetUser['id'], ['role' => $data['role']], $request->ip(), $request->userAgent());
        return Response::success(['user_id' => (int) $targetUser['id'], 'role' => $data['role']], 'Member added to business.', 201);
    }

    public function uploadLogo(Request $request): Response
    {
        $file = $request->file('logo');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return Response::error('Valid logo file is required.', 422, 'validation_error');
        }

        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $maxBytes = $config['upload_max_bytes'] ?? 2097152;
        if (($file['size'] ?? 0) > $maxBytes) {
            return Response::error('Logo file exceeds 2MB size limit.', 422, 'file_too_large');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            return Response::error('Logo must be PNG, JPEG, or WebP.', 422, 'invalid_file_type');
        }

        $businessId = (int) $request->business['id'];
        $dir = dirname(__DIR__, 2) . '/storage/uploads/logos';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $filename = 'biz_' . $businessId . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
        $dest = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return Response::error('Failed to store uploaded logo.', 500, 'upload_failed');
        }

        $relativePath = '/uploads/logos/' . $filename;
        Database::connection()->prepare('UPDATE businesses SET logo_path = :logo WHERE id = :id')
            ->execute(['logo' => $relativePath, 'id' => $businessId]);

        return Response::success(['logo_path' => $relativePath], 'Business logo updated.');
    }
}
