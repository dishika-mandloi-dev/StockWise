<?php
/**
 * services/InventoryService.php
 *
 * Single authoritative service for Product Categories, Products, Batches,
 * and atomic Stock Transactions inside StockWise.
 *
 * Integrity guarantees:
 *  - Sole writer of products.current_stock and product_batches.quantity_remaining
 *  - All stock mutations execute inside PDO transactions with SELECT ... FOR UPDATE
 *  - Strict organization_id isolation on every query
 *  - Strict RBAC confidentiality: Staff responses omit purchase_price & weighted_avg_cost
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';

final class InventoryService
{
    public const POSITIVE_TYPES = ['purchase_in', 'stock_in', 'sale_return', 'adjustment_in'];
    public const NEGATIVE_TYPES = ['sale_out', 'stock_out', 'damaged', 'lost', 'adjustment_out'];
    public const MANUAL_ADMIN_TYPES = ['stock_in', 'stock_out', 'damaged', 'lost', 'adjustment_in', 'adjustment_out'];
    public const MANUAL_STAFF_TYPES = ['stock_in', 'stock_out', 'damaged', 'lost'];
    public const REASON_REQUIRED_TYPES = ['damaged', 'lost', 'adjustment_in', 'adjustment_out'];

    // =========================================================================
    // 1. PRODUCT CATEGORIES
    // =========================================================================

    public static function listCategories(int $orgId, bool $activeOnly = false): array
    {
        $pdo = getDB();
        $sql = "SELECT c.id, c.name, c.description, c.status, c.created_at,
                       COUNT(p.id) AS product_count
                FROM categories c
                LEFT JOIN products p
                  ON p.category_id = c.id AND p.organization_id = c.organization_id
                WHERE c.organization_id = :org_id";
        if ($activeOnly) {
            $sql .= " AND c.status = 'active'";
        }
        $sql .= " GROUP BY c.id ORDER BY c.name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':org_id' => $orgId]);
        return $stmt->fetchAll();
    }

    public static function createCategory(int $orgId, int $adminId, array $input): array
    {
        $name = cleanString($input['name'] ?? '', 100);
        $desc = cleanString($input['description'] ?? '', 255);

        if ($name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Category name is required.'];
        }

        $pdo = getDB();
        try {
            $dup = $pdo->prepare('SELECT id FROM categories WHERE organization_id = :org_id AND name = :name LIMIT 1');
            $dup->execute([':org_id' => $orgId, ':name' => $name]);
            if ($dup->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'A category with this name already exists.'];
            }

            $stmt = $pdo->prepare(
                "INSERT INTO categories (organization_id, name, description, status)
                 VALUES (:org_id, :name, :desc, 'active')"
            );
            $stmt->execute([
                ':org_id' => $orgId,
                ':name'   => $name,
                ':desc'   => $desc !== '' ? $desc : null,
            ]);
            $id = (int) $pdo->lastInsertId();

            AuditLogService::record($orgId, $adminId, 'category_created', 'category', $id, null, ['name' => $name], $pdo);

            return ['success' => true, 'status' => 201, 'message' => 'Category created.', 'data' => ['id' => $id]];
        } catch (PDOException $e) {
            error_log('[StockWise CreateCategory] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Unable to create category.'];
        }
    }

    public static function updateCategory(int $orgId, int $adminId, int $categoryId, array $input): array
    {
        $name = cleanString($input['name'] ?? '', 100);
        $desc = cleanString($input['description'] ?? '', 255);

        if ($categoryId <= 0 || $name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid category ID and name are required.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, name, description FROM categories WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $categoryId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Category not found in your organization.'];
        }

        $dup = $pdo->prepare('SELECT id FROM categories WHERE organization_id = :org_id AND name = :name AND id <> :id LIMIT 1');
        $dup->execute([':org_id' => $orgId, ':name' => $name, ':id' => $categoryId]);
        if ($dup->fetch()) {
            return ['success' => false, 'status' => 409, 'error' => 'Another category already uses this name.'];
        }

        $upd = $pdo->prepare('UPDATE categories SET name = :name, description = :desc WHERE id = :id AND organization_id = :org_id');
        $upd->execute([
            ':name'   => $name,
            ':desc'   => $desc !== '' ? $desc : null,
            ':id'     => $categoryId,
            ':org_id' => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'category_updated',
            'category',
            $categoryId,
            ['name' => $existing['name']],
            ['name' => $name],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Category updated.'];
    }

    public static function setCategoryStatus(int $orgId, int $adminId, int $categoryId, string $status): array
    {
        if ($categoryId <= 0 || !in_array($status, ['active', 'inactive'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid category ID or status.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, status FROM categories WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $categoryId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Category not found.'];
        }

        $upd = $pdo->prepare('UPDATE categories SET status = :status WHERE id = :id AND organization_id = :org_id');
        $upd->execute([':status' => $status, ':id' => $categoryId, ':org_id' => $orgId]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'category_status_changed',
            'category',
            $categoryId,
            ['status' => $existing['status']],
            ['status' => $status],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Category status updated.'];
    }

    // =========================================================================
    // 2. PRODUCTS (CRUD, SEARCH, FILTER, SORT, PAGINATION, UNIQUE SKU)
    // =========================================================================

    public static function generateUniqueSku(int $orgId, string $productName = ''): string
    {
        $pdo = getDB();
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $productName) ?? '');
        $prefix = $clean !== '' ? substr($clean, 0, 3) : 'PRD';
        if (strlen($prefix) < 3) {
            $prefix = str_pad($prefix, 3, 'X');
        }

        $checkStmt = $pdo->prepare('SELECT id FROM products WHERE organization_id = :org_id AND sku = :sku LIMIT 1');
        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix . '-' . strtoupper(bin2hex(random_bytes(3)));
            $checkStmt->execute([':org_id' => $orgId, ':sku' => $candidate]);
            if (!$checkStmt->fetch()) {
                return $candidate;
            }
        }

        return 'PRD-' . time();
    }

    public static function listProducts(int $orgId, string $role, array $filters = []): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');

        $search     = cleanString($filters['search'] ?? '', 120);
        $categoryId = (int) ($filters['category_id'] ?? 0);
        $status     = cleanString($filters['status'] ?? 'active', 20);
        $stockState = cleanString($filters['stock_state'] ?? 'all', 20);
        $sortBy     = cleanString($filters['sort_by'] ?? 'created_at', 30);
        $sortDir    = strtoupper(cleanString($filters['sort_dir'] ?? 'DESC', 4)) === 'ASC' ? 'ASC' : 'DESC';

        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(50, max(5, (int) ($filters['per_page'] ?? 10)));
        $offset  = ($page - 1) * $perPage;

        $sortMap = [
            'name'          => 'p.name',
            'sku'           => 'p.sku',
            'current_stock' => 'p.current_stock',
            'selling_price' => 'p.selling_price',
            'created_at'    => 'p.created_at',
        ];
        $orderColumn = $sortMap[$sortBy] ?? 'p.created_at';

        $where = ['p.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }
        if ($categoryId > 0) {
            $where[] = 'p.category_id = :cat_id';
            $params[':cat_id'] = $categoryId;
        }
        if ($search !== '') {
            $where[] = '(p.name LIKE :search_name OR p.sku LIKE :search_sku)';
            $params[':search_name'] = '%' . $search . '%';
            $params[':search_sku']  = '%' . $search . '%';
        }
        if ($stockState === 'out') {
            $where[] = 'p.current_stock = 0';
        } elseif ($stockState === 'low') {
            $where[] = 'p.current_stock > 0 AND p.current_stock <= p.min_stock_threshold';
        } elseif ($stockState === 'normal') {
            $where[] = 'p.current_stock > p.min_stock_threshold';
        }

        $whereSql = implode(' AND ', $where);

        // Total count for pagination
        $countStmt = $pdo->prepare("SELECT COUNT(*) AS total FROM products p WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        // Select fields strictly honoring RBAC cost confidentiality
        $costCols = $isAdmin
            ? 'p.purchase_price, p.weighted_avg_cost,'
            : '';

        $sql = "SELECT p.id, p.category_id, c.name AS category_name, p.sku, p.name, p.description,
                       p.unit_of_measure, {$costCols} p.selling_price, p.current_stock,
                       p.min_stock_threshold, p.safety_stock, p.reorder_lead_time_days,
                       p.track_batches, p.status, p.created_at, p.updated_at
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE {$whereSql}
                ORDER BY {$orderColumn} {$sortDir}, p.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll();

        // Inventory summary cards (Admin sees inventory_value; Staff does not)
        $sumSelect = $isAdmin
            ? "COALESCE(SUM(current_stock * weighted_avg_cost), 0) AS total_inventory_value,"
            : "";

        $sumStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS active_products,
                COALESCE(SUM(current_stock), 0) AS total_units,
                {$sumSelect}
                SUM(CASE WHEN current_stock > 0 AND current_stock <= min_stock_threshold THEN 1 ELSE 0 END) AS low_stock_count,
                SUM(CASE WHEN current_stock = 0 THEN 1 ELSE 0 END) AS out_of_stock_count
             FROM products
             WHERE organization_id = :org_id AND status = 'active'"
        );
        $sumStmt->execute([':org_id' => $orgId]);
        $summary = $sumStmt->fetch() ?: [];

        $setStmt = $pdo->prepare('SELECT currency_symbol FROM organization_settings WHERE organization_id = :org_id LIMIT 1');
        $setStmt->execute([':org_id' => $orgId]);
        $currencySymbol = (string) ($setStmt->fetch()['currency_symbol'] ?? '₹');

        return [
            'items'           => $items,
            'total'           => $total,
            'page'            => $page,
            'per_page'        => $perPage,
            'total_pages'     => max(1, (int) ceil($total / $perPage)),
            'currency_symbol' => $currencySymbol,
            'summary'         => $summary,
        ];
    }

    public static function getProductDetail(int $orgId, string $role, int $productId): ?array
    {
        $pdo = getDB();
        $isAdmin = ($role === 'admin');
        $costCols = $isAdmin ? 'p.purchase_price, p.weighted_avg_cost,' : '';

        $stmt = $pdo->prepare(
            "SELECT p.id, p.category_id, c.name AS category_name, p.sku, p.name, p.description,
                    p.unit_of_measure, {$costCols} p.selling_price, p.current_stock,
                    p.min_stock_threshold, p.safety_stock, p.reorder_lead_time_days,
                    p.track_batches, p.status, p.created_at, p.updated_at
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id AND p.organization_id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':id' => $productId, ':org_id' => $orgId]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }

        $batchCostCol = $isAdmin ? 'unit_cost,' : '';
        $batchStmt = $pdo->prepare(
            "SELECT id, batch_number, manufacture_date, expiry_date, quantity_received,
                    quantity_remaining, {$batchCostCol} status, received_at
             FROM product_batches
             WHERE product_id = :pid AND organization_id = :org_id
             ORDER BY expiry_date ASC, id DESC"
        );
        $batchStmt->execute([':pid' => $productId, ':org_id' => $orgId]);

        $txCostCol = $isAdmin ? 'st.unit_cost_snapshot,' : '';
        $txStmt = $pdo->prepare(
            "SELECT st.id, st.transaction_type, st.quantity_change, st.quantity_before,
                    st.quantity_after, {$txCostCol} st.reason, st.created_at,
                    u.full_name AS actor_name, pb.batch_number
             FROM stock_transactions st
             INNER JOIN users u ON u.id = st.user_id
             LEFT JOIN product_batches pb ON pb.id = st.batch_id
             WHERE st.product_id = :pid AND st.organization_id = :org_id
             ORDER BY st.created_at DESC, st.id DESC
             LIMIT 15"
        );
        $txStmt->execute([':pid' => $productId, ':org_id' => $orgId]);

        return [
            'product'      => $product,
            'batches'      => $batchStmt->fetchAll(),
            'transactions' => $txStmt->fetchAll(),
        ];
    }

    public static function createProduct(int $orgId, int $adminId, array $input): array
    {
        $categoryId = (int) ($input['category_id'] ?? 0);
        $name       = cleanString($input['name'] ?? '', 160);
        $sku        = strtoupper(cleanString($input['sku'] ?? '', 64));
        $desc       = cleanString($input['description'] ?? '', 2000);
        $uom        = cleanString($input['unit_of_measure'] ?? 'pcs', 30);

        $purchasePrice = (float) ($input['purchase_price'] ?? 0);
        $sellingPrice  = (float) ($input['selling_price'] ?? 0);
        $initialStock  = (float) ($input['initial_stock'] ?? 0);
        $minThreshold  = (float) ($input['min_stock_threshold'] ?? 10);
        $safetyStock   = (float) ($input['safety_stock'] ?? 5);
        $leadTimeRaw   = $input['reorder_lead_time_days'] ?? '';
        $leadTime      = ($leadTimeRaw === '' || $leadTimeRaw === null) ? null : max(0, (int) $leadTimeRaw);
        $trackBatches  = !empty($input['track_batches']) ? 1 : 0;

        $batchNumber = cleanString($input['batch_number'] ?? '', 80);
        $expiryDate  = cleanString($input['expiry_date'] ?? '', 20);

        if ($name === '' || $categoryId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Product name and category are required.'];
        }
        if ($uom === '') {
            $uom = 'pcs';
        }
        if ($purchasePrice < 0 || $sellingPrice < 0 || $initialStock < 0 || $minThreshold < 0 || $safetyStock < 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Prices, stock, and thresholds cannot be negative.'];
        }
        if ($expiryDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Expiry date must be in YYYY-MM-DD format.'];
        }

        $pdo = getDB();

        try {
            // Verify category belongs to this organization
            $catCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :cid AND organization_id = :org_id LIMIT 1');
            $catCheck->execute([':cid' => $categoryId, ':org_id' => $orgId]);
            if (!$catCheck->fetch()) {
                return ['success' => false, 'status' => 422, 'error' => 'Selected category does not belong to your organization.'];
            }

            if ($sku === '') {
                $sku = self::generateUniqueSku($orgId, $name);
            } else {
                $skuCheck = $pdo->prepare('SELECT id FROM products WHERE organization_id = :org_id AND sku = :sku LIMIT 1');
                $skuCheck->execute([':org_id' => $orgId, ':sku' => $sku]);
                if ($skuCheck->fetch()) {
                    return ['success' => false, 'status' => 409, 'error' => 'SKU already exists in your organization.'];
                }
            }

            $pdo->beginTransaction();

            // Insert with current_stock = 0 first; opening stock is applied via applyStockMovement()
            $stmt = $pdo->prepare(
                "INSERT INTO products
                    (organization_id, category_id, sku, name, description, unit_of_measure,
                     purchase_price, weighted_avg_cost, selling_price, current_stock,
                     min_stock_threshold, reorder_lead_time_days, safety_stock, track_batches, status)
                 VALUES
                    (:org_id, :cat_id, :sku, :name, :desc, :uom,
                     :p_price, :wac, :s_price, 0.00,
                     :min_thresh, :lead_time, :safety, :track_batches, 'active')"
            );
            $stmt->execute([
                ':org_id'        => $orgId,
                ':cat_id'        => $categoryId,
                ':sku'           => $sku,
                ':name'          => $name,
                ':desc'          => $desc !== '' ? $desc : null,
                ':uom'           => $uom,
                ':p_price'       => round($purchasePrice, 2),
                ':wac'           => round($purchasePrice, 2),
                ':s_price'       => round($sellingPrice, 2),
                ':min_thresh'    => round($minThreshold, 2),
                ':lead_time'     => $leadTime,
                ':safety'        => round($safetyStock, 2),
                ':track_batches' => $trackBatches,
            ]);
            $productId = (int) $pdo->lastInsertId();

            AuditLogService::record(
                $orgId,
                $adminId,
                'product_created',
                'product',
                $productId,
                null,
                ['sku' => $sku, 'name' => $name, 'selling_price' => $sellingPrice],
                $pdo
            );

            if ($initialStock > 0) {
                $moveRes = self::applyStockMovement([
                    'organization_id'  => $orgId,
                    'user_id'          => $adminId,
                    'product_id'       => $productId,
                    'transaction_type' => 'stock_in',
                    'quantity'         => $initialStock,
                    'unit_cost'        => $purchasePrice,
                    'batch_number'     => $batchNumber !== '' ? $batchNumber : null,
                    'expiry_date'      => $expiryDate !== '' ? $expiryDate : null,
                    'reference_type'   => 'opening_stock',
                    'reference_id'     => $productId,
                    'reason'           => 'Initial opening stock on product creation',
                ], $pdo);

                if (!$moveRes['success']) {
                    $pdo->rollBack();
                    return $moveRes;
                }
            }

            $pdo->commit();

            return [
                'success' => true,
                'status'  => 201,
                'message' => 'Product created successfully.',
                'data'    => ['id' => $productId, 'sku' => $sku],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise CreateProduct] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Unable to create product.'];
        }
    }

    public static function updateProduct(int $orgId, int $adminId, int $productId, array $input): array
    {
        $categoryId    = (int) ($input['category_id'] ?? 0);
        $name          = cleanString($input['name'] ?? '', 160);
        $sku           = strtoupper(cleanString($input['sku'] ?? '', 64));
        $desc          = cleanString($input['description'] ?? '', 2000);
        $uom           = cleanString($input['unit_of_measure'] ?? 'pcs', 30);
        $purchasePrice = (float) ($input['purchase_price'] ?? 0);
        $sellingPrice  = (float) ($input['selling_price'] ?? 0);
        $minThreshold  = (float) ($input['min_stock_threshold'] ?? 10);
        $safetyStock   = (float) ($input['safety_stock'] ?? 5);
        $leadTimeRaw   = $input['reorder_lead_time_days'] ?? '';
        $leadTime      = ($leadTimeRaw === '' || $leadTimeRaw === null) ? null : max(0, (int) $leadTimeRaw);
        $trackBatches  = !empty($input['track_batches']) ? 1 : 0;

        if ($productId <= 0 || $name === '' || $sku === '' || $categoryId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Product ID, SKU, name, and category are required.'];
        }
        if ($purchasePrice < 0 || $sellingPrice < 0 || $minThreshold < 0 || $safetyStock < 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Prices and thresholds cannot be negative.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare(
            'SELECT id, sku, name, purchase_price, selling_price, min_stock_threshold FROM products WHERE id = :id AND organization_id = :org_id LIMIT 1'
        );
        $find->execute([':id' => $productId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Product not found in your organization.'];
        }

        $catCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :cid AND organization_id = :org_id LIMIT 1');
        $catCheck->execute([':cid' => $categoryId, ':org_id' => $orgId]);
        if (!$catCheck->fetch()) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid category for your organization.'];
        }

        $skuCheck = $pdo->prepare('SELECT id FROM products WHERE organization_id = :org_id AND sku = :sku AND id <> :id LIMIT 1');
        $skuCheck->execute([':org_id' => $orgId, ':sku' => $sku, ':id' => $productId]);
        if ($skuCheck->fetch()) {
            return ['success' => false, 'status' => 409, 'error' => 'Another product already uses this SKU.'];
        }

        $upd = $pdo->prepare(
            "UPDATE products
             SET category_id = :cat_id, sku = :sku, name = :name, description = :desc,
                 unit_of_measure = :uom, purchase_price = :p_price, selling_price = :s_price,
                 min_stock_threshold = :min_thresh, reorder_lead_time_days = :lead_time,
                 safety_stock = :safety, track_batches = :track_batches
             WHERE id = :id AND organization_id = :org_id"
        );
        $upd->execute([
            ':cat_id'        => $categoryId,
            ':sku'           => $sku,
            ':name'          => $name,
            ':desc'          => $desc !== '' ? $desc : null,
            ':uom'           => $uom !== '' ? $uom : 'pcs',
            ':p_price'       => round($purchasePrice, 2),
            ':s_price'       => round($sellingPrice, 2),
            ':min_thresh'    => round($minThreshold, 2),
            ':lead_time'     => $leadTime,
            ':safety'        => round($safetyStock, 2),
            ':track_batches' => $trackBatches,
            ':id'            => $productId,
            ':org_id'        => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'product_updated',
            'product',
            $productId,
            ['sku' => $existing['sku'], 'name' => $existing['name'], 'selling_price' => $existing['selling_price']],
            ['sku' => $sku, 'name' => $name, 'selling_price' => round($sellingPrice, 2)],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Product updated successfully.'];
    }

    public static function setProductStatus(int $orgId, int $adminId, int $productId, string $status): array
    {
        if ($productId <= 0 || !in_array($status, ['active', 'inactive'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid product ID or status.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, status, name FROM products WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $productId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Product not found in your organization.'];
        }

        $upd = $pdo->prepare('UPDATE products SET status = :status WHERE id = :id AND organization_id = :org_id');
        $upd->execute([':status' => $status, ':id' => $productId, ':org_id' => $orgId]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'product_status_changed',
            'product',
            $productId,
            ['status' => $existing['status']],
            ['status' => $status],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Product status updated to ' . $status . '.'];
    }

    // =========================================================================
    // 3. SINGLE ATOMIC STOCK MUTATION ENGINE & LEDGER
    // =========================================================================

    /**
     * Public entry point for manual UI/API stock operations with role validation.
     */
    public static function recordManualMovement(int $orgId, int $userId, string $role, array $input): array
    {
        $type = cleanString($input['transaction_type'] ?? '', 30);
        $allowedTypes = ($role === 'admin') ? self::MANUAL_ADMIN_TYPES : self::MANUAL_STAFF_TYPES;

        if (!in_array($type, $allowedTypes, true)) {
            return [
                'success' => false,
                'status'  => 403,
                'error'   => 'You are not authorized to perform this stock operation.',
            ];
        }

        $productId   = (int) ($input['product_id'] ?? 0);
        $quantity    = (float) ($input['quantity'] ?? 0);
        $batchId     = !empty($input['batch_id']) ? (int) $input['batch_id'] : null;
        $batchNumber = cleanString($input['batch_number'] ?? '', 80);
        $expiryDate  = cleanString($input['expiry_date'] ?? '', 20);
        $reason      = cleanString($input['reason'] ?? '', 255);

        if ($productId <= 0 || $quantity <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid product and positive quantity (> 0) are required.'];
        }
        if (in_array($type, self::REASON_REQUIRED_TYPES, true) && $reason === '') {
            return ['success' => false, 'status' => 422, 'error' => 'A mandatory reason is required for damaged, lost, or adjustment operations.'];
        }
        if ($expiryDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Expiry date must be in YYYY-MM-DD format.'];
        }

        return self::applyStockMovement([
            'organization_id'  => $orgId,
            'user_id'          => $userId,
            'product_id'       => $productId,
            'batch_id'         => $batchId,
            'batch_number'     => $batchNumber !== '' ? $batchNumber : null,
            'expiry_date'      => $expiryDate !== '' ? $expiryDate : null,
            'transaction_type' => $type,
            'quantity'         => $quantity,
            'reference_type'   => 'manual',
            'reference_id'     => null,
            'reason'           => $reason !== '' ? $reason : null,
        ]);
    }

    /**
     * Core atomic stock mutation method.
     * Reused by manual operations now and by Purchases/Sales in Phases 05 & 06.
     */
    public static function applyStockMovement(array $params, ?PDO $externalPdo = null): array
    {
        $orgId      = (int) ($params['organization_id'] ?? 0);
        $userId     = (int) ($params['user_id'] ?? 0);
        $productId  = (int) ($params['product_id'] ?? 0);
        $type       = (string) ($params['transaction_type'] ?? '');
        $qty        = round((float) ($params['quantity'] ?? 0), 2);
        $batchId    = isset($params['batch_id']) && $params['batch_id'] !== null ? (int) $params['batch_id'] : null;
        $batchNum   = isset($params['batch_number']) ? cleanString($params['batch_number'], 80) : '';
        $expiryDate = isset($params['expiry_date']) && $params['expiry_date'] !== '' ? (string) $params['expiry_date'] : null;
        $mfgDate    = isset($params['manufacture_date']) && $params['manufacture_date'] !== '' ? (string) $params['manufacture_date'] : null;
        $refType    = isset($params['reference_type']) ? cleanString($params['reference_type'], 40) : null;
        $refId      = isset($params['reference_id']) && $params['reference_id'] !== null ? (int) $params['reference_id'] : null;
        $reason     = isset($params['reason']) && $params['reason'] !== '' ? cleanString($params['reason'], 255) : null;
        $updateWac  = !empty($params['recalculate_wac']);
        $unitCostIn = isset($params['unit_cost']) ? round((float) $params['unit_cost'], 2) : null;

        $isPositive = in_array($type, self::POSITIVE_TYPES, true);
        $isNegative = in_array($type, self::NEGATIVE_TYPES, true);

        if ($orgId <= 0 || $userId <= 0 || $productId <= 0 || $qty <= 0 || (!$isPositive && !$isNegative)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid stock movement parameters.'];
        }

        $pdo = $externalPdo ?? getDB();
        $ownsTx = ($externalPdo === null);

        try {
            if ($ownsTx) {
                $pdo->beginTransaction();
            }

            // Lock product row for concurrency safety
            $lockStmt = $pdo->prepare(
                "SELECT id, name, current_stock, weighted_avg_cost, purchase_price, track_batches, status
                 FROM products
                 WHERE id = :id AND organization_id = :org_id
                 FOR UPDATE"
            );
            $lockStmt->execute([':id' => $productId, ':org_id' => $orgId]);
            $product = $lockStmt->fetch();

            if (!$product) {
                if ($ownsTx) $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Product not found in your organization.'];
            }
            if ($product['status'] !== 'active') {
                if ($ownsTx) $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Cannot move stock for an inactive product.'];
            }

            $before = round((float) $product['current_stock'], 2);
            $delta  = $isPositive ? $qty : -$qty;
            $after  = round($before + $delta, 2);

            if ($after < 0) {
                if ($ownsTx) $pdo->rollBack();
                return [
                    'success' => false,
                    'status'  => 400,
                    'error'   => "Insufficient stock for {$product['name']}. Available: {$before}, requested deduction: {$qty}.",
                ];
            }

            // Batch handling inside the same transaction
            $effectiveBatchId = $batchId;
            if ($isPositive && $batchNum !== '') {
                $bFind = $pdo->prepare(
                    "SELECT id, quantity_received, quantity_remaining
                     FROM product_batches
                     WHERE organization_id = :org_id AND product_id = :pid AND batch_number = :bnum
                     LIMIT 1 FOR UPDATE"
                );
                $bFind->execute([':org_id' => $orgId, ':pid' => $productId, ':bnum' => $batchNum]);
                $existingBatch = $bFind->fetch();

                $batchCost = $unitCostIn ?? (float) $product['weighted_avg_cost'];
                if ($existingBatch) {
                    $effectiveBatchId = (int) $existingBatch['id'];
                    $newRem = round((float) $existingBatch['quantity_remaining'] + $qty, 2);
                    $newRec = round((float) $existingBatch['quantity_received'] + $qty, 2);
                    $bUpd = $pdo->prepare(
                        "UPDATE product_batches
                         SET quantity_received = :rec, quantity_remaining = :rem, status = 'active'
                         WHERE id = :id AND organization_id = :org_id"
                    );
                    $bUpd->execute([':rec' => $newRec, ':rem' => $newRem, ':id' => $effectiveBatchId, ':org_id' => $orgId]);
                } else {
                    $bIns = $pdo->prepare(
                        "INSERT INTO product_batches
                            (organization_id, product_id, batch_number, manufacture_date, expiry_date,
                             quantity_received, quantity_remaining, unit_cost, status)
                         VALUES
                            (:org_id, :pid, :bnum, :mfg, :exp, :rec, :rem, :cost, 'active')"
                    );
                    $bIns->execute([
                        ':org_id' => $orgId,
                        ':pid'    => $productId,
                        ':bnum'   => $batchNum,
                        ':mfg'    => $mfgDate,
                        ':exp'    => $expiryDate,
                        ':rec'    => $qty,
                        ':rem'    => $qty,
                        ':cost'   => round($batchCost, 2),
                    ]);
                    $effectiveBatchId = (int) $pdo->lastInsertId();
                }
            } elseif ($effectiveBatchId !== null) {
                $bLock = $pdo->prepare(
                    "SELECT id, batch_number, quantity_remaining
                     FROM product_batches
                     WHERE id = :bid AND organization_id = :org_id AND product_id = :pid
                     LIMIT 1 FOR UPDATE"
                );
                $bLock->execute([':bid' => $effectiveBatchId, ':org_id' => $orgId, ':pid' => $productId]);
                $batchRow = $bLock->fetch();

                if (!$batchRow) {
                    if ($ownsTx) $pdo->rollBack();
                    return ['success' => false, 'status' => 404, 'error' => 'Selected batch not found for this product.'];
                }

                $newBatchRem = round((float) $batchRow['quantity_remaining'] + $delta, 2);
                if ($newBatchRem < 0) {
                    if ($ownsTx) $pdo->rollBack();
                    return [
                        'success' => false,
                        'status'  => 400,
                        'error'   => "Insufficient batch stock in {$batchRow['batch_number']} (Available: {$batchRow['quantity_remaining']}).",
                    ];
                }

                $newBatchStatus = $newBatchRem == 0.0 ? 'depleted' : 'active';
                $bUpd = $pdo->prepare(
                    "UPDATE product_batches SET quantity_remaining = :rem, status = :status
                     WHERE id = :id AND organization_id = :org_id"
                );
                $bUpd->execute([
                    ':rem'    => $newBatchRem,
                    ':status' => $newBatchStatus,
                    ':id'     => $effectiveBatchId,
                    ':org_id' => $orgId,
                ]);
            }

            // Calculate Weighted Average Cost ONLY on confirmed purchase_in (or explicit flag)
            $oldWac = round((float) $product['weighted_avg_cost'], 2);
            $newWac = $oldWac;
            $newPurchasePrice = round((float) $product['purchase_price'], 2);

            if ($updateWac && $isPositive && $unitCostIn !== null && $after > 0) {
                $newWac = round((($before * $oldWac) + ($qty * $unitCostIn)) / $after, 2);
                $newPurchasePrice = $unitCostIn;
            }

            $costSnapshot = $unitCostIn ?? $newWac;

            // Update product stock exactly once
            $prodUpd = $pdo->prepare(
                "UPDATE products
                 SET current_stock = :after, weighted_avg_cost = :wac, purchase_price = :p_price
                 WHERE id = :id AND organization_id = :org_id"
            );
            $prodUpd->execute([
                ':after'   => $after,
                ':wac'     => $newWac,
                ':p_price' => $newPurchasePrice,
                ':id'      => $productId,
                ':org_id'  => $orgId,
            ]);

            // Append immutable stock_transactions row
            $txIns = $pdo->prepare(
                "INSERT INTO stock_transactions
                    (organization_id, product_id, batch_id, user_id, transaction_type,
                     quantity_change, quantity_before, quantity_after, unit_cost_snapshot,
                     reference_type, reference_id, reason)
                 VALUES
                    (:org_id, :pid, :bid, :uid, :type,
                     :chg, :before, :after, :cost_snap,
                     :ref_type, :ref_id, :reason)"
            );
            $txIns->execute([
                ':org_id'    => $orgId,
                ':pid'       => $productId,
                ':bid'       => $effectiveBatchId,
                ':uid'       => $userId,
                ':type'      => $type,
                ':chg'       => $delta,
                ':before'    => $before,
                ':after'     => $after,
                ':cost_snap' => $costSnapshot,
                ':ref_type'  => $refType,
                ':ref_id'    => $refId,
                ':reason'    => $reason,
            ]);
            $txId = (int) $pdo->lastInsertId();

            AuditLogService::record(
                $orgId,
                $userId,
                'stock_' . $type,
                'product',
                $productId,
                ['current_stock' => $before],
                ['current_stock' => $after, 'quantity_change' => $delta, 'reason' => $reason],
                $pdo
            );

            if ($ownsTx) {
                $pdo->commit();
            }

            return [
                'success' => true,
                'status'  => 200,
                'message' => 'Stock updated successfully.',
                'data'    => [
                    'transaction_id'  => $txId,
                    'batch_id'        => $effectiveBatchId,
                    'quantity_before' => $before,
                    'quantity_after'  => $after,
                    'unit_cost_used'  => $costSnapshot,
                ],
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise StockMovement] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Stock transaction failed and was safely rolled back.'];
        }
    }

    // =========================================================================
    // 4. BATCHES & STOCK TRANSACTION HISTORY
    // =========================================================================

    public static function listBatches(int $orgId, string $role, ?int $productId = null): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');
        $costCol = $isAdmin ? 'pb.unit_cost,' : '';

        $sql = "SELECT pb.id, pb.product_id, p.sku, p.name AS product_name, pb.batch_number,
                       pb.manufacture_date, pb.expiry_date, pb.quantity_received,
                       pb.quantity_remaining, {$costCol} pb.status, pb.received_at,
                       CASE WHEN pb.expiry_date IS NOT NULL THEN DATEDIFF(pb.expiry_date, CURDATE()) ELSE NULL END AS days_to_expiry
                FROM product_batches pb
                INNER JOIN products p ON p.id = pb.product_id
                WHERE pb.organization_id = :org_id";
        $params = [':org_id' => $orgId];

        if ($productId !== null && $productId > 0) {
            $sql .= ' AND pb.product_id = :pid';
            $params[':pid'] = $productId;
        }

        $sql .= ' ORDER BY pb.expiry_date IS NULL ASC, pb.expiry_date ASC, pb.id DESC LIMIT 100';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function listStockTransactions(int $orgId, string $role, array $filters = []): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');

        $productId = (int) ($filters['product_id'] ?? 0);
        $type      = cleanString($filters['transaction_type'] ?? '', 30);
        $page      = max(1, (int) ($filters['page'] ?? 1));
        $perPage   = min(50, max(10, (int) ($filters['per_page'] ?? 15)));
        $offset    = ($page - 1) * $perPage;

        $where  = ['st.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if ($productId > 0) {
            $where[] = 'st.product_id = :pid';
            $params[':pid'] = $productId;
        }
        if ($type !== '' && (in_array($type, self::POSITIVE_TYPES, true) || in_array($type, self::NEGATIVE_TYPES, true))) {
            $where[] = 'st.transaction_type = :type';
            $params[':type'] = $type;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) AS total FROM stock_transactions st WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $costCol = $isAdmin ? 'st.unit_cost_snapshot,' : '';
        $sql = "SELECT st.id, st.product_id, p.sku, p.name AS product_name, p.unit_of_measure,
                       pb.batch_number, st.transaction_type, st.quantity_change,
                       st.quantity_before, st.quantity_after, {$costCol}
                       st.reference_type, st.reference_id, st.reason, st.created_at,
                       u.full_name AS actor_name
                FROM stock_transactions st
                INNER JOIN products p ON p.id = st.product_id
                INNER JOIN users u ON u.id = st.user_id
                LEFT JOIN product_batches pb ON pb.id = st.batch_id
                WHERE {$whereSql}
                ORDER BY st.created_at DESC, st.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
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
}
