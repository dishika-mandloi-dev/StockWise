<?php
/**
 * services/SettingsService.php
 *
 * Manages Organization Profile Settings (Admin-only) and Persistent User Theme Preferences.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/services/AuditLogService.php';

final class SettingsService
{
    public static function getOrganizationProfile(int $orgId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT o.id, o.name, o.business_type, o.email, o.phone, o.address, o.registration_no, o.status, o.created_at,
                    os.currency_code, os.currency_symbol, os.theme_default
             FROM organizations o
             LEFT JOIN organization_settings os ON os.organization_id = o.id
             WHERE o.id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':org_id' => $orgId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function updateOrganizationProfile(int $orgId, int $adminId, array $input): array
    {
        $name         = cleanString($input['name'] ?? '', 150);
        $businessType = cleanString($input['business_type'] ?? '', 80);
        $email        = strtolower(cleanString($input['email'] ?? '', 150));
        $phone        = cleanString($input['phone'] ?? '', 30);
        $address      = cleanString($input['address'] ?? '', 500);
        $regNo        = cleanString($input['registration_no'] ?? '', 80);
        $currencyCode = strtoupper(cleanString($input['currency_code'] ?? 'INR', 3));
        $currencySym  = cleanString($input['currency_symbol'] ?? '₹', 10);
        $themeDefault = cleanString($input['theme_default'] ?? 'light', 20);

        if ($name === '' || $businessType === '' || !isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Organization name, business type, and valid email are required.'];
        }
        if (strlen($currencyCode) !== 3 || $currencySym === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid 3-letter currency code and currency symbol are required.'];
        }
        if (!in_array($themeDefault, ['light', 'dark'], true)) {
            $themeDefault = 'light';
        }

        $pdo = getDB();
        $old = self::getOrganizationProfile($orgId);
        if (!$old) {
            return ['success' => false, 'status' => 404, 'error' => 'Organization not found.'];
        }

        $dup = $pdo->prepare('SELECT id FROM organizations WHERE email = :email AND id <> :id LIMIT 1');
        $dup->execute([':email' => $email, ':id' => $orgId]);
        if ($dup->fetch()) {
            return ['success' => false, 'status' => 409, 'error' => 'Another organization already uses this email address.'];
        }

        $pdo->beginTransaction();
        try {
            $updOrg = $pdo->prepare(
                'UPDATE organizations
                 SET name = :name, business_type = :btype, email = :email, phone = :phone,
                     address = :addr, registration_no = :reg
                 WHERE id = :id'
            );
            $updOrg->execute([
                ':name'  => $name,
                ':btype' => $businessType,
                ':email' => $email,
                ':phone' => $phone !== '' ? $phone : null,
                ':addr'  => $address !== '' ? $address : null,
                ':reg'   => $regNo !== '' ? $regNo : null,
                ':id'    => $orgId,
            ]);

            $pdo->prepare('INSERT IGNORE INTO organization_settings (organization_id) VALUES (:org_id)')
                ->execute([':org_id' => $orgId]);

            $updSet = $pdo->prepare(
                'UPDATE organization_settings
                 SET currency_code = :ccode, currency_symbol = :csym, theme_default = :tdef
                 WHERE organization_id = :org_id'
            );
            $updSet->execute([
                ':ccode'  => $currencyCode,
                ':csym'   => $currencySym,
                ':tdef'   => $themeDefault,
                ':org_id' => $orgId,
            ]);

            AuditLogService::record(
                $orgId,
                $adminId,
                'organization_settings_updated',
                'organization',
                $orgId,
                [
                    'name'            => $old['name'],
                    'currency_code'   => $old['currency_code'],
                    'currency_symbol' => $old['currency_symbol'],
                ],
                [
                    'name'            => $name,
                    'currency_code'   => $currencyCode,
                    'currency_symbol' => $currencySym,
                    'theme_default'   => $themeDefault,
                ],
                $pdo
            );

            $pdo->commit();

            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['org_name'] = $name;
            }

            return [
                'success' => true,
                'status'  => 200,
                'message' => 'Organization settings updated successfully.',
                'data'    => self::getOrganizationProfile($orgId),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise OrgSettings] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to update organization settings.'];
        }
    }

    public static function updateUserTheme(int $userId, int $orgId, string $theme): array
    {
        if (!in_array($theme, ['system', 'light', 'dark'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Theme must be system, light, or dark.'];
        }

        $pdo = getDB();
        $stmt = $pdo->prepare('UPDATE users SET theme_preference = :theme WHERE id = :uid AND organization_id = :org_id');
        $stmt->execute([':theme' => $theme, ':uid' => $userId, ':org_id' => $orgId]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['theme_preference'] = $theme;
        }

        return [
            'success' => true,
            'status'  => 200,
            'message' => "Theme preference saved ({$theme}).",
            'data'    => ['theme_preference' => $theme],
        ];
    }
}
