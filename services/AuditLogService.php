<?php
/**
 * services/AuditLogService.php
 *
 * Records immutable user and system actions into `activity_logs`
 * while stripping sensitive credentials before storing JSON snapshots.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

final class AuditLogService
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'current_password',
        'new_password',
        'confirm_password',
        '_csrf_token',
        'token',
    ];

    /**
     * Sanitize arrays recursively so passwords/tokens never land in activity_logs.
     */
    private static function sanitizeValues(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }

        $clean = [];
        foreach ($values as $key => $val) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($val)) {
                $decoded = self::sanitizeValues($val);
                $clean[$key] = $decoded !== null ? json_decode($decoded, true) : null;
            } else {
                $clean[$key] = $val;
            }
        }

        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE);
        return $encoded === false ? null : $encoded;
    }

    /**
     * Insert an immutable audit record inside an optional existing PDO instance.
     */
    public static function record(
        int $organizationId,
        ?int $userId,
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?PDO $pdo = null
    ): void {
        try {
            $db = $pdo ?? getDB();
            $stmt = $db->prepare(
                "INSERT INTO activity_logs
                    (organization_id, user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
                 VALUES
                    (:org_id, :user_id, :action, :entity_type, :entity_id, :old_values, :new_values, :ip)"
            );
            $stmt->execute([
                ':org_id'      => $organizationId,
                ':user_id'     => $userId,
                ':action'      => cleanString($action, 80),
                ':entity_type' => cleanString($entityType, 50),
                ':entity_id'   => $entityId,
                ':old_values'  => self::sanitizeValues($oldValues),
                ':new_values'  => self::sanitizeValues($newValues),
                ':ip'          => getClientIp(),
            ]);
        } catch (Throwable $e) {
            error_log('[StockWise AuditLog] ' . $e->getMessage());
        }
    }

    /**
     * List activity logs scoped strictly to organization (and self-only for Staff).
     */
    public static function listLogs(int $orgId, int $currentUserId, string $role, array $filters = []): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');

        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(50, max(5, (int) ($filters['per_page'] ?? 20)));
        $offset  = ($page - 1) * $perPage;

        $where  = ['al.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        // Staff strictly see only their own activity history
        if (!$isAdmin) {
            $where[]         = 'al.user_id = :self_uid';
            $params[':self_uid'] = $currentUserId;
        } elseif (!empty($filters['user_id'])) {
            $where[]        = 'al.user_id = :filter_uid';
            $params[':filter_uid'] = (int) $filters['user_id'];
        }

        $entityType = cleanString($filters['entity_type'] ?? '', 50);
        if ($entityType !== '') {
            $where[]           = 'al.entity_type = :etype';
            $params[':etype']  = $entityType;
        }

        $actionFilter = cleanString($filters['action'] ?? '', 80);
        if ($actionFilter !== '') {
            $where[]          = 'al.action = :act';
            $params[':act']   = $actionFilter;
        }

        $fromDate = cleanString($filters['from_date'] ?? '', 20);
        if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) === 1) {
            $where[]          = 'al.created_at >= :from_dt';
            $params[':from_dt'] = $fromDate . ' 00:00:00';
        }

        $toDate = cleanString($filters['to_date'] ?? '', 20);
        if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate) === 1) {
            $where[]        = 'al.created_at <= :to_dt';
            $params[':to_dt'] = $toDate . ' 23:59:59';
        }

        $search = cleanString($filters['search'] ?? '', 100);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[]           = '(al.action LIKE :s_act OR al.entity_type LIKE :s_ent OR COALESCE(u.full_name, \'\') LIKE :s_user)';
            $params[':s_act']  = $like;
            $params[':s_ent']  = $like;
            $params[':s_user'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $cols = $isAdmin
            ? 'al.id, al.user_id, al.action, al.entity_type, al.entity_id, al.old_values, al.new_values, al.ip_address, al.created_at, u.full_name AS actor_name, u.role AS actor_role'
            : 'al.id, al.user_id, al.action, al.entity_type, al.entity_id, al.ip_address, al.created_at, u.full_name AS actor_name, u.role AS actor_role';

        $stmt = $pdo->prepare(
            "SELECT {$cols}
             FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE {$whereSql}
             ORDER BY al.created_at DESC, al.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'       => $stmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Fetch filter dropdown options (distinct entity types & org users for Admin).
     */
    public static function getFilterOptions(int $orgId, int $currentUserId, string $role): array
    {
        $pdo = getDB();

        if ($role === 'admin') {
            $entStmt = $pdo->prepare('SELECT DISTINCT entity_type FROM activity_logs WHERE organization_id = :org_id ORDER BY entity_type ASC');
            $entStmt->execute([':org_id' => $orgId]);

            $usrStmt = $pdo->prepare('SELECT id, full_name, role FROM users WHERE organization_id = :org_id ORDER BY full_name ASC');
            $usrStmt->execute([':org_id' => $orgId]);
            $users = $usrStmt->fetchAll();
        } else {
            $entStmt = $pdo->prepare('SELECT DISTINCT entity_type FROM activity_logs WHERE organization_id = :org_id AND user_id = :uid ORDER BY entity_type ASC');
            $entStmt->execute([':org_id' => $orgId, ':uid' => $currentUserId]);
            $users = [];
        }

        return [
            'entity_types' => array_column($entStmt->fetchAll(), 'entity_type'),
            'users'        => $users,
        ];
    }
}
