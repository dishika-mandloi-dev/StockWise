<?php
/**
 * services/AssetService.php
 *
 * Physical Asset Registry, Asset Categories, and Complete Lifecycle Management
 * (Assign, Return, Atomic Transfer, Status Change, Retire/Disposal).
 *
 * Physical assets are strictly separate from saleable inventory (`products`).
 * Enforces single active assignment per asset at both PHP and MySQL levels.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';

final class AssetService
{
    public const CONDITIONS = ['excellent', 'good', 'fair', 'poor', 'damaged'];
    public const STATUSES   = ['available', 'assigned', 'under_maintenance', 'damaged', 'lost', 'retired'];

    // =========================================================================
    // 1. ASSET CATEGORIES
    // =========================================================================

    public static function listCategories(int $orgId): array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT ac.id, ac.name, ac.description, ac.created_at,
                    COUNT(a.id) AS asset_count
             FROM asset_categories ac
             LEFT JOIN assets a
               ON a.category_id = ac.id AND a.organization_id = ac.organization_id
             WHERE ac.organization_id = :org_id
             GROUP BY ac.id
             ORDER BY ac.name ASC"
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll();
    }

    public static function createCategory(int $orgId, int $adminId, array $input): array
    {
        $name = cleanString($input['name'] ?? '', 100);
        $desc = cleanString($input['description'] ?? '', 255);

        if ($name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Asset category name is required.'];
        }

        $pdo = getDB();
        $dup = $pdo->prepare('SELECT id FROM asset_categories WHERE organization_id = :org_id AND name = :name LIMIT 1');
        $dup->execute([':org_id' => $orgId, ':name' => $name]);
        if ($dup->fetch()) {
            return ['success' => false, 'status' => 409, 'error' => 'An asset category with this name already exists.'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO asset_categories (organization_id, name, description) VALUES (:org_id, :name, :desc)'
        );
        $stmt->execute([
            ':org_id' => $orgId,
            ':name'   => $name,
            ':desc'   => $desc !== '' ? $desc : null,
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogService::record($orgId, $adminId, 'asset_category_created', 'asset_category', $id, null, ['name' => $name], $pdo);

        return ['success' => true, 'status' => 201, 'message' => 'Asset category created.', 'data' => ['id' => $id]];
    }

    // =========================================================================
    // 2. ASSET REGISTRY & SEARCH
    // =========================================================================

    public static function generateUniqueAssetCode(int $orgId, string $assetName = ''): string
    {
        $pdo = getDB();
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $assetName) ?? '');
        $prefix = $clean !== '' ? substr($clean, 0, 3) : 'EQP';
        if (strlen($prefix) < 3) {
            $prefix = str_pad($prefix, 3, 'X');
        }

        $check = $pdo->prepare('SELECT id FROM assets WHERE organization_id = :org_id AND asset_code = :code LIMIT 1');
        for ($i = 0; $i < 10; $i++) {
            $candidate = 'AST-' . $prefix . '-' . strtoupper(bin2hex(random_bytes(2)));
            $check->execute([':org_id' => $orgId, ':code' => $candidate]);
            if (!$check->fetch()) {
                return $candidate;
            }
        }
        return 'AST-' . time();
    }

    public static function listActiveOrgUsers(int $orgId): array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, role
             FROM users
             WHERE organization_id = :org_id AND status = 'active'
             ORDER BY full_name ASC"
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll();
    }

    public static function listAssets(int $orgId, array $filters = []): array
    {
        $pdo = getDB();

        $search     = cleanString($filters['search'] ?? '', 120);
        $categoryId = (int) ($filters['category_id'] ?? 0);
        $status     = cleanString($filters['status'] ?? '', 30);
        $warranty   = cleanString($filters['warranty_state'] ?? '', 20);
        $page       = max(1, (int) ($filters['page'] ?? 1));
        $perPage    = min(50, max(10, (int) ($filters['per_page'] ?? 12)));
        $offset     = ($page - 1) * $perPage;

        $where  = ['a.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if ($categoryId > 0) {
            $where[] = 'a.category_id = :cat_id';
            $params[':cat_id'] = $categoryId;
        }
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'a.status = :status';
            $params[':status'] = $status;
        }
        if ($warranty === 'expiring') {
            $cutoff = (new DateTimeImmutable('+30 days'))->format('Y-m-d');
            $where[] = 'a.warranty_expiry IS NOT NULL AND a.warranty_expiry >= CURDATE() AND a.warranty_expiry <= :w_cutoff AND a.status <> \'retired\'';
            $params[':w_cutoff'] = $cutoff;
        } elseif ($warranty === 'expired') {
            $where[] = 'a.warranty_expiry IS NOT NULL AND a.warranty_expiry < CURDATE() AND a.status <> \'retired\'';
        }
        if ($search !== '') {
            $where[] = '(a.asset_code LIKE :s_code OR a.name LIKE :s_name OR a.serial_number LIKE :s_sn OR a.location LIKE :s_loc)';
            $like = '%' . $search . '%';
            $params[':s_code'] = $like;
            $params[':s_name'] = $like;
            $params[':s_sn']   = $like;
            $params[':s_loc']  = $like;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) AS total FROM assets a WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $sql = "SELECT a.*, ac.name AS category_name,
                       aa.id AS active_assignment_id, aa.assigned_to_user_id, aa.assigned_at, aa.expected_return_date,
                       u.full_name AS assigned_to_name,
                       CASE WHEN a.warranty_expiry IS NOT NULL THEN DATEDIFF(a.warranty_expiry, CURDATE()) ELSE NULL END AS warranty_days_left
                FROM assets a
                INNER JOIN asset_categories ac ON ac.id = a.category_id
                LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
                LEFT JOIN users u ON u.id = aa.assigned_to_user_id
                WHERE {$whereSql}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $cutoff30 = (new DateTimeImmutable('+30 days'))->format('Y-m-d');
        $sumStmt = $pdo->prepare(
            "SELECT
                COUNT(CASE WHEN status <> 'retired' THEN 1 END) AS total_active_assets,
                COUNT(CASE WHEN status = 'available' THEN 1 END) AS available_count,
                COUNT(CASE WHEN status = 'assigned' THEN 1 END) AS assigned_count,
                COUNT(CASE WHEN status = 'under_maintenance' THEN 1 END) AS maintenance_count,
                COUNT(CASE WHEN status IN ('damaged', 'lost') THEN 1 END) AS damaged_lost_count,
                COUNT(CASE WHEN status = 'retired' THEN 1 END) AS retired_count,
                COUNT(CASE WHEN status <> 'retired' AND warranty_expiry IS NOT NULL AND warranty_expiry <= :cutoff THEN 1 END) AS warranty_alert_count
             FROM assets
             WHERE organization_id = :org_id"
        );
        $sumStmt->execute([':org_id' => $orgId, ':cutoff' => $cutoff30]);
        $summary = $sumStmt->fetch() ?: [];

        $setStmt = $pdo->prepare('SELECT currency_symbol FROM organization_settings WHERE organization_id = :org_id LIMIT 1');
        $setStmt->execute([':org_id' => $orgId]);
        $currencySymbol = (string) ($setStmt->fetch()['currency_symbol'] ?? '₹');

        return [
            'items'           => $stmt->fetchAll(),
            'total'           => $total,
            'page'            => $page,
            'per_page'        => $perPage,
            'total_pages'     => max(1, (int) ceil($total / $perPage)),
            'currency_symbol' => $currencySymbol,
            'summary'         => $summary,
        ];
    }

    public static function getAssetDetail(int $orgId, int $assetId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT a.*, ac.name AS category_name,
                    aa.id AS active_assignment_id, aa.assigned_to_user_id, aa.assigned_at,
                    u.full_name AS assigned_to_name
             FROM assets a
             INNER JOIN asset_categories ac ON ac.id = a.category_id
             LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
             LEFT JOIN users u ON u.id = aa.assigned_to_user_id
             WHERE a.id = :id AND a.organization_id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':id' => $assetId, ':org_id' => $orgId]);
        $asset = $stmt->fetch();
        if (!$asset) {
            return null;
        }

        $assignHist = $pdo->prepare(
            "SELECT aa.*, u_to.full_name AS assignee_name, u_by.full_name AS assigner_name
             FROM asset_assignments aa
             INNER JOIN users u_to ON u_to.id = aa.assigned_to_user_id
             INNER JOIN users u_by ON u_by.id = aa.assigned_by_user_id
             WHERE aa.asset_id = :aid AND aa.organization_id = :org_id
             ORDER BY aa.assigned_at DESC, aa.id DESC"
        );
        $assignHist->execute([':aid' => $assetId, ':org_id' => $orgId]);

        $maintHist = $pdo->prepare(
            "SELECT mr.*, u.full_name AS logged_by_name
             FROM maintenance_records mr
             INNER JOIN users u ON u.id = mr.logged_by_user_id
             WHERE mr.asset_id = :aid AND mr.organization_id = :org_id
             ORDER BY mr.service_date DESC, mr.id DESC"
        );
        $maintHist->execute([':aid' => $assetId, ':org_id' => $orgId]);

        $issueHist = $pdo->prepare(
            "SELECT ai.*, u_rep.full_name AS reporter_name, u_res.full_name AS resolver_name
             FROM asset_issues ai
             INNER JOIN users u_rep ON u_rep.id = ai.reported_by_user_id
             LEFT JOIN users u_res ON u_res.id = ai.resolved_by_user_id
             WHERE ai.asset_id = :aid AND ai.organization_id = :org_id
             ORDER BY ai.reported_at DESC, ai.id DESC"
        );
        $issueHist->execute([':aid' => $assetId, ':org_id' => $orgId]);

        return [
            'asset'       => $asset,
            'assignments' => $assignHist->fetchAll(),
            'maintenance' => $maintHist->fetchAll(),
            'issues'      => $issueHist->fetchAll(),
        ];
    }

    public static function createAsset(int $orgId, int $adminId, array $input): array
    {
        $categoryId     = (int) ($input['category_id'] ?? 0);
        $assetCode      = strtoupper(cleanString($input['asset_code'] ?? '', 64));
        $name           = cleanString($input['name'] ?? '', 160);
        $desc           = cleanString($input['description'] ?? '', 2000);
        $serial         = cleanString($input['serial_number'] ?? '', 120);
        $purchaseDate   = cleanString($input['purchase_date'] ?? '', 20);
        $purchaseValue  = round((float) ($input['purchase_value'] ?? 0), 2);
        $warrantyExpiry = cleanString($input['warranty_expiry'] ?? '', 20);
        $condition      = cleanString($input['asset_condition'] ?? 'good', 20);
        $location       = cleanString($input['location'] ?? '', 150);

        if ($categoryId <= 0 || $name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Asset category and name are required.'];
        }
        if ($purchaseValue < 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Purchase value cannot be negative.'];
        }
        if (!in_array($condition, self::CONDITIONS, true)) {
            $condition = 'good';
        }
        if ($purchaseDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Purchase date must be YYYY-MM-DD.'];
        }
        if ($warrantyExpiry !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $warrantyExpiry)) {
            return ['success' => false, 'status' => 422, 'error' => 'Warranty expiry must be YYYY-MM-DD.'];
        }

        $pdo = getDB();
        $catStmt = $pdo->prepare('SELECT id FROM asset_categories WHERE id = :cid AND organization_id = :org_id LIMIT 1');
        $catStmt->execute([':cid' => $categoryId, ':org_id' => $orgId]);
        if (!$catStmt->fetch()) {
            return ['success' => false, 'status' => 422, 'error' => 'Selected asset category does not belong to your organization.'];
        }

        if ($assetCode === '') {
            $assetCode = self::generateUniqueAssetCode($orgId, $name);
        } else {
            $dup = $pdo->prepare('SELECT id FROM assets WHERE organization_id = :org_id AND asset_code = :code LIMIT 1');
            $dup->execute([':org_id' => $orgId, ':code' => $assetCode]);
            if ($dup->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'An asset with this code already exists in your organization.'];
            }
        }

        $stmt = $pdo->prepare(
            "INSERT INTO assets
                (organization_id, category_id, asset_code, name, description, serial_number,
                 purchase_date, purchase_value, warranty_expiry, asset_condition, location, status)
             VALUES
                (:org_id, :cat_id, :code, :name, :desc, :serial,
                 :p_date, :p_val, :w_exp, :cond, :loc, 'available')"
        );
        $stmt->execute([
            ':org_id' => $orgId,
            ':cat_id' => $categoryId,
            ':code'   => $assetCode,
            ':name'   => $name,
            ':desc'   => $desc !== '' ? $desc : null,
            ':serial' => $serial !== '' ? $serial : null,
            ':p_date' => $purchaseDate !== '' ? $purchaseDate : null,
            ':p_val'  => $purchaseValue,
            ':w_exp'  => $warrantyExpiry !== '' ? $warrantyExpiry : null,
            ':cond'   => $condition,
            ':loc'    => $location !== '' ? $location : null,
        ]);
        $assetId = (int) $pdo->lastInsertId();

        AuditLogService::record(
            $orgId,
            $adminId,
            'asset_created',
            'asset',
            $assetId,
            null,
            ['asset_code' => $assetCode, 'name' => $name],
            $pdo
        );

        return [
            'success' => true,
            'status'  => 201,
            'message' => "Asset {$assetCode} registered successfully.",
            'data'    => ['id' => $assetId, 'asset_code' => $assetCode],
        ];
    }

    public static function updateAsset(int $orgId, int $adminId, int $assetId, array $input): array
    {
        $categoryId     = (int) ($input['category_id'] ?? 0);
        $assetCode      = strtoupper(cleanString($input['asset_code'] ?? '', 64));
        $name           = cleanString($input['name'] ?? '', 160);
        $desc           = cleanString($input['description'] ?? '', 2000);
        $serial         = cleanString($input['serial_number'] ?? '', 120);
        $purchaseDate   = cleanString($input['purchase_date'] ?? '', 20);
        $purchaseValue  = round((float) ($input['purchase_value'] ?? 0), 2);
        $warrantyExpiry = cleanString($input['warranty_expiry'] ?? '', 20);
        $condition      = cleanString($input['asset_condition'] ?? 'good', 20);
        $location       = cleanString($input['location'] ?? '', 150);

        if ($assetId <= 0 || $categoryId <= 0 || $name === '' || $assetCode === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Asset ID, category, code, and name are required.'];
        }
        if ($purchaseValue < 0 || !in_array($condition, self::CONDITIONS, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid purchase value or condition.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, status, asset_code, name FROM assets WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $assetId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Asset not found in your organization.'];
        }
        if ($existing['status'] === 'retired') {
            return ['success' => false, 'status' => 400, 'error' => 'Retired assets cannot be edited.'];
        }

        $dup = $pdo->prepare('SELECT id FROM assets WHERE organization_id = :org_id AND asset_code = :code AND id <> :id LIMIT 1');
        $dup->execute([':org_id' => $orgId, ':code' => $assetCode, ':id' => $assetId]);
        if ($dup->fetch()) {
            return ['success' => false, 'status' => 409, 'error' => 'Another asset already uses this code.'];
        }

        $upd = $pdo->prepare(
            "UPDATE assets
             SET category_id = :cat_id, asset_code = :code, name = :name, description = :desc,
                 serial_number = :serial, purchase_date = :p_date, purchase_value = :p_val,
                 warranty_expiry = :w_exp, asset_condition = :cond, location = :loc
             WHERE id = :id AND organization_id = :org_id"
        );
        $upd->execute([
            ':cat_id' => $categoryId,
            ':code'   => $assetCode,
            ':name'   => $name,
            ':desc'   => $desc !== '' ? $desc : null,
            ':serial' => $serial !== '' ? $serial : null,
            ':p_date' => $purchaseDate !== '' ? $purchaseDate : null,
            ':p_val'  => $purchaseValue,
            ':w_exp'  => $warrantyExpiry !== '' ? $warrantyExpiry : null,
            ':cond'   => $condition,
            ':loc'    => $location !== '' ? $location : null,
            ':id'     => $assetId,
            ':org_id' => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'asset_updated',
            'asset',
            $assetId,
            ['asset_code' => $existing['asset_code'], 'name' => $existing['name']],
            ['asset_code' => $assetCode, 'name' => $name],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Asset updated successfully.'];
    }

    // =========================================================================
    // 3. LIFECYCLE OPERATIONS (ASSIGN, RETURN, TRANSFER, STATUS, RETIRE)
    // =========================================================================

    public static function assignAsset(int $orgId, int $adminId, array $input): array
    {
        $assetId            = (int) ($input['asset_id'] ?? 0);
        $assigneeId         = (int) ($input['assigned_to_user_id'] ?? 0);
        $expectedReturnDate = cleanString($input['expected_return_date'] ?? '', 20);
        $location           = cleanString($input['location'] ?? '', 150);
        $notes              = cleanString($input['notes'] ?? '', 1000);

        if ($assetId <= 0 || $assigneeId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid asset and employee selection are required.'];
        }
        if ($expectedReturnDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expectedReturnDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Expected return date must be YYYY-MM-DD.'];
        }

        $pdo = getDB();

        try {
            $pdo->beginTransaction();

            $lockAsset = $pdo->prepare('SELECT id, asset_code, status, location FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockAsset->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lockAsset->fetch();

            if (!$asset) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Asset not found in your organization.'];
            }
            if ($asset['status'] === 'assigned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 409, 'error' => 'Asset is already assigned. Return or transfer it instead.'];
            }
            if ($asset['status'] !== 'available') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => "Only 'available' assets can be assigned (current status: {$asset['status']})."];
            }

            $userStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :uid AND organization_id = :org_id AND status = 'active' LIMIT 1");
            $userStmt->execute([':uid' => $assigneeId, ':org_id' => $orgId]);
            $assignee = $userStmt->fetch();
            if (!$assignee) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 422, 'error' => 'Selected employee is inactive or does not belong to your organization.'];
            }

            $ins = $pdo->prepare(
                "INSERT INTO asset_assignments
                    (organization_id, asset_id, assigned_to_user_id, assigned_by_user_id, assigned_at, expected_return_date, notes)
                 VALUES
                    (:org_id, :aid, :to_uid, :by_uid, NOW(), :exp_ret, :notes)"
            );
            $ins->execute([
                ':org_id'  => $orgId,
                ':aid'     => $assetId,
                ':to_uid'  => $assigneeId,
                ':by_uid'  => $adminId,
                ':exp_ret' => $expectedReturnDate !== '' ? $expectedReturnDate : null,
                ':notes'   => $notes !== '' ? $notes : null,
            ]);
            $assignmentId = (int) $pdo->lastInsertId();

            $updAsset = $pdo->prepare(
                "UPDATE assets SET status = 'assigned', location = :loc WHERE id = :id AND organization_id = :org_id"
            );
            $updAsset->execute([
                ':loc'    => $location !== '' ? $location : $asset['location'],
                ':id'     => $assetId,
                ':org_id' => $orgId,
            ]);

            AuditLogService::record(
                $orgId,
                $adminId,
                'asset_assigned',
                'asset',
                $assetId,
                ['status' => 'available'],
                ['status' => 'assigned', 'assigned_to' => $assignee['full_name'], 'assignment_id' => $assignmentId],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 201, 'message' => "Asset {$asset['asset_code']} assigned to {$assignee['full_name']}."];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise AssignAsset] ' . $e->getMessage());
            if ((string) $e->getCode() === '23000') {
                return ['success' => false, 'status' => 409, 'error' => 'Conflicting active assignment blocked by database guard.'];
            }
            return ['success' => false, 'status' => 500, 'error' => 'Failed to assign asset.'];
        }
    }

    public static function returnAsset(int $orgId, int $adminId, int $assetId, array $input): array
    {
        $returnCondition = cleanString($input['return_condition'] ?? 'good', 20);
        $nextStatus      = cleanString($input['next_status'] ?? '', 30);
        $location        = cleanString($input['location'] ?? '', 150);
        $notes           = cleanString($input['notes'] ?? '', 1000);

        if ($assetId <= 0 || !in_array($returnCondition, self::CONDITIONS, true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid asset ID and return condition are required.'];
        }
        if ($nextStatus === '') {
            $nextStatus = ($returnCondition === 'damaged') ? 'damaged' : 'available';
        }
        if (!in_array($nextStatus, ['available', 'under_maintenance', 'damaged', 'lost'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid post-return status.'];
        }

        $pdo = getDB();

        try {
            $pdo->beginTransaction();

            $lockAsset = $pdo->prepare('SELECT id, asset_code, status, location FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockAsset->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lockAsset->fetch();

            if (!$asset) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Asset not found.'];
            }

            $lockAssign = $pdo->prepare(
                'SELECT id, notes FROM asset_assignments WHERE asset_id = :aid AND organization_id = :org_id AND returned_at IS NULL FOR UPDATE'
            );
            $lockAssign->execute([':aid' => $assetId, ':org_id' => $orgId]);
            $activeAssign = $lockAssign->fetch();

            if (!$activeAssign) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'This asset does not have an active assignment to return.'];
            }

            $combinedNotes = trim(($activeAssign['notes'] ? $activeAssign['notes'] . ' | ' : '') . ($notes !== '' ? 'Return: ' . $notes : ''));

            $updAssign = $pdo->prepare(
                "UPDATE asset_assignments
                 SET returned_at = NOW(), return_condition = :cond, notes = :notes
                 WHERE id = :id AND organization_id = :org_id"
            );
            $updAssign->execute([
                ':cond'   => $returnCondition,
                ':notes'  => $combinedNotes !== '' ? $combinedNotes : null,
                ':id'     => (int) $activeAssign['id'],
                ':org_id' => $orgId,
            ]);

            $updAsset = $pdo->prepare(
                "UPDATE assets SET status = :status, asset_condition = :cond, location = :loc WHERE id = :id AND organization_id = :org_id"
            );
            $updAsset->execute([
                ':status' => $nextStatus,
                ':cond'   => $returnCondition,
                ':loc'    => $location !== '' ? $location : $asset['location'],
                ':id'     => $assetId,
                ':org_id' => $orgId,
            ]);

            AuditLogService::record(
                $orgId,
                $adminId,
                'asset_returned',
                'asset',
                $assetId,
                ['status' => $asset['status']],
                ['status' => $nextStatus, 'return_condition' => $returnCondition],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => "Asset {$asset['asset_code']} returned ({$nextStatus})."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise ReturnAsset] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to process asset return.'];
        }
    }

    public static function transferAsset(int $orgId, int $adminId, int $assetId, array $input): array
    {
        $newAssigneeId = (int) ($input['assigned_to_user_id'] ?? 0);
        $location      = cleanString($input['location'] ?? '', 150);
        $notes         = cleanString($input['notes'] ?? '', 1000);

        if ($assetId <= 0 || $newAssigneeId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid asset ID and target employee are required.'];
        }

        $pdo = getDB();

        try {
            $pdo->beginTransaction();

            $lockAsset = $pdo->prepare('SELECT id, asset_code, status, asset_condition, location FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lockAsset->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lockAsset->fetch();

            if (!$asset || $asset['status'] !== 'assigned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Only currently assigned assets can be transferred.'];
            }

            $lockAssign = $pdo->prepare(
                'SELECT id, assigned_to_user_id FROM asset_assignments WHERE asset_id = :aid AND organization_id = :org_id AND returned_at IS NULL FOR UPDATE'
            );
            $lockAssign->execute([':aid' => $assetId, ':org_id' => $orgId]);
            $oldAssign = $lockAssign->fetch();
            if (!$oldAssign) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'No active assignment found for transfer.'];
            }
            if ((int) $oldAssign['assigned_to_user_id'] === $newAssigneeId) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 422, 'error' => 'Asset is already assigned to this employee.'];
            }

            $userStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :uid AND organization_id = :org_id AND status = 'active' LIMIT 1");
            $userStmt->execute([':uid' => $newAssigneeId, ':org_id' => $orgId]);
            $newUser = $userStmt->fetch();
            if (!$newUser) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 422, 'error' => 'Target employee is inactive or not in your organization.'];
            }

            // Step 1: Close old assignment (frees active_asset_guard)
            $closeOld = $pdo->prepare(
                'UPDATE asset_assignments SET returned_at = NOW(), return_condition = :cond WHERE id = :id AND organization_id = :org_id'
            );
            $closeOld->execute([
                ':cond'   => $asset['asset_condition'],
                ':id'     => (int) $oldAssign['id'],
                ':org_id' => $orgId,
            ]);

            // Step 2: Insert new assignment linked to previous assignment
            $insNew = $pdo->prepare(
                "INSERT INTO asset_assignments
                    (organization_id, asset_id, assigned_to_user_id, assigned_by_user_id, assigned_at, transfer_from_assignment_id, notes)
                 VALUES
                    (:org_id, :aid, :to_uid, :by_uid, NOW(), :from_id, :notes)"
            );
            $insNew->execute([
                ':org_id'  => $orgId,
                ':aid'     => $assetId,
                ':to_uid'  => $newAssigneeId,
                ':by_uid'  => $adminId,
                ':from_id' => (int) $oldAssign['id'],
                ':notes'   => $notes !== '' ? $notes : 'Transferred assignment',
            ]);

            if ($location !== '') {
                $locUpd = $pdo->prepare('UPDATE assets SET location = :loc WHERE id = :id AND organization_id = :org_id');
                $locUpd->execute([':loc' => $location, ':id' => $assetId, ':org_id' => $orgId]);
            }

            AuditLogService::record(
                $orgId,
                $adminId,
                'asset_transferred',
                'asset',
                $assetId,
                ['assigned_to_user_id' => (int) $oldAssign['assigned_to_user_id']],
                ['assigned_to_user_id' => $newAssigneeId, 'new_holder' => $newUser['full_name']],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => "Asset {$asset['asset_code']} transferred to {$newUser['full_name']}."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise TransferAsset] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Asset transfer failed and was rolled back.'];
        }
    }

    public static function retireAsset(int $orgId, int $adminId, int $assetId, array $input): array
    {
        $retiredDate   = cleanString($input['retired_at'] ?? date('Y-m-d'), 20);
        $disposalNotes = cleanString($input['disposal_notes'] ?? '', 1000);

        if ($assetId <= 0 || $disposalNotes === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid asset ID and disposal/retirement reason are required.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id, asset_code, status FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lock->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lock->fetch();

            if (!$asset) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Asset not found.'];
            }
            if ($asset['status'] === 'assigned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Cannot retire an assigned asset. Process its return first.'];
            }
            if ($asset['status'] === 'retired') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Asset is already retired.'];
            }

            $upd = $pdo->prepare(
                "UPDATE assets SET status = 'retired', retired_at = :rdate, disposal_notes = :notes
                 WHERE id = :id AND organization_id = :org_id"
            );
            $upd->execute([
                ':rdate'  => preg_match('/^\d{4}-\d{2}-\d{2}$/', $retiredDate) ? $retiredDate : date('Y-m-d'),
                ':notes'  => $disposalNotes,
                ':id'     => $assetId,
                ':org_id' => $orgId,
            ]);

            AuditLogService::record($orgId, $adminId, 'asset_retired', 'asset', $assetId, ['status' => $asset['status']], ['status' => 'retired', 'notes' => $disposalNotes], $pdo);
            $pdo->commit();

            return ['success' => true, 'status' => 200, 'message' => "Asset {$asset['asset_code']} retired cleanly."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise RetireAsset] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to retire asset.'];
        }
    }

    public static function changeAssetStatus(int $orgId, int $adminId, int $assetId, string $newStatus): array
    {
        if ($assetId <= 0 || !in_array($newStatus, ['available', 'under_maintenance', 'damaged', 'lost'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid asset status transition.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id, status FROM assets WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lock->execute([':id' => $assetId, ':org_id' => $orgId]);
            $asset = $lock->fetch();

            if (!$asset) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Asset not found.'];
            }
            if ($asset['status'] === 'assigned' || $asset['status'] === 'retired') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => "Cannot directly change status from '{$asset['status']}'. Use Return or keep retired."];
            }

            $upd = $pdo->prepare('UPDATE assets SET status = :status WHERE id = :id AND organization_id = :org_id');
            $upd->execute([':status' => $newStatus, ':id' => $assetId, ':org_id' => $orgId]);

            AuditLogService::record($orgId, $adminId, 'asset_status_changed', 'asset', $assetId, ['status' => $asset['status']], ['status' => $newStatus], $pdo);
            $pdo->commit();

            return ['success' => true, 'status' => 200, 'message' => "Asset status updated to {$newStatus}."];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise ChangeAssetStatus] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to change asset status.'];
        }
    }

    // =========================================================================
    // 4. STAFF ASSIGNED ASSETS VIEW
    // =========================================================================

    public static function listMyAssignedAssets(int $orgId, int $userId): array
    {
        $pdo = getDB();
        $activeStmt = $pdo->prepare(
            "SELECT a.id AS asset_id, a.asset_code, a.name, a.serial_number, a.asset_condition,
                    a.location, a.warranty_expiry, a.status, ac.name AS category_name,
                    aa.id AS assignment_id, aa.assigned_at, aa.expected_return_date, aa.notes
             FROM asset_assignments aa
             INNER JOIN assets a ON a.id = aa.asset_id
             INNER JOIN asset_categories ac ON ac.id = a.category_id
             WHERE aa.organization_id = :org_id
               AND aa.assigned_to_user_id = :uid
               AND aa.returned_at IS NULL
             ORDER BY aa.assigned_at DESC"
        );
        $activeStmt->execute([':org_id' => $orgId, ':uid' => $userId]);

        $historyStmt = $pdo->prepare(
            "SELECT a.asset_code, a.name, aa.assigned_at, aa.returned_at, aa.return_condition
             FROM asset_assignments aa
             INNER JOIN assets a ON a.id = aa.asset_id
             WHERE aa.organization_id = :org_id
               AND aa.assigned_to_user_id = :uid
               AND aa.returned_at IS NOT NULL
             ORDER BY aa.returned_at DESC
             LIMIT 20"
        );
        $historyStmt->execute([':org_id' => $orgId, ':uid' => $userId]);

        return [
            'active'  => $activeStmt->fetchAll(),
            'history' => $historyStmt->fetchAll(),
        ];
    }
}
