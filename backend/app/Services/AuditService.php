<?php

declare(strict_types=1);

namespace BillMaster\Services;

use BillMaster\Core\Database;

final class AuditService
{
    public static function log(
        string $action,
        ?int $userId = null,
        ?int $businessId = null,
        ?string $entityType = null,
        ?string $entityId = null,
        array $metadata = [],
        string $ip = '127.0.0.1',
        string $userAgent = ''
    ): void {
        try {
            $pdo = Database::connection();
            $stmt = $pdo->prepare('
                INSERT INTO audit_logs (business_id, user_id, action, entity_type, entity_id, metadata_json, ip_address, user_agent)
                VALUES (:business_id, :user_id, :action, :entity_type, :entity_id, :metadata_json, :ip_address, :user_agent)
            ');
            $stmt->execute([
                'business_id' => $businessId,
                'user_id' => $userId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                'ip_address' => substr($ip, 0, 45),
                'user_agent' => substr($userAgent, 0, 255),
            ]);
        } catch (\Throwable) {
            // Audit logging should never crash the primary transaction if non-critical
        }
    }
}
