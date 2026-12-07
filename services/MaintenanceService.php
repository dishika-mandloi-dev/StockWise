<?php
/**
 * services/MaintenanceService.php
 *
 * Asset Servicing Schedules, Repair Records, Maintenance Expenses,
 * Warranty Alerts, and Employee Issue Reporting & Admin Resolution.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';

final class MaintenanceService
{
    public const MAINT_TYPES     = ['preventive', 'repair', 'inspection', 'warranty_claim'];
    public const MAINT_STATUSES  = ['scheduled', 'in_progress', 'completed'];
    public const ISSUE_SEVERITY  = ['low', 'medium', 'high', 'critical'];
    public const ISSUE_STATUSES  = ['open', 'in_review', 'resolved', 'closed'];

    // =========================================================================
    // 1. MAINTENANCE RECORDS & SCHEDULING (Admin)
    // =========================================================================

    public static function listMaintenanceRecords(int $orgId, array $filters = []): array
    {
        $pdo = getDB();

        $assetId = (int) ($filters['asset_id'] ?? 0);
        $status  = cleanString($filters['status'] ?? '', 20);
        $type    = cleanString($filters['maintenance_type'] ?? '', 30);

        $where  = ['mr.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if ($assetId > 0) {
            $where[] = 'mr.asset_id = :aid';
            $params[':aid'] = $assetId;
        }
        if (in_array($status, self::MAINT_STATUSES, true)) {
            $where[] = 'mr.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($type, self::MAINT_TYPES, true)) {
            $where[] = 'mr.maintenance_type = :type';
            $params[':type'] = $type;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT mr.*, a.asset_code, a.name AS asset_name, a.status AS asset_status,
                       u.full_name AS logged_by_name
                FROM maintenance_records mr
                INNER JOIN assets a ON a.id = mr.asset_id
                INNER JOIN users u ON u.id = mr.logged_by_user_id
                WHERE {$whereSql}
                ORDER BY mr.service_date DESC, mr.id DESC
                LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $sumStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(cost), 0) AS total_expense,
                COUNT(CASE WHEN status = 'scheduled' THEN 1 END) AS scheduled_count,
                COUNT(CASE WHEN status = 'in_progress' THEN 1 END) AS in_progress_count,
                COUNT(CASE WHEN status <> 'completed' AND next_service_date IS NOT NULL AND next_service_date < CURDATE() THEN 1 END) AS overdue_count
             FROM maintenance_records
             WHERE organization_id = :org_id"
        );
        $sumStmt->execute([':org_id' => $orgId]);
        $summary = $sumStmt->fetch() ?: [];

        $setStmt = $pdo->prepare('SELECT currency_symbol FROM organization_settings WHERE organization_id = :org_id LIMIT 1');
        $setStmt->execute([':org_id' => $orgId]);
        $currencySymbol = (string) ($setStmt->fetch()['currency_symbol'] ?? '₹');

        return [
            'items'           => $stmt->fetchAll(),
            'summary'         => $summary,
            'currency_symbol' => $currencySymbol,
        ];
    }

    public static function createMaintenanceRecord(int $orgId, int $adminId, array $input): array
    {
        $assetId     = (int) ($input['asset_id'] ?? 0);
        $type        = cleanString($input['maintenance_type'] ?? 'preventive', 30);
        $serviceDate = cleanString($input['service_date'] ?? date('Y-m-d'), 20);
        $nextDate    = cleanString($input['next_service_date'] ?? '', 20);
        $vendor      = cleanString($input['vendor_name'] ?? '', 150);
        $cost        = round((float) ($input['cost'] ?? 0), 2);
        $desc        = cleanString($input['description'] ?? '', 2000);
        $status      = cleanString($input['status'] ?? 'scheduled', 20);

        if ($assetId <= 0 || !in_array($type, self::MAINT_TYPES, true) || !in_array($status, self::MAINT_STATUSES, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid asset, maintenance type, and status are required.'];
        }
        if ($cost < 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $serviceDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid service date and non-negative cost are required.'];
        }
        if ($nextDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Next service date must be YYYY-MM-DD.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();

        try {
            $lockAsset = $pdo->prepare('SELECT id, asset_code, status FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockAsset->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lockAsset->fetch();

            if (!$asset) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Asset not found in your organization.'];
            }
            if ($asset['status'] === 'retired') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Cannot schedule maintenance for a retired asset.'];
            }
            if ($status === 'in_progress' && $asset['status'] === 'assigned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Asset is currently assigned. Process return before putting it in maintenance.'];
            }

            $completedAt = ($status === 'completed') ? date('Y-m-d H:i:s') : null;

            $ins = $pdo->prepare(
                "INSERT INTO maintenance_records
                    (organization_id, asset_id, logged_by_user_id, maintenance_type, service_date,
                     next_service_date, vendor_name, cost, description, status, completed_at)
                 VALUES
                    (:org_id, :aid, :uid, :type, :sdate, :ndate, :vendor, :cost, :desc, :status, :cat)"
            );
            $ins->execute([
                ':org_id' => $orgId,
                ':aid'    => $assetId,
                ':uid'    => $adminId,
                ':type'   => $type,
                ':sdate'  => $serviceDate,
                ':ndate'  => $nextDate !== '' ? $nextDate : null,
                ':vendor' => $vendor !== '' ? $vendor : null,
                ':cost'   => $cost,
                ':desc'   => $desc !== '' ? $desc : null,
                ':status' => $status,
                ':cat'    => $completedAt,
            ]);
            $recId = (int) $pdo->lastInsertId();

            if ($status === 'in_progress') {
                $updAsset = $pdo->prepare("UPDATE assets SET status = 'under_maintenance' WHERE id = :id AND organization_id = :org_id");
                $updAsset->execute([':id' => $assetId, ':org_id' => $orgId]);
            }

            AuditLogService::record(
                $orgId,
                $adminId,
                'maintenance_logged',
                'maintenance_record',
                $recId,
                null,
                ['asset_code' => $asset['asset_code'], 'type' => $type, 'status' => $status, 'cost' => $cost],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 201, 'message' => 'Maintenance record saved.', 'data' => ['id' => $recId]];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise CreateMaintenance] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to save maintenance record.'];
        }
    }

    public static function updateMaintenanceStatus(int $orgId, int $adminId, int $recordId, array $input): array
    {
        $newStatus = cleanString($input['status'] ?? '', 20);
        $costRaw   = $input['cost'] ?? null;
        $nextDate  = cleanString($input['next_service_date'] ?? '', 20);

        if ($recordId <= 0 || !in_array($newStatus, self::MAINT_STATUSES, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid maintenance ID and status are required.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();

        try {
            $lockRec = $pdo->prepare('SELECT * FROM maintenance_records WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockRec->execute([':id' => $recordId, ':org_id' => $orgId]);
            $rec = $lockRec->fetch();

            if (!$rec) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Maintenance record not found.'];
            }

            $lockAsset = $pdo->prepare('SELECT id, status FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockAsset->execute([':id' => (int) $rec['asset_id'], ':org_id' => $orgId]);
            $asset = $lockAsset->fetch();

            if ($newStatus === 'in_progress' && $asset && $asset['status'] === 'assigned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Return the asset before starting maintenance.'];
            }

            $finalCost = ($costRaw !== null && $costRaw !== '') ? max(0, round((float) $costRaw, 2)) : (float) $rec['cost'];
            $finalNext = $nextDate !== '' ? $nextDate : $rec['next_service_date'];
            $compAt    = ($newStatus === 'completed') ? date('Y-m-d H:i:s') : null;

            $updRec = $pdo->prepare(
                "UPDATE maintenance_records
                 SET status = :status, cost = :cost, next_service_date = :ndate, completed_at = :cat
                 WHERE id = :id AND organization_id = :org_id"
            );
            $updRec->execute([
                ':status' => $newStatus,
                ':cost'   => $finalCost,
                ':ndate'  => $finalNext,
                ':cat'    => $compAt,
                ':id'     => $recordId,
                ':org_id' => $orgId,
            ]);

            if ($asset) {
                if ($newStatus === 'in_progress') {
                    $pdo->prepare("UPDATE assets SET status = 'under_maintenance' WHERE id = :id AND organization_id = :org_id")
                        ->execute([':id' => (int) $asset['id'], ':org_id' => $orgId]);
                } elseif ($newStatus === 'completed' && $asset['status'] === 'under_maintenance') {
                    $pdo->prepare("UPDATE assets SET status = 'available', asset_condition = 'good' WHERE id = :id AND organization_id = :org_id")
                        ->execute([':id' => (int) $asset['id'], ':org_id' => $orgId]);
                }
            }

            AuditLogService::record(
                $orgId,
                $adminId,
                'maintenance_status_updated',
                'maintenance_record',
                $recordId,
                ['status' => $rec['status']],
                ['status' => $newStatus, 'cost' => $finalCost],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => "Maintenance marked as {$newStatus}."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise UpdateMaintenance] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to update maintenance status.'];
        }
    }

    // =========================================================================
    // 2. ASSET ISSUE REPORTING (Staff + Admin) & RESOLUTION (Admin)
    // =========================================================================

    public static function listIssues(int $orgId, int $userId, string $role, array $filters = []): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');
        $status  = cleanString($filters['status'] ?? '', 20);

        $where  = ['ai.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if (!$isAdmin) {
            $where[] = 'ai.reported_by_user_id = :uid';
            $params[':uid'] = $userId;
        }
        if (in_array($status, self::ISSUE_STATUSES, true)) {
            $where[] = 'ai.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT ai.*, a.asset_code, a.name AS asset_name,
                       u_rep.full_name AS reporter_name, u_res.full_name AS resolver_name
                FROM asset_issues ai
                INNER JOIN assets a ON a.id = ai.asset_id
                INNER JOIN users u_rep ON u_rep.id = ai.reported_by_user_id
                LEFT JOIN users u_res ON u_res.id = ai.resolved_by_user_id
                WHERE {$whereSql}
                ORDER BY ai.reported_at DESC, ai.id DESC
                LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function reportIssue(int $orgId, int $userId, string $role, array $input): array
    {
        $assetId  = (int) ($input['asset_id'] ?? 0);
        $title    = cleanString($input['title'] ?? '', 160);
        $desc     = cleanString($input['description'] ?? '', 2000);
        $severity = cleanString($input['severity'] ?? 'medium', 20);

        if ($assetId <= 0 || $title === '' || $desc === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Asset, issue title, and description are required.'];
        }
        if (!in_array($severity, self::ISSUE_SEVERITY, true)) {
            $severity = 'medium';
        }

        $pdo = getDB();
        $assetStmt = $pdo->prepare('SELECT id, asset_code, status FROM assets WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $assetStmt->execute([':id' => $assetId, ':org_id' => $orgId]);
        $asset = $assetStmt->fetch();

        if (!$asset) {
            return ['success' => false, 'status' => 404, 'error' => 'Asset not found in your organization.'];
        }
        if ($asset['status'] === 'retired') {
            return ['success' => false, 'status' => 400, 'error' => 'Cannot report an issue on a retired asset.'];
        }

        // Staff may report issues ONLY for assets actively assigned to them
        if ($role !== 'admin') {
            $ownStmt = $pdo->prepare(
                'SELECT id FROM asset_assignments WHERE asset_id = :aid AND organization_id = :org_id AND assigned_to_user_id = :uid AND returned_at IS NULL LIMIT 1'
            );
            $ownStmt->execute([':aid' => $assetId, ':org_id' => $orgId, ':uid' => $userId]);
            if (!$ownStmt->fetch()) {
                return ['success' => false, 'status' => 403, 'error' => 'You can only report issues for assets currently assigned to you.'];
            }
        }

        $ins = $pdo->prepare(
            "INSERT INTO asset_issues (organization_id, asset_id, reported_by_user_id, title, description, severity, status)
             VALUES (:org_id, :aid, :uid, :title, :desc, :sev, 'open')"
        );
        $ins->execute([
            ':org_id' => $orgId,
            ':aid'    => $assetId,
            ':uid'    => $userId,
            ':title'  => $title,
            ':desc'   => $desc,
            ':sev'    => $severity,
        ]);
        $issueId = (int) $pdo->lastInsertId();

        AuditLogService::record(
            $orgId,
            $userId,
            'asset_issue_reported',
            'asset_issue',
            $issueId,
            null,
            ['asset_code' => $asset['asset_code'], 'title' => $title, 'severity' => $severity],
            $pdo
        );

        return ['success' => true, 'status' => 201, 'message' => 'Asset issue reported.', 'data' => ['id' => $issueId]];
    }

    public static function resolveIssue(int $orgId, int $adminId, int $issueId, array $input): array
    {
        $newStatus       = cleanString($input['status'] ?? 'resolved', 20);
        $resolutionNotes = cleanString($input['resolution_notes'] ?? '', 2000);

        if ($issueId <= 0 || !in_array($newStatus, self::ISSUE_STATUSES, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid issue ID and status are required.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, status FROM asset_issues WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $issueId, ':org_id' => $orgId]);
        $existing = $find->fetch();

        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Asset issue not found.'];
        }

        $resolvedAt = in_array($newStatus, ['resolved', 'closed'], true) ? date('Y-m-d H:i:s') : null;

        $upd = $pdo->prepare(
            "UPDATE asset_issues
             SET status = :status, resolution_notes = :notes, resolved_by_user_id = :uid, resolved_at = :rat
             WHERE id = :id AND organization_id = :org_id"
        );
        $upd->execute([
            ':status' => $newStatus,
            ':notes'  => $resolutionNotes !== '' ? $resolutionNotes : null,
            ':uid'    => $adminId,
            ':rat'    => $resolvedAt,
            ':id'     => $issueId,
            ':org_id' => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'asset_issue_updated',
            'asset_issue',
            $issueId,
            ['status' => $existing['status']],
            ['status' => $newStatus],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => "Issue updated to {$newStatus}."];
    }
}
