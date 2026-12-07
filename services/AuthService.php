<?php
/**
 * services/AuthService.php
 *
 * Handles business + admin registration (atomic transaction), unified login
 * with rate limiting, secure password hashing, profile updates, and password changes.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/session.php';
require_once __DIR__ . '/AuditLogService.php';

final class AuthService
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES     = 15;

    /**
     * Register a new Organization, its default settings row, and its initial Admin user.
     * Public registration NEVER creates a staff account or joins an existing organization.
     *
     * @return array{success: bool, message?: string, error?: string, status?: int, data?: array}
     */
    public static function registerBusinessAndAdmin(array $input): array
    {
        $orgName     = cleanString($input['org_name'] ?? '', 150);
        $businessType = cleanString($input['business_type'] ?? 'General Business', 80);
        $orgEmail    = strtolower(cleanString($input['org_email'] ?? '', 150));
        $orgPhone    = cleanString($input['org_phone'] ?? '', 30);
        $orgAddress  = cleanString($input['org_address'] ?? '', 500);

        $adminName   = cleanString($input['admin_name'] ?? '', 120);
        $adminEmail  = strtolower(cleanString($input['admin_email'] ?? '', 150));
        $adminPhone  = cleanString($input['admin_phone'] ?? '', 30);
        $password    = (string) ($input['password'] ?? '');
        $confirmPass = (string) ($input['confirm_password'] ?? '');

        if ($orgName === '' || $adminName === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Organization name and Admin full name are required.'];
        }
        if ($businessType === '') {
            $businessType = 'General Business';
        }
        if (!isValidEmail($orgEmail) || !isValidEmail($adminEmail)) {
            return ['success' => false, 'status' => 422, 'error' => 'Please enter valid organization and admin email addresses.'];
        }
        if (strlen($password) < 8) {
            return ['success' => false, 'status' => 422, 'error' => 'Password must be at least 8 characters long.'];
        }
        if ($password !== $confirmPass) {
            return ['success' => false, 'status' => 422, 'error' => 'Password and confirmation password do not match.'];
        }

        $pdo = getDB();

        try {
            // Check duplicate organization email or user email before inserting
            $orgCheck = $pdo->prepare('SELECT id FROM organizations WHERE email = :email LIMIT 1');
            $orgCheck->execute([':email' => $orgEmail]);
            if ($orgCheck->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'An organization with this business email is already registered.'];
            }

            $userCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $userCheck->execute([':email' => $adminEmail]);
            if ($userCheck->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'This admin email address is already registered.'];
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();

            $orgStmt = $pdo->prepare(
                "INSERT INTO organizations (name, business_type, email, phone, address, status)
                 VALUES (:name, :type, :email, :phone, :address, 'active')"
            );
            $orgStmt->execute([
                ':name'    => $orgName,
                ':type'    => $businessType,
                ':email'   => $orgEmail,
                ':phone'   => $orgPhone !== '' ? $orgPhone : null,
                ':address' => $orgAddress !== '' ? $orgAddress : null,
            ]);
            $orgId = (int) $pdo->lastInsertId();

            $settingsStmt = $pdo->prepare(
                "INSERT INTO organization_settings (organization_id) VALUES (:org_id)"
            );
            $settingsStmt->execute([':org_id' => $orgId]);

            $userStmt = $pdo->prepare(
                "INSERT INTO users (organization_id, full_name, email, phone, password_hash, role, status)
                 VALUES (:org_id, :full_name, :email, :phone, :password_hash, 'admin', 'active')"
            );
            $userStmt->execute([
                ':org_id'        => $orgId,
                ':full_name'     => $adminName,
                ':email'         => $adminEmail,
                ':phone'         => $adminPhone !== '' ? $adminPhone : null,
                ':password_hash' => $passwordHash,
            ]);
            $adminId = (int) $pdo->lastInsertId();

            AuditLogService::record(
                $orgId,
                $adminId,
                'business_registered',
                'organization',
                $orgId,
                null,
                [
                    'organization_name' => $orgName,
                    'business_type'     => $businessType,
                    'admin_email'       => $adminEmail,
                ],
                $pdo
            );

            $pdo->commit();

            return [
                'success' => true,
                'status'  => 201,
                'message' => 'Business and Admin account registered successfully. You can now sign in.',
                'data'    => [
                    'organization_id' => $orgId,
                    'admin_user_id'   => $adminId,
                ],
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise Register] ' . $e->getMessage());
            if ((string) $e->getCode() === '23000') {
                return ['success' => false, 'status' => 409, 'error' => 'Organization or email already exists.'];
            }
            return ['success' => false, 'status' => 500, 'error' => 'Registration failed due to a server error.'];
        }
    }

    /**
     * Authenticate an Admin or Staff user with rate limiting and session regeneration.
     *
     * @return array{success: bool, message?: string, error?: string, status?: int, data?: array}
     */
    public static function login(string $emailRaw, string $password): array
    {
        $email = strtolower(cleanString($emailRaw, 150));
        $ip    = getClientIp();

        if (!isValidEmail($email) || $password === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Please enter a valid email address and password.'];
        }

        $pdo = getDB();

        try {
            // 1. Check login rate limit (email or IP within last 15 minutes)
            $rateStmt = $pdo->prepare(
                "SELECT COUNT(*) AS fail_count
                 FROM login_attempts
                 WHERE success = 0
                   AND attempted_at >= DATE_SUB(NOW(), INTERVAL " . self::LOCKOUT_MINUTES . " MINUTE)
                   AND (email = :email OR ip_address = :ip)"
            );
            $rateStmt->execute([':email' => $email, ':ip' => $ip]);
            $failCount = (int) ($rateStmt->fetch()['fail_count'] ?? 0);

            if ($failCount >= self::MAX_FAILED_ATTEMPTS) {
                return [
                    'success' => false,
                    'status'  => 429,
                    'error'   => 'Too many failed login attempts. Please wait 15 minutes before trying again.',
                ];
            }

            // 2. Fetch user and organization status
            $stmt = $pdo->prepare(
                "SELECT u.id, u.organization_id, u.full_name, u.email, u.password_hash, u.role,
                        u.status AS user_status, u.theme_preference,
                        o.name AS org_name, o.status AS org_status
                 FROM users u
                 INNER JOIN organizations o ON o.id = u.organization_id
                 WHERE u.email = :email
                 LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            $passwordValid = $user && password_verify($password, (string) $user['password_hash']);

            // Log attempt
            $attemptStmt = $pdo->prepare(
                "INSERT INTO login_attempts (email, ip_address, success) VALUES (:email, :ip, :success)"
            );
            $attemptStmt->execute([
                ':email'   => $email,
                ':ip'      => $ip,
                ':success' => $passwordValid ? 1 : 0,
            ]);

            if (!$passwordValid) {
                return ['success' => false, 'status' => 401, 'error' => 'Invalid email address or password.'];
            }

            if ($user['org_status'] !== 'active') {
                return ['success' => false, 'status' => 403, 'error' => 'This organization account is currently suspended.'];
            }

            if ($user['user_status'] !== 'active') {
                return ['success' => false, 'status' => 403, 'error' => 'Your account has been deactivated. Please contact your Admin.'];
            }

            // 3. Rehash if PHP algorithm cost improved, and update last_login_at
            if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $rehashStmt->execute([':hash' => $newHash, ':id' => (int) $user['id']]);
            }

            $loginUpdate = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $loginUpdate->execute([':id' => (int) $user['id']]);

            // 4. Create hardened session & regenerate ID against Session Fixation
            startSecureSession();
            session_regenerate_id(true);

            $_SESSION['user_id']          = (int) $user['id'];
            $_SESSION['organization_id']  = (int) $user['organization_id'];
            $_SESSION['role']             = (string) $user['role'];
            $_SESSION['full_name']        = (string) $user['full_name'];
            $_SESSION['email']            = (string) $user['email'];
            $_SESSION['org_name']         = (string) $user['org_name'];
            $_SESSION['theme_preference'] = (string) $user['theme_preference'];
            $_SESSION['last_activity']    = time();

            AuditLogService::record(
                (int) $user['organization_id'],
                (int) $user['id'],
                'user_login',
                'user',
                (int) $user['id'],
                null,
                ['role' => $user['role']],
                $pdo
            );

            $redirectPath = $user['role'] === 'admin' ? '/admin/dashboard.php' : '/staff/dashboard.php';

            return [
                'success' => true,
                'status'  => 200,
                'message' => 'Login successful.',
                'data'    => [
                    'role'         => $user['role'],
                    'redirect_url' => appUrl($redirectPath),
                ],
            ];
        } catch (Throwable $e) {
            error_log('[StockWise Login] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Login failed due to a server error.'];
        }
    }

    /**
     * Fetch the authenticated user's profile scoped to their organization.
     */
    public static function getProfile(int $userId, int $orgId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT u.id, u.organization_id, u.full_name, u.email, u.phone, u.role, u.status,
                    u.theme_preference, u.last_login_at, u.created_at,
                    o.name AS organization_name, o.business_type
             FROM users u
             INNER JOIN organizations o ON o.id = u.organization_id
             WHERE u.id = :uid AND u.organization_id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':uid' => $userId, ':org_id' => $orgId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Update own profile fields safely (never allows role or organization_id changes).
     */
    public static function updateProfile(int $userId, int $orgId, array $input): array
    {
        $fullName = cleanString($input['full_name'] ?? '', 120);
        $phone    = cleanString($input['phone'] ?? '', 30);
        $theme    = cleanString($input['theme_preference'] ?? 'system', 20);

        if ($fullName === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Full name cannot be empty.'];
        }
        if (!in_array($theme, ['system', 'light', 'dark'], true)) {
            $theme = 'system';
        }

        $pdo = getDB();
        $existing = self::getProfile($userId, $orgId);
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'User profile not found.'];
        }

        $stmt = $pdo->prepare(
            "UPDATE users
             SET full_name = :full_name, phone = :phone, theme_preference = :theme
             WHERE id = :uid AND organization_id = :org_id"
        );
        $stmt->execute([
            ':full_name' => $fullName,
            ':phone'     => $phone !== '' ? $phone : null,
            ':theme'     => $theme,
            ':uid'       => $userId,
            ':org_id'    => $orgId,
        ]);

        $_SESSION['full_name']        = $fullName;
        $_SESSION['theme_preference'] = $theme;

        AuditLogService::record(
            $orgId,
            $userId,
            'profile_updated',
            'user',
            $userId,
            ['full_name' => $existing['full_name'], 'phone' => $existing['phone']],
            ['full_name' => $fullName, 'phone' => $phone !== '' ? $phone : null],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Profile updated successfully.'];
    }

    /**
     * Securely change the authenticated user's own password.
     */
    public static function changePassword(int $userId, int $orgId, string $currentPassword, string $newPassword, string $confirmPassword): array
    {
        if ($currentPassword === '' || strlen($newPassword) < 8) {
            return ['success' => false, 'status' => 422, 'error' => 'Current password is required and new password must be at least 8 characters.'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'status' => 422, 'error' => 'New password and confirmation do not match.'];
        }
        if ($currentPassword === $newPassword) {
            return ['success' => false, 'status' => 422, 'error' => 'New password must be different from your current password.'];
        }

        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT password_hash FROM users WHERE id = :uid AND organization_id = :org_id LIMIT 1"
        );
        $stmt->execute([':uid' => $userId, ':org_id' => $orgId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
            return ['success' => false, 'status' => 400, 'error' => 'Current password is incorrect.'];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updateStmt = $pdo->prepare(
            "UPDATE users SET password_hash = :hash WHERE id = :uid AND organization_id = :org_id"
        );
        $updateStmt->execute([':hash' => $newHash, ':uid' => $userId, ':org_id' => $orgId]);

        AuditLogService::record($orgId, $userId, 'password_changed', 'user', $userId, null, null, $pdo);

        return ['success' => true, 'status' => 200, 'message' => 'Password changed successfully.'];
    }
}
