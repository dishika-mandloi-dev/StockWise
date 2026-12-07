<?php
/**
 * services/SaleService.php
 *
 * Customer directory, Multi-Product POS Sales & Billing, Historical Cost Snapshots,
 * Gross Profit calculation, and Validated Sales Returns.
 *
 * Integrity & Security guarantees:
 *  - Server-side authoritative selling prices & weighted_avg_cost snapshots
 *  - Reuses InventoryService::applyStockMovement(..., $pdo) inside one atomic transaction
 *  - Prevents negative stock, concurrent overselling, duplicate submissions, and excessive returns
 *  - Strictly hides total_cost, gross_profit, unit_cost_snapshot & line_profit from Staff
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';
require_once __DIR__ . '/InventoryService.php';

final class SaleService
{
    /** @var array<string, bool> Tracks used submit tokens inside single-process/CLI execution */
    private static array $localUsedTokens = [];

    // =========================================================================
    // 1. CUSTOMER MANAGEMENT (Walk-In Supported via NULL customer_id)
    // =========================================================================

    public static function listCustomers(int $orgId, string $search = ''): array
    {
        $pdo = getDB();
        $search = cleanString($search, 120);

        $where  = ['c.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if ($search !== '') {
            $where[] = '(c.name LIKE :s_name OR c.phone LIKE :s_phone OR c.email LIKE :s_email)';
            $like = '%' . $search . '%';
            $params[':s_name']  = $like;
            $params[':s_phone'] = $like;
            $params[':s_email'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT c.id, c.name, c.phone, c.email, c.address, c.created_at,
                       COUNT(s.id) AS invoice_count,
                       COALESCE(SUM(s.total_amount), 0) AS total_spent
                FROM customers c
                LEFT JOIN sales s
                  ON s.customer_id = c.id AND s.organization_id = c.organization_id AND s.status <> 'returned'
                WHERE {$whereSql}
                GROUP BY c.id
                ORDER BY c.name ASC
                LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function createCustomer(int $orgId, int $userId, array $input): array
    {
        $name    = cleanString($input['name'] ?? '', 150);
        $phone   = cleanString($input['phone'] ?? '', 30);
        $email   = strtolower(cleanString($input['email'] ?? '', 150));
        $address = cleanString($input['address'] ?? '', 500);

        if ($name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Customer name is required.'];
        }
        if ($email !== '' && !isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Please enter a valid customer email address.'];
        }

        $pdo = getDB();
        $stmt = $pdo->prepare(
            "INSERT INTO customers (organization_id, name, phone, email, address)
             VALUES (:org_id, :name, :phone, :email, :address)"
        );
        $stmt->execute([
            ':org_id'  => $orgId,
            ':name'    => $name,
            ':phone'   => $phone !== '' ? $phone : null,
            ':email'   => $email !== '' ? $email : null,
            ':address' => $address !== '' ? $address : null,
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogService::record($orgId, $userId, 'customer_created', 'customer', $id, null, ['name' => $name], $pdo);

        return [
            'success' => true,
            'status'  => 201,
            'message' => 'Customer added successfully.',
            'data'    => ['id' => $id, 'name' => $name],
        ];
    }

    public static function updateCustomer(int $orgId, int $userId, int $customerId, array $input): array
    {
        $name    = cleanString($input['name'] ?? '', 150);
        $phone   = cleanString($input['phone'] ?? '', 30);
        $email   = strtolower(cleanString($input['email'] ?? '', 150));
        $address = cleanString($input['address'] ?? '', 500);

        if ($customerId <= 0 || $name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid customer ID and name are required.'];
        }
        if ($email !== '' && !isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid email address.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, name FROM customers WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $customerId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Customer not found in your organization.'];
        }

        $upd = $pdo->prepare(
            "UPDATE customers SET name = :name, phone = :phone, email = :email, address = :address
             WHERE id = :id AND organization_id = :org_id"
        );
        $upd->execute([
            ':name'    => $name,
            ':phone'   => $phone !== '' ? $phone : null,
            ':email'   => $email !== '' ? $email : null,
            ':address' => $address !== '' ? $address : null,
            ':id'      => $customerId,
            ':org_id'  => $orgId,
        ]);

        AuditLogService::record($orgId, $userId, 'customer_updated', 'customer', $customerId, ['name' => $existing['name']], ['name' => $name], $pdo);

        return ['success' => true, 'status' => 200, 'message' => 'Customer updated.'];
    }

    // =========================================================================
    // 2. MULTI-PRODUCT SALE & INVOICE GENERATION
    // =========================================================================

    private static function generateSequentialNumber(PDO $pdo, string $table, string $column, string $prefix, int $orgId): string
    {
        $ymPrefix = $prefix . '-' . date('Ym') . '-';
        $stmt = $pdo->prepare(
            "SELECT {$column} AS code
             FROM {$table}
             WHERE organization_id = :org_id AND {$column} LIKE :prefix
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([
            ':org_id' => $orgId,
            ':prefix' => $ymPrefix . '%',
        ]);
        $last = $stmt->fetch();

        $nextSeq = 1;
        if ($last && !empty($last['code'])) {
            $parts = explode('-', (string) $last['code']);
            $tail  = (int) end($parts);
            if ($tail > 0) {
                $nextSeq = $tail + 1;
            }
        }

        return $ymPrefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    private static function claimSubmitToken(string $token): bool
    {
        if ($token === '') {
            return true;
        }
        if (isset(self::$localUsedTokens[$token])) {
            return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $used = $_SESSION['used_sale_tokens'] ?? [];
            if (is_array($used) && in_array($token, $used, true)) {
                return false;
            }
        }
        return true;
    }

    private static function markSubmitTokenUsed(string $token): void
    {
        if ($token === '') {
            return;
        }
        self::$localUsedTokens[$token] = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $used = $_SESSION['used_sale_tokens'] ?? [];
            if (!is_array($used)) {
                $used = [];
            }
            $used[] = $token;
            // Keep bounded memory
            if (count($used) > 30) {
                $used = array_slice($used, -30);
            }
            $_SESSION['used_sale_tokens'] = $used;
        }
    }

    /**
     * Create a multi-product sale inside a single atomic PDO transaction.
     * Server-side authoritative pricing + unit_cost_snapshot + stock deduction.
     */
    public static function createSale(int $orgId, int $userId, array $input): array
    {
        $submitToken = cleanString($input['submit_token'] ?? '', 80);
        if (!self::claimSubmitToken($submitToken)) {
            return [
                'success' => false,
                'status'  => 409,
                'error'   => 'Duplicate sale submission detected. This invoice was already processed.',
            ];
        }

        $customerId    = !empty($input['customer_id']) ? (int) $input['customer_id'] : null;
        $walkinName    = cleanString($input['walkin_customer_name'] ?? '', 120);
        $paymentMethod = cleanString($input['payment_method'] ?? 'cash', 30);
        $invoiceDisc   = round((float) ($input['discount_amount'] ?? 0), 2);
        $taxAmount     = round((float) ($input['tax_amount'] ?? 0), 2);
        $notes         = cleanString($input['notes'] ?? '', 1000);
        $rawItems      = $input['items'] ?? [];

        if (!in_array($paymentMethod, ['cash', 'card', 'upi', 'bank_transfer', 'credit'], true)) {
            $paymentMethod = 'cash';
        }
        if ($invoiceDisc < 0 || $taxAmount < 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Discount and tax amounts cannot be negative.'];
        }
        if (!is_array($rawItems) || count($rawItems) === 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Please add at least one product to the bill.'];
        }

        $pdo = getDB();

        try {
            if ($customerId !== null) {
                $custStmt = $pdo->prepare('SELECT id FROM customers WHERE id = :cid AND organization_id = :org_id LIMIT 1');
                $custStmt->execute([':cid' => $customerId, ':org_id' => $orgId]);
                if (!$custStmt->fetch()) {
                    return ['success' => false, 'status' => 422, 'error' => 'Selected customer does not belong to your organization.'];
                }
                $walkinName = '';
            } elseif ($walkinName === '') {
                $walkinName = 'Walk-in Customer';
            }

            $pdo->beginTransaction();

            $invoiceNumber = self::generateSequentialNumber($pdo, 'sales', 'invoice_number', 'INV', $orgId);

            // Insert header initially with 0 totals; update after locked item calculations
            $saleIns = $pdo->prepare(
                "INSERT INTO sales
                    (organization_id, customer_id, walkin_customer_name, created_by, invoice_number,
                     sale_date, subtotal, discount_amount, tax_amount, total_amount, total_cost,
                     gross_profit, payment_method, status, notes)
                 VALUES
                    (:org_id, :cust_id, :walkin, :uid, :inv_no,
                     NOW(), 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, :pm, 'completed', :notes)"
            );
            $saleIns->execute([
                ':org_id'  => $orgId,
                ':cust_id' => $customerId,
                ':walkin'  => $walkinName !== '' ? $walkinName : null,
                ':uid'     => $userId,
                ':inv_no'  => $invoiceNumber,
                ':pm'      => $paymentMethod,
                ':notes'   => $notes !== '' ? $notes : null,
            ]);
            $saleId = (int) $pdo->lastInsertId();

            $prodPriceStmt = $pdo->prepare(
                'SELECT selling_price, weighted_avg_cost FROM products WHERE id = :pid AND organization_id = :org_id LIMIT 1'
            );
            $itemIns = $pdo->prepare(
                "INSERT INTO sale_items
                    (organization_id, sale_id, product_id, batch_id, quantity, returned_quantity,
                     unit_selling_price, unit_cost_snapshot, discount_amount, line_total, line_profit)
                 VALUES
                    (:org_id, :sale_id, :pid, :bid, :qty, 0.00, :sell_price, :cost_snap, :disc, :line_total, :line_profit)"
            );

            $subtotal  = 0.00;
            $totalCost = 0.00;

            foreach ($rawItems as $idx => $raw) {
                $pid      = (int) ($raw['product_id'] ?? 0);
                $qty      = round((float) ($raw['quantity'] ?? 0), 2);
                $batchId  = !empty($raw['batch_id']) ? (int) $raw['batch_id'] : null;
                $lineDisc = round((float) ($raw['discount_amount'] ?? 0), 2);

                if ($pid <= 0 || $qty <= 0 || $lineDisc < 0) {
                    $pdo->rollBack();
                    return ['success' => false, 'status' => 422, 'error' => 'Item #' . ($idx + 1) . ': valid product, positive quantity, and non-negative discount are required.'];
                }

                // Deduct stock atomically via InventoryService (locks product row FOR UPDATE!)
                $moveRes = InventoryService::applyStockMovement([
                    'organization_id'  => $orgId,
                    'user_id'          => $userId,
                    'product_id'       => $pid,
                    'batch_id'         => $batchId,
                    'transaction_type' => 'sale_out',
                    'quantity'         => $qty,
                    'reference_type'   => 'sale',
                    'reference_id'     => $saleId,
                    'reason'           => 'Sale invoice ' . $invoiceNumber,
                ], $pdo);

                if (!$moveRes['success']) {
                    $pdo->rollBack();
                    return $moveRes;
                }

                // Read authoritative server selling_price & locked WAC snapshot
                $prodPriceStmt->execute([':pid' => $pid, ':org_id' => $orgId]);
                $prodRow = $prodPriceStmt->fetch();
                $sellingPrice     = round((float) ($prodRow['selling_price'] ?? 0), 2);
                $unitCostSnapshot = round((float) ($moveRes['data']['unit_cost_used'] ?? ($prodRow['weighted_avg_cost'] ?? 0)), 2);

                $grossLine = round($qty * $sellingPrice, 2);
                if ($lineDisc > $grossLine) {
                    $pdo->rollBack();
                    return ['success' => false, 'status' => 422, 'error' => 'Item #' . ($idx + 1) . ': discount exceeds item subtotal.'];
                }

                $lineTotal  = round($grossLine - $lineDisc, 2);
                $lineCost   = round($qty * $unitCostSnapshot, 2);
                $lineProfit = round($lineTotal - $lineCost, 2);

                $itemIns->execute([
                    ':org_id'      => $orgId,
                    ':sale_id'     => $saleId,
                    ':pid'         => $pid,
                    ':bid'         => $moveRes['data']['batch_id'] ?? $batchId,
                    ':qty'         => $qty,
                    ':sell_price'  => $sellingPrice,
                    ':cost_snap'   => $unitCostSnapshot,
                    ':disc'        => $lineDisc,
                    ':line_total'  => $lineTotal,
                    ':line_profit' => $lineProfit,
                ]);

                $subtotal  = round($subtotal + $lineTotal, 2);
                $totalCost = round($totalCost + $lineCost, 2);
            }

            if ($invoiceDisc > $subtotal) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 422, 'error' => 'Invoice discount cannot exceed subtotal.'];
            }

            $totalAmount = round($subtotal - $invoiceDisc + $taxAmount, 2);
            $grossProfit = round(($subtotal - $invoiceDisc) - $totalCost, 2);

            $saleUpd = $pdo->prepare(
                "UPDATE sales
                 SET subtotal = :sub, discount_amount = :disc, tax_amount = :tax,
                     total_amount = :total, total_cost = :cost, gross_profit = :profit
                 WHERE id = :id AND organization_id = :org_id"
            );
            $saleUpd->execute([
                ':sub'    => $subtotal,
                ':disc'   => $invoiceDisc,
                ':tax'    => $taxAmount,
                ':total'  => $totalAmount,
                ':cost'   => $totalCost,
                ':profit' => $grossProfit,
                ':id'     => $saleId,
                ':org_id' => $orgId,
            ]);

            AuditLogService::record(
                $orgId,
                $userId,
                'sale_created',
                'sale',
                $saleId,
                null,
                ['invoice_number' => $invoiceNumber, 'total_amount' => $totalAmount, 'payment_method' => $paymentMethod],
                $pdo
            );

            $pdo->commit();
            self::markSubmitTokenUsed($submitToken);

            return [
                'success' => true,
                'status'  => 201,
                'message' => "Invoice {$invoiceNumber} created successfully.",
                'data'    => [
                    'id'             => $saleId,
                    'invoice_number' => $invoiceNumber,
                    'total_amount'   => $totalAmount,
                ],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise CreateSale] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Sale failed and was rolled back cleanly.'];
        }
    }

    // =========================================================================
    // 3. SALES HISTORY, SUMMARIES & INVOICE DETAIL (RBAC-FILTERED)
    // =========================================================================

    public static function listSales(int $orgId, int $userId, string $role, array $filters = []): array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');

        $search   = cleanString($filters['search'] ?? '', 100);
        $status   = cleanString($filters['status'] ?? '', 30);
        $fromDate = cleanString($filters['from_date'] ?? '', 20);
        $toDate   = cleanString($filters['to_date'] ?? '', 20);
        $page     = max(1, (int) ($filters['page'] ?? 1));
        $perPage  = min(50, max(10, (int) ($filters['per_page'] ?? 12)));
        $offset   = ($page - 1) * $perPage;

        $where  = ['s.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        // Staff sees ONLY their own sales
        if (!$isAdmin) {
            $where[] = 's.created_by = :uid';
            $params[':uid'] = $userId;
        }

        if (in_array($status, ['completed', 'partially_returned', 'returned'], true)) {
            $where[] = 's.status = :status';
            $params[':status'] = $status;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
            $where[] = 'DATE(s.sale_date) >= :from_date';
            $params[':from_date'] = $fromDate;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
            $where[] = 'DATE(s.sale_date) <= :to_date';
            $params[':to_date'] = $toDate;
        }
        if ($search !== '') {
            $where[] = '(s.invoice_number LIKE :s_inv OR s.walkin_customer_name LIKE :s_walkin OR c.name LIKE :s_cust)';
            $like = '%' . $search . '%';
            $params[':s_inv']    = $like;
            $params[':s_walkin'] = $like;
            $params[':s_cust']   = $like;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $profitCols = $isAdmin ? 's.total_cost, s.gross_profit,' : '';

        $sql = "SELECT s.id, s.invoice_number, s.sale_date, s.customer_id,
                       COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer') AS customer_display,
                       s.subtotal, s.discount_amount, s.tax_amount, s.total_amount, {$profitCols}
                       s.payment_method, s.status, u.full_name AS cashier_name,
                       (SELECT COUNT(*) FROM sale_items si WHERE si.sale_id = s.id) AS item_count
                FROM sales s
                LEFT JOIN customers c ON c.id = s.customer_id
                INNER JOIN users u ON u.id = s.created_by
                WHERE {$whereSql}
                ORDER BY s.sale_date DESC, s.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        // Summary KPIs (Admin gets org-wide + profit; Staff gets personal revenue only)
        $sumWhere  = 'organization_id = :org_id AND status <> \'returned\'';
        $sumParams = [':org_id' => $orgId];
        if (!$isAdmin) {
            $sumWhere .= ' AND created_by = :uid';
            $sumParams[':uid'] = $userId;
        }

        $sumProfitSelect = $isAdmin
            ? "COALESCE(SUM(CASE WHEN YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) THEN gross_profit ELSE 0 END), 0) AS monthly_gross_profit,"
            : "";

        $sumStmt = $pdo->prepare(
            "SELECT
                COUNT(CASE WHEN DATE(sale_date) = CURDATE() THEN 1 END) AS today_count,
                COALESCE(SUM(CASE WHEN DATE(sale_date) = CURDATE() THEN total_amount ELSE 0 END), 0) AS today_sales,
                COUNT(CASE WHEN YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) THEN 1 END) AS monthly_count,
                {$sumProfitSelect}
                COALESCE(SUM(CASE WHEN YEAR(sale_date) = YEAR(CURDATE()) AND MONTH(sale_date) = MONTH(CURDATE()) THEN total_amount ELSE 0 END), 0) AS monthly_sales
             FROM sales
             WHERE {$sumWhere}"
        );
        $sumStmt->execute($sumParams);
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

    public static function getSaleDetail(int $orgId, int $userId, string $role, int $saleId): ?array
    {
        $pdo     = getDB();
        $isAdmin = ($role === 'admin');
        $profitCols = $isAdmin ? 's.total_cost, s.gross_profit,' : '';

        $sql = "SELECT s.id, s.organization_id, s.customer_id, s.walkin_customer_name,
                       s.created_by, s.invoice_number, s.sale_date, s.subtotal,
                       s.discount_amount, s.tax_amount, s.total_amount, {$profitCols}
                       s.payment_method, s.status, s.notes, s.created_at,
                       COALESCE(c.name, s.walkin_customer_name, 'Walk-in Customer') AS customer_display,
                       c.phone AS customer_phone, c.email AS customer_email, c.address AS customer_address,
                       u.full_name AS cashier_name,
                       o.name AS org_name, o.address AS org_address, o.phone AS org_phone, o.email AS org_email
                FROM sales s
                LEFT JOIN customers c ON c.id = s.customer_id
                INNER JOIN users u ON u.id = s.created_by
                INNER JOIN organizations o ON o.id = s.organization_id
                WHERE s.id = :id AND s.organization_id = :org_id";

        $params = [':id' => $saleId, ':org_id' => $orgId];
        if (!$isAdmin) {
            $sql .= ' AND s.created_by = :uid';
            $params[':uid'] = $userId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $sale = $stmt->fetch();
        if (!$sale) {
            return null;
        }

        $itemCostCols = $isAdmin ? 'si.unit_cost_snapshot, si.line_profit,' : '';
        $itemsStmt = $pdo->prepare(
            "SELECT si.id, si.product_id, p.sku, p.name AS product_name, p.unit_of_measure,
                    si.batch_id, pb.batch_number, si.quantity, si.returned_quantity,
                    (si.quantity - si.returned_quantity) AS returnable_quantity,
                    si.unit_selling_price, {$itemCostCols} si.discount_amount, si.line_total
             FROM sale_items si
             INNER JOIN products p ON p.id = si.product_id
             LEFT JOIN product_batches pb ON pb.id = si.batch_id
             WHERE si.sale_id = :sid AND si.organization_id = :org_id
             ORDER BY si.id ASC"
        );
        $itemsStmt->execute([':sid' => $saleId, ':org_id' => $orgId]);

        $retStmt = $pdo->prepare(
            "SELECT sr.id, sr.return_number, sr.return_date, sr.reason, sr.total_refund, u.full_name AS processed_by_name
             FROM sales_returns sr
             INNER JOIN users u ON u.id = sr.processed_by
             WHERE sr.sale_id = :sid AND sr.organization_id = :org_id
             ORDER BY sr.return_date DESC"
        );
        $retStmt->execute([':sid' => $saleId, ':org_id' => $orgId]);

        $setStmt = $pdo->prepare('SELECT currency_symbol FROM organization_settings WHERE organization_id = :org_id LIMIT 1');
        $setStmt->execute([':org_id' => $orgId]);
        $currencySymbol = (string) ($setStmt->fetch()['currency_symbol'] ?? '₹');

        return [
            'sale'            => $sale,
            'items'           => $itemsStmt->fetchAll(),
            'returns'         => $retStmt->fetchAll(),
            'currency_symbol' => $currencySymbol,
        ];
    }

    // =========================================================================
    // 4. VALIDATED SALES RETURNS (Admin-Only, Reference Original Sale)
    // =========================================================================

    public static function processReturn(int $orgId, int $adminId, array $input): array
    {
        $saleId   = (int) ($input['sale_id'] ?? 0);
        $reason   = cleanString($input['reason'] ?? '', 255);
        $rawItems = $input['items'] ?? [];

        if ($saleId <= 0 || $reason === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Sale ID and return reason are required.'];
        }
        if (!is_array($rawItems) || count($rawItems) === 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Select at least one item to return.'];
        }

        $pdo = getDB();

        try {
            $pdo->beginTransaction();

            $saleLock = $pdo->prepare(
                "SELECT id, invoice_number, status
                 FROM sales
                 WHERE id = :id AND organization_id = :org_id
                 FOR UPDATE"
            );
            $saleLock->execute([':id' => $saleId, ':org_id' => $orgId]);
            $sale = $saleLock->fetch();

            if (!$sale) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Original sale invoice not found in your organization.'];
            }
            if ($sale['status'] === 'returned') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'This invoice has already been fully returned.'];
            }

            $returnNumber = self::generateSequentialNumber($pdo, 'sales_returns', 'return_number', 'RET', $orgId);

            $retIns = $pdo->prepare(
                "INSERT INTO sales_returns (organization_id, sale_id, processed_by, return_number, return_date, reason, total_refund)
                 VALUES (:org_id, :sale_id, :uid, :rnum, NOW(), :reason, 0.00)"
            );
            $retIns->execute([
                ':org_id'  => $orgId,
                ':sale_id' => $saleId,
                ':uid'     => $adminId,
                ':rnum'    => $returnNumber,
                ':reason'  => $reason,
            ]);
            $returnId = (int) $pdo->lastInsertId();

            $itemLockStmt = $pdo->prepare(
                "SELECT id, product_id, batch_id, quantity, returned_quantity, unit_cost_snapshot, line_total
                 FROM sale_items
                 WHERE id = :si_id AND sale_id = :sale_id AND organization_id = :org_id
                 FOR UPDATE"
            );
            $itemUpdStmt = $pdo->prepare(
                "UPDATE sale_items SET returned_quantity = :ret_qty WHERE id = :id AND organization_id = :org_id"
            );
            $retItemIns = $pdo->prepare(
                "INSERT INTO sales_return_items
                    (organization_id, sales_return_id, sale_item_id, product_id, batch_id, quantity, refund_amount, restocked)
                 VALUES
                    (:org_id, :ret_id, :si_id, :pid, :bid, :qty, :refund, :restocked)"
            );

            $totalRefund = 0.00;
            $processedCount = 0;

            foreach ($rawItems as $raw) {
                $saleItemId = (int) ($raw['sale_item_id'] ?? 0);
                $retQty     = round((float) ($raw['quantity'] ?? 0), 2);
                $restock    = array_key_exists('restocked', $raw) ? (!empty($raw['restocked']) ? 1 : 0) : 1;

                if ($retQty <= 0) {
                    continue;
                }

                $itemLockStmt->execute([
                    ':si_id'   => $saleItemId,
                    ':sale_id' => $saleId,
                    ':org_id'  => $orgId,
                ]);
                $si = $itemLockStmt->fetch();

                if (!$si) {
                    $pdo->rollBack();
                    return ['success' => false, 'status' => 422, 'error' => 'Invalid sale item referenced for return.'];
                }

                $soldQty       = round((float) $si['quantity'], 2);
                $alreadyRet    = round((float) $si['returned_quantity'], 2);
                $maxReturnable = round($soldQty - $alreadyRet, 2);

                if ($retQty > $maxReturnable) {
                    $pdo->rollBack();
                    return [
                        'success' => false,
                        'status'  => 422,
                        'error'   => "Return quantity ({$retQty}) exceeds remaining returnable quantity ({$maxReturnable}).",
                    ];
                }

                $perUnitEffective = $soldQty > 0 ? ((float) $si['line_total'] / $soldQty) : 0.0;
                $refundAmount     = round($perUnitEffective * $retQty, 2);

                $itemUpdStmt->execute([
                    ':ret_qty' => round($alreadyRet + $retQty, 2),
                    ':id'      => $saleItemId,
                    ':org_id'  => $orgId,
                ]);

                $retItemIns->execute([
                    ':org_id'    => $orgId,
                    ':ret_id'    => $returnId,
                    ':si_id'     => $saleItemId,
                    ':pid'       => (int) $si['product_id'],
                    ':bid'       => $si['batch_id'] ? (int) $si['batch_id'] : null,
                    ':qty'       => $retQty,
                    ':refund'    => $refundAmount,
                    ':restocked' => $restock,
                ]);

                if ($restock === 1) {
                    $moveRes = InventoryService::applyStockMovement([
                        'organization_id'  => $orgId,
                        'user_id'          => $adminId,
                        'product_id'       => (int) $si['product_id'],
                        'batch_id'         => $si['batch_id'] ? (int) $si['batch_id'] : null,
                        'transaction_type' => 'sale_return',
                        'quantity'         => $retQty,
                        'unit_cost'        => (float) $si['unit_cost_snapshot'],
                        'reference_type'   => 'sales_return',
                        'reference_id'     => $returnId,
                        'reason'           => "Sales return {$returnNumber} ({$sale['invoice_number']}): {$reason}",
                    ], $pdo);

                    if (!$moveRes['success']) {
                        $pdo->rollBack();
                        return $moveRes;
                    }
                }

                $totalRefund = round($totalRefund + $refundAmount, 2);
                $processedCount++;
            }

            if ($processedCount === 0) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 422, 'error' => 'Please enter a positive return quantity for at least one item.'];
            }

            $retUpd = $pdo->prepare('UPDATE sales_returns SET total_refund = :refund WHERE id = :id AND organization_id = :org_id');
            $retUpd->execute([':refund' => $totalRefund, ':id' => $returnId, ':org_id' => $orgId]);

            // Determine whether sale is partially or fully returned
            $remStmt = $pdo->prepare(
                'SELECT SUM(quantity - returned_quantity) AS remaining_qty FROM sale_items WHERE sale_id = :sid AND organization_id = :org_id'
            );
            $remStmt->execute([':sid' => $saleId, ':org_id' => $orgId]);
            $remaining = round((float) ($remStmt->fetch()['remaining_qty'] ?? 0), 2);
            $newSaleStatus = ($remaining <= 0.0) ? 'returned' : 'partially_returned';

            $saleStatusUpd = $pdo->prepare('UPDATE sales SET status = :status WHERE id = :id AND organization_id = :org_id');
            $saleStatusUpd->execute([':status' => $newSaleStatus, ':id' => $saleId, ':org_id' => $orgId]);

            AuditLogService::record(
                $orgId,
                $adminId,
                'sales_return_processed',
                'sales_return',
                $returnId,
                ['sale_status' => $sale['status']],
                ['sale_status' => $newSaleStatus, 'return_number' => $returnNumber, 'total_refund' => $totalRefund],
                $pdo
            );

            $pdo->commit();

            return [
                'success' => true,
                'status'  => 201,
                'message' => "Return {$returnNumber} processed (Refund: {$totalRefund}).",
                'data'    => ['return_id' => $returnId, 'return_number' => $returnNumber, 'total_refund' => $totalRefund],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise ProcessReturn] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Sales return failed and was rolled back cleanly.'];
        }
    }
}
