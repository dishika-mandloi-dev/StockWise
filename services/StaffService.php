<?php
/**
 * services/StaffService.php
 *
 * Admin-only management of Staff accounts strictly isolated within the Admin's organization.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';

final class StaffService
{
    /**
     * List all Staff accounts belonging to the current organization.
     */
    public static function listStaff(int $orgId): array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, phone, role, status, last_login_at, created_at
             FROM users
             WHERE organization_id = :org_id AND role = 'staff'
             ORDER BY created_at DESC, id DESC"
        );
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll();
    }

    /**
     * Create a new Staff account inside the Admin's organization.
     */
    public static function createStaff(int $orgId, int $adminUserId, array $input): array
    {
        $fullName = cleanString($input['full_name'] ?? '', 120);
        $email    = strtolower(cleanString($input['email'] ?? '', 150));
        $phone    = cleanString($input['phone'] ?? '', 30);
        $password = (string) ($input['password'] ?? '');

        if ($fullName === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Staff full name is required.'];
        }
        if (!isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Please provide a valid staff email address.'];
        }
        if (strlen($password) < 8) {
            return ['success' => false, 'status' => 422, 'error' => 'Initial staff password must be at least 8 characters.'];
        }

        $pdo = getDB();

        try {
            $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $dupStmt->execute([':email' => $email]);
            if ($dupStmt->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'An account with this email already exists.'];
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users (organization_id, full_name, email, phone, password_hash, role, status)
                 VALUES (:org_id, :full_name, :email, :phone, :hash, 'staff', 'active')"
            );
            $stmt->execute([
                ':org_id'    => $orgId,
                ':full_name' => $fullName,
                ':email'     => $email,
                ':phone'     => $phone !== '' ? $phone : null,
                ':hash'      => $hash,
            ]);

            $staffId = (int) $pdo->lastInsertId();

            AuditLogService::record(
                $orgId,
                $adminUserId,
                'staff_created',
                'user',
                $staffId,
                null,
                ['full_name' => $fullName, 'email' => $email, 'role' => 'staff'],
                $pdo
            );

            return [
                'success' => true,
                'status'  => 201,
                'message' => 'Staff account created successfully.',
                'data'    => ['id' => $staffId],
            ];
        } catch (PDOException $e) {
            error_log('[StockWise CreateStaff] ' . $e->getMessage());
            if ((string) $e->getCode() === '23000') {
                return ['success' => false, 'status' => 409, 'error' => 'Email already in use.'];
            }
            return ['success' => false, 'status' => 500, 'error' => 'Could not create staff account.'];
        }
    }

    /**
     * Update a Staff member's details (enforces organization_id ownership).
     */
    public static function updateStaff(int $orgId, int $adminUserId, int $staffId, array $input): array
    {
        $fullName = cleanString($input['full_name'] ?? '', 120);
        $phone    = cleanString($input['phone'] ?? '', 30);

        if ($staffId <= 0 || $fullName === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid staff ID and full name are required.'];
        }

        $pdo = getDB();
        $findStmt = $pdo->prepare(
            "SELECT id, full_name, phone FROM users
             WHERE id = :id AND organization_id = :org_id AND role = 'staff'
             LIMIT 1"
        );
        $findStmt->execute([':id' => $staffId, ':org_id' => $orgId]);
        $existing = $findStmt->fetch();

        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Staff member not found in your organization.'];
        }

        $updStmt = $pdo->prepare(
            "UPDATE users
             SET full_name = :full_name, phone = :phone
             WHERE id = :id AND organization_id = :org_id AND role = 'staff'"
        );
        $updStmt->execute([
            ':full_name' => $fullName,
            ':phone'     => $phone !== '' ? $phone : null,
            ':id'        => $staffId,
            ':org_id'    => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminUserId,
            'staff_updated',
            'user',
            $staffId,
            ['full_name' => $existing['full_name'], 'phone' => $existing['phone']],
            ['full_name' => $fullName, 'phone' => $phone !== '' ? $phone : null],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Staff details updated.'];
    }

    /**
     * Activate or deactivate a Staff member strictly within the Admin's organization.
     */
    public static function setStaffStatus(int $orgId, int $adminUserId, int $staffId, string $newStatus): array
    {
        if ($staffId <= 0 || !in_array($newStatus, ['active', 'inactive'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid staff ID or status value.'];
        }
        if ($staffId === $adminUserId) {
            return ['success' => false, 'status' => 400, 'error' => 'You cannot change your own active status here.'];
        }

        $pdo = getDB();
        $findStmt = $pdo->prepare(
            "SELECT id, status, full_name FROM users
             WHERE id = :id AND organization_id = :org_id AND role = 'staff'
             LIMIT 1"
        );
        $findStmt->execute([':id' => $staffId, ':org_id' => $orgId]);
        $existing = $findStmt->fetch();

        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Staff member not found in your organization.'];
        }

        $updStmt = $pdo->prepare(
            "UPDATE users SET status = :status WHERE id = :id AND organization_id = :org_id AND role = 'staff'"
        );
        $updStmt->execute([':status' => $newStatus, ':id' => $staffId, ':org_id' => $orgId]);

        AuditLogService::record(
            $orgId,
            $adminUserId,
            'staff_status_changed',
            'user',
            $staffId,
            ['status' => $existing['status']],
            ['status' => $newStatus],
            $pdo
        );

        $verb = $newStatus === 'active' ? 'activated' : 'deactivated';
        return ['success' => true, 'status' => 200, 'message' => "Staff account {$verb} successfully."];
    }

    /**
     * Reset a Staff member's password securely (Admin-only, org-scoped).
     */
    public static function resetStaffPassword(int $orgId, int $adminUserId, int $staffId, string $newPassword): array
    {
        if ($staffId <= 0 || strlen($newPassword) < 8) {
            return ['success' => false, 'status' => 422, 'error' => 'New password must be at least 8 characters long.'];
        }

        $pdo = getDB();
        $findStmt = $pdo->prepare(
            "SELECT id FROM users WHERE id = :id AND organization_id = :org_id AND role = 'staff' LIMIT 1"
        );
        $findStmt->execute([':id' => $staffId, ':org_id' => $orgId]);
        if (!$findStmt->fetch()) {
            return ['success' => false, 'status' => 404, 'error' => 'Staff member not found in your organization.'];
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updStmt = $pdo->prepare(
            "UPDATE users SET password_hash = :hash WHERE id = :id AND organization_id = :org_id AND role = 'staff'"
        );
        $updStmt->execute([':hash' => $hash, ':id' => $staffId, ':org_id' => $orgId]);

        AuditLogService::record($orgId, $adminUserId, 'staff_password_reset', 'user', $staffId, null, null, $pdo);

        return ['success' => true, 'status' => 200, 'message' => 'Staff password reset successfully.'];
    }
}
