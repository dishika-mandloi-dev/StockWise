<?php
/**
 * services/PurchaseService.php
 *
 * Admin-only Supplier directory, Multi-Product Purchase Orders, Pending Payment
 * tracking, and Atomic Purchase Confirmation (reusing InventoryService::applyStockMovement
 * with Weighted Average Cost recalculation).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once __DIR__ . '/AuditLogService.php';
require_once __DIR__ . '/InventoryService.php';

final class PurchaseService
{
    // =========================================================================
    // 1. SUPPLIER MANAGEMENT
    // =========================================================================

    public static function listSuppliers(int $orgId, array $filters = []): array
    {
        $pdo    = getDB();
        $search = cleanString($filters['search'] ?? '', 120);
        $status = cleanString($filters['status'] ?? 'active', 20);

        $where  = ['s.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = 's.status = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = '(s.name LIKE :s_name OR s.contact_person LIKE :s_contact OR s.phone LIKE :s_phone)';
            $like = '%' . $search . '%';
            $params[':s_name']    = $like;
            $params[':s_contact'] = $like;
            $params[':s_phone']   = $like;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT s.id, s.name, s.contact_person, s.email, s.phone, s.address,
                       s.tax_id, s.lead_time_days, s.status, s.created_at,
                       COUNT(CASE WHEN p.status <> 'cancelled' THEN p.id END) AS purchase_count,
                       COALESCE(SUM(CASE WHEN p.status <> 'cancelled' THEN p.total_amount ELSE 0 END), 0) AS total_purchased,
                       COALESCE(SUM(CASE WHEN p.status <> 'cancelled' THEN p.paid_amount ELSE 0 END), 0) AS total_paid,
                       COALESCE(SUM(CASE WHEN p.status <> 'cancelled' THEN (p.total_amount - p.paid_amount) ELSE 0 END), 0) AS pending_dues
                FROM suppliers s
                LEFT JOIN purchases p
                  ON p.supplier_id = s.id AND p.organization_id = s.organization_id
                WHERE {$whereSql}
                GROUP BY s.id
                ORDER BY s.name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getSupplierDetail(int $orgId, int $supplierId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT id, name, contact_person, email, phone, address, tax_id, lead_time_days, status, created_at
             FROM suppliers
             WHERE id = :id AND organization_id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':id' => $supplierId, ':org_id' => $orgId]);
        $supplier = $stmt->fetch();
        if (!$supplier) {
            return null;
        }

        $histStmt = $pdo->prepare(
            "SELECT id, invoice_reference, purchase_date, total_amount, paid_amount,
                    (total_amount - paid_amount) AS balance_due, payment_status, status, created_at
             FROM purchases
             WHERE supplier_id = :sid AND organization_id = :org_id
             ORDER BY purchase_date DESC, id DESC
             LIMIT 50"
        );
        $histStmt->execute([':sid' => $supplierId, ':org_id' => $orgId]);

        return [
            'supplier'  => $supplier,
            'purchases' => $histStmt->fetchAll(),
        ];
    }

    public static function createSupplier(int $orgId, int $adminId, array $input): array
    {
        $name          = cleanString($input['name'] ?? '', 150);
        $contactPerson = cleanString($input['contact_person'] ?? '', 120);
        $email         = strtolower(cleanString($input['email'] ?? '', 150));
        $phone         = cleanString($input['phone'] ?? '', 30);
        $address       = cleanString($input['address'] ?? '', 500);
        $taxId         = cleanString($input['tax_id'] ?? '', 60);
        $leadTime      = max(0, (int) ($input['lead_time_days'] ?? 7));

        if ($name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Supplier name is required.'];
        }
        if ($email !== '' && !isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Please enter a valid supplier email address.'];
        }

        $pdo = getDB();
        $stmt = $pdo->prepare(
            "INSERT INTO suppliers
                (organization_id, name, contact_person, email, phone, address, tax_id, lead_time_days, status)
             VALUES
                (:org_id, :name, :contact, :email, :phone, :address, :tax_id, :lead_time, 'active')"
        );
        $stmt->execute([
            ':org_id'    => $orgId,
            ':name'      => $name,
            ':contact'   => $contactPerson !== '' ? $contactPerson : null,
            ':email'     => $email !== '' ? $email : null,
            ':phone'     => $phone !== '' ? $phone : null,
            ':address'   => $address !== '' ? $address : null,
            ':tax_id'    => $taxId !== '' ? $taxId : null,
            ':lead_time' => $leadTime,
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogService::record($orgId, $adminId, 'supplier_created', 'supplier', $id, null, ['name' => $name], $pdo);

        return ['success' => true, 'status' => 201, 'message' => 'Supplier added successfully.', 'data' => ['id' => $id]];
    }

    public static function updateSupplier(int $orgId, int $adminId, int $supplierId, array $input): array
    {
        $name          = cleanString($input['name'] ?? '', 150);
        $contactPerson = cleanString($input['contact_person'] ?? '', 120);
        $email         = strtolower(cleanString($input['email'] ?? '', 150));
        $phone         = cleanString($input['phone'] ?? '', 30);
        $address       = cleanString($input['address'] ?? '', 500);
        $taxId         = cleanString($input['tax_id'] ?? '', 60);
        $leadTime      = max(0, (int) ($input['lead_time_days'] ?? 7));

        if ($supplierId <= 0 || $name === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Valid supplier ID and name are required.'];
        }
        if ($email !== '' && !isValidEmail($email)) {
            return ['success' => false, 'status' => 422, 'error' => 'Please enter a valid supplier email address.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, name FROM suppliers WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $supplierId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Supplier not found in your organization.'];
        }

        $upd = $pdo->prepare(
            "UPDATE suppliers
             SET name = :name, contact_person = :contact, email = :email, phone = :phone,
                 address = :address, tax_id = :tax_id, lead_time_days = :lead_time
             WHERE id = :id AND organization_id = :org_id"
        );
        $upd->execute([
            ':name'      => $name,
            ':contact'   => $contactPerson !== '' ? $contactPerson : null,
            ':email'     => $email !== '' ? $email : null,
            ':phone'     => $phone !== '' ? $phone : null,
            ':address'   => $address !== '' ? $address : null,
            ':tax_id'    => $taxId !== '' ? $taxId : null,
            ':lead_time' => $leadTime,
            ':id'        => $supplierId,
            ':org_id'    => $orgId,
        ]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'supplier_updated',
            'supplier',
            $supplierId,
            ['name' => $existing['name']],
            ['name' => $name],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Supplier updated successfully.'];
    }

    public static function setSupplierStatus(int $orgId, int $adminId, int $supplierId, string $status): array
    {
        if ($supplierId <= 0 || !in_array($status, ['active', 'inactive'], true)) {
            return ['success' => false, 'status' => 422, 'error' => 'Invalid supplier ID or status.'];
        }

        $pdo = getDB();
        $find = $pdo->prepare('SELECT id, status FROM suppliers WHERE id = :id AND organization_id = :org_id LIMIT 1');
        $find->execute([':id' => $supplierId, ':org_id' => $orgId]);
        $existing = $find->fetch();
        if (!$existing) {
            return ['success' => false, 'status' => 404, 'error' => 'Supplier not found.'];
        }

        $upd = $pdo->prepare('UPDATE suppliers SET status = :status WHERE id = :id AND organization_id = :org_id');
        $upd->execute([':status' => $status, ':id' => $supplierId, ':org_id' => $orgId]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'supplier_status_changed',
            'supplier',
            $supplierId,
            ['status' => $existing['status']],
            ['status' => $status],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Supplier status updated to ' . $status . '.'];
    }

    // =========================================================================
    // 2. PURCHASES (MULTI-PRODUCT ENTRY, ATOMIC CONFIRMATION, PAYMENTS, REPORTS)
    // =========================================================================

    private static function resolvePaymentStatus(float $paid, float $total): string
    {
        if ($paid <= 0.00) {
            return 'pending';
        }
        if ($paid + 0.001 >= $total) {
            return 'paid';
        }
        return 'partial';
    }

    public static function listPurchases(int $orgId, array $filters = []): array
    {
        $pdo = getDB();

        $search        = cleanString($filters['search'] ?? '', 100);
        $supplierId    = (int) ($filters['supplier_id'] ?? 0);
        $status        = cleanString($filters['status'] ?? '', 20);
        $paymentStatus = cleanString($filters['payment_status'] ?? '', 20);
        $fromDate      = cleanString($filters['from_date'] ?? '', 20);
        $toDate        = cleanString($filters['to_date'] ?? '', 20);
        $page          = max(1, (int) ($filters['page'] ?? 1));
        $perPage       = min(50, max(10, (int) ($filters['per_page'] ?? 12)));
        $offset        = ($page - 1) * $perPage;

        $where  = ['p.organization_id = :org_id'];
        $params = [':org_id' => $orgId];

        if ($supplierId > 0) {
            $where[] = 'p.supplier_id = :sup_id';
            $params[':sup_id'] = $supplierId;
        }
        if (in_array($status, ['draft', 'ordered', 'confirmed', 'cancelled'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($paymentStatus, ['pending', 'partial', 'paid'], true)) {
            $where[] = 'p.payment_status = :pay_status';
            $params[':pay_status'] = $paymentStatus;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
            $where[] = 'p.purchase_date >= :from_date';
            $params[':from_date'] = $fromDate;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
            $where[] = 'p.purchase_date <= :to_date';
            $params[':to_date'] = $toDate;
        }
        if ($search !== '') {
            $where[] = '(p.invoice_reference LIKE :s_ref OR s.name LIKE :s_sup)';
            $params[':s_ref'] = '%' . $search . '%';
            $params[':s_sup'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM purchases p
             INNER JOIN suppliers s ON s.id = p.supplier_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $sql = "SELECT p.id, p.supplier_id, s.name AS supplier_name, p.invoice_reference,
                       p.purchase_date, p.expected_delivery_date, p.subtotal, p.tax_amount,
                       p.total_amount, p.paid_amount, (p.total_amount - p.paid_amount) AS balance_due,
                       p.payment_status, p.status, p.created_at, u.full_name AS created_by_name,
                       (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count
                FROM purchases p
                INNER JOIN suppliers s ON s.id = p.supplier_id
                INNER JOIN users u ON u.id = p.created_by
                WHERE {$whereSql}
                ORDER BY p.purchase_date DESC, p.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        // Summary KPIs across organization (non-cancelled)
        $sumStmt = $pdo->prepare(
            "SELECT
                COUNT(CASE WHEN status <> 'cancelled' THEN 1 END) AS active_orders,
                COUNT(CASE WHEN status = 'confirmed' THEN 1 END) AS confirmed_orders,
                COUNT(CASE WHEN status = 'ordered' THEN 1 END) AS awaiting_delivery,
                COALESCE(SUM(CASE WHEN status = 'confirmed' THEN total_amount ELSE 0 END), 0) AS confirmed_spend,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN (total_amount - paid_amount) ELSE 0 END), 0) AS pending_dues
             FROM purchases
             WHERE organization_id = :org_id"
        );
        $sumStmt->execute([':org_id' => $orgId]);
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

    public static function getPurchaseDetail(int $orgId, int $purchaseId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            "SELECT p.*, (p.total_amount - p.paid_amount) AS balance_due,
                    s.name AS supplier_name, s.phone AS supplier_phone, s.email AS supplier_email,
                    u.full_name AS created_by_name
             FROM purchases p
             INNER JOIN suppliers s ON s.id = p.supplier_id
             INNER JOIN users u ON u.id = p.created_by
             WHERE p.id = :id AND p.organization_id = :org_id
             LIMIT 1"
        );
        $stmt->execute([':id' => $purchaseId, ':org_id' => $orgId]);
        $purchase = $stmt->fetch();
        if (!$purchase) {
            return null;
        }

        $itemsStmt = $pdo->prepare(
            "SELECT pi.id, pi.product_id, pr.sku, pr.name AS product_name, pr.unit_of_measure,
                    pi.batch_id, pi.batch_number, pi.expiry_date, pi.quantity, pi.unit_cost, pi.line_total
             FROM purchase_items pi
             INNER JOIN products pr ON pr.id = pi.product_id
             WHERE pi.purchase_id = :pid AND pi.organization_id = :org_id
             ORDER BY pi.id ASC"
        );
        $itemsStmt->execute([':pid' => $purchaseId, ':org_id' => $orgId]);

        return [
            'purchase' => $purchase,
            'items'    => $itemsStmt->fetchAll(),
        ];
    }

    /**
     * Create a multi-product purchase header + items in one atomic transaction.
     * If status === 'confirmed', immediately confirms stock + WAC inside the same transaction.
     */
    public static function createPurchase(int $orgId, int $adminId, array $input): array
    {
        $supplierId   = (int) ($input['supplier_id'] ?? 0);
        $invoiceRef   = cleanString($input['invoice_reference'] ?? '', 80);
        $purchaseDate = cleanString($input['purchase_date'] ?? date('Y-m-d'), 20);
        $expectedDate = cleanString($input['expected_delivery_date'] ?? '', 20);
        $taxAmount    = round((float) ($input['tax_amount'] ?? 0), 2);
        $paidAmount   = round((float) ($input['paid_amount'] ?? 0), 2);
        $initialStatus = cleanString($input['status'] ?? 'draft', 20);
        $notes        = cleanString($input['notes'] ?? '', 1000);
        $rawItems     = $input['items'] ?? [];

        if ($supplierId <= 0 || $invoiceRef === '') {
            return ['success' => false, 'status' => 422, 'error' => 'Supplier and supplier invoice reference are required.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid purchase date (YYYY-MM-DD) is required.'];
        }
        if ($expectedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expectedDate)) {
            return ['success' => false, 'status' => 422, 'error' => 'Expected delivery date must be YYYY-MM-DD.'];
        }
        if (!in_array($initialStatus, ['draft', 'ordered', 'confirmed'], true)) {
            $initialStatus = 'draft';
        }
        if ($taxAmount < 0 || $paidAmount < 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Tax and paid amounts cannot be negative.'];
        }
        if (!is_array($rawItems) || count($rawItems) === 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Please add at least one product item to the purchase.'];
        }

        $pdo = getDB();

        try {
            // Verify supplier belongs to this org and is active
            $supStmt = $pdo->prepare('SELECT id, status FROM suppliers WHERE id = :sid AND organization_id = :org_id LIMIT 1');
            $supStmt->execute([':sid' => $supplierId, ':org_id' => $orgId]);
            $supplier = $supStmt->fetch();
            if (!$supplier) {
                return ['success' => false, 'status' => 422, 'error' => 'Selected supplier does not belong to your organization.'];
            }
            if ($supplier['status'] !== 'active') {
                return ['success' => false, 'status' => 400, 'error' => 'Selected supplier is inactive.'];
            }

            // Duplicate invoice reference check for same supplier & org
            $dupStmt = $pdo->prepare(
                'SELECT id FROM purchases WHERE organization_id = :org_id AND supplier_id = :sid AND invoice_reference = :ref LIMIT 1'
            );
            $dupStmt->execute([':org_id' => $orgId, ':sid' => $supplierId, ':ref' => $invoiceRef]);
            if ($dupStmt->fetch()) {
                return ['success' => false, 'status' => 409, 'error' => 'This supplier invoice reference is already recorded.'];
            }

            // Validate & calculate line items server-side
            $validatedItems = [];
            $subtotal = 0.00;
            $prodCheckStmt = $pdo->prepare(
                'SELECT id, name, status FROM products WHERE id = :pid AND organization_id = :org_id LIMIT 1'
            );

            foreach ($rawItems as $idx => $item) {
                $pid      = (int) ($item['product_id'] ?? 0);
                $qty      = round((float) ($item['quantity'] ?? 0), 2);
                $unitCost = round((float) ($item['unit_cost'] ?? -1), 2);
                $batchNum = cleanString($item['batch_number'] ?? '', 80);
                $expDate  = cleanString($item['expiry_date'] ?? '', 20);

                if ($pid <= 0 || $qty <= 0 || $unitCost < 0) {
                    return ['success' => false, 'status' => 422, 'error' => 'Line #' . ($idx + 1) . ': valid product, positive quantity, and non-negative unit cost are required.'];
                }
                if ($expDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate)) {
                    return ['success' => false, 'status' => 422, 'error' => 'Line #' . ($idx + 1) . ': expiry date must be YYYY-MM-DD.'];
                }

                $prodCheckStmt->execute([':pid' => $pid, ':org_id' => $orgId]);
                $prodRow = $prodCheckStmt->fetch();
                if (!$prodRow || $prodRow['status'] !== 'active') {
                    return ['success' => false, 'status' => 422, 'error' => 'Line #' . ($idx + 1) . ': product is invalid or inactive in your organization.'];
                }

                $lineTotal = round($qty * $unitCost, 2);
                $subtotal  = round($subtotal + $lineTotal, 2);

                $validatedItems[] = [
                    'product_id'   => $pid,
                    'quantity'     => $qty,
                    'unit_cost'    => $unitCost,
                    'line_total'   => $lineTotal,
                    'batch_number' => $batchNum !== '' ? $batchNum : null,
                    'expiry_date'  => $expDate !== '' ? $expDate : null,
                ];
            }

            $totalAmount = round($subtotal + $taxAmount, 2);
            if ($paidAmount > $totalAmount) {
                return ['success' => false, 'status' => 422, 'error' => 'Paid amount cannot exceed total purchase amount.'];
            }
            $payStatus = self::resolvePaymentStatus($paidAmount, $totalAmount);

            $pdo->beginTransaction();

            // Always insert initially as 'draft' (or 'ordered'); if confirmed now, confirmPurchaseInternal upgrades it atomically
            $insertStatus = ($initialStatus === 'ordered') ? 'ordered' : 'draft';

            $pStmt = $pdo->prepare(
                "INSERT INTO purchases
                    (organization_id, supplier_id, created_by, invoice_reference, purchase_date,
                     expected_delivery_date, subtotal, tax_amount, total_amount, paid_amount,
                     payment_status, status, notes)
                 VALUES
                    (:org_id, :sup_id, :uid, :ref, :p_date,
                     :exp_date, :sub, :tax, :total, :paid,
                     :pay_status, :status, :notes)"
            );
            $pStmt->execute([
                ':org_id'     => $orgId,
                ':sup_id'     => $supplierId,
                ':uid'        => $adminId,
                ':ref'        => $invoiceRef,
                ':p_date'     => $purchaseDate,
                ':exp_date'   => $expectedDate !== '' ? $expectedDate : null,
                ':sub'        => $subtotal,
                ':tax'        => $taxAmount,
                ':total'      => $totalAmount,
                ':paid'       => $paidAmount,
                ':pay_status' => $payStatus,
                ':status'     => $insertStatus,
                ':notes'      => $notes !== '' ? $notes : null,
            ]);
            $purchaseId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                "INSERT INTO purchase_items
                    (organization_id, purchase_id, product_id, batch_number, expiry_date, quantity, unit_cost, line_total)
                 VALUES
                    (:org_id, :pur_id, :pid, :bnum, :exp, :qty, :cost, :line_total)"
            );
            foreach ($validatedItems as $vi) {
                $itemStmt->execute([
                    ':org_id'     => $orgId,
                    ':pur_id'     => $purchaseId,
                    ':pid'        => $vi['product_id'],
                    ':bnum'       => $vi['batch_number'],
                    ':exp'        => $vi['expiry_date'],
                    ':qty'        => $vi['quantity'],
                    ':cost'       => $vi['unit_cost'],
                    ':line_total' => $vi['line_total'],
                ]);
            }

            AuditLogService::record(
                $orgId,
                $adminId,
                'purchase_created',
                'purchase',
                $purchaseId,
                null,
                ['invoice_reference' => $invoiceRef, 'total_amount' => $totalAmount, 'status' => $insertStatus],
                $pdo
            );

            if ($initialStatus === 'confirmed') {
                $confRes = self::confirmPurchaseInternal($orgId, $adminId, $purchaseId, $pdo);
                if (!$confRes['success']) {
                    $pdo->rollBack();
                    return $confRes;
                }
            }

            $pdo->commit();

            return [
                'success' => true,
                'status'  => 201,
                'message' => $initialStatus === 'confirmed'
                    ? 'Purchase recorded, stock increased, and Weighted Average Cost updated.'
                    : 'Purchase saved as ' . $insertStatus . '.',
                'data'    => ['id' => $purchaseId, 'total_amount' => $totalAmount],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise CreatePurchase] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Purchase could not be saved and was rolled back.'];
        }
    }

    /**
     * Confirm an existing 'draft' or 'ordered' purchase atomically.
     * Prevents duplicate confirmation via SELECT ... FOR UPDATE on purchases.
     */
    public static function confirmPurchase(int $orgId, int $adminId, int $purchaseId): array
    {
        if ($purchaseId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid purchase ID is required.'];
        }

        $pdo = getDB();
        try {
            $pdo->beginTransaction();
            $res = self::confirmPurchaseInternal($orgId, $adminId, $purchaseId, $pdo);
            if (!$res['success']) {
                $pdo->rollBack();
                return $res;
            }
            $pdo->commit();
            return $res;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[StockWise ConfirmPurchase] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Purchase confirmation failed and was rolled back.'];
        }
    }

    private static function confirmPurchaseInternal(int $orgId, int $adminId, int $purchaseId, PDO $pdo): array
    {
        // Lock purchase header to prevent duplicate concurrent confirmation
        $lockStmt = $pdo->prepare(
            "SELECT id, invoice_reference, status
             FROM purchases
             WHERE id = :id AND organization_id = :org_id
             FOR UPDATE"
        );
        $lockStmt->execute([':id' => $purchaseId, ':org_id' => $orgId]);
        $purchase = $lockStmt->fetch();

        if (!$purchase) {
            return ['success' => false, 'status' => 404, 'error' => 'Purchase order not found in your organization.'];
        }
        if ($purchase['status'] === 'confirmed') {
            return ['success' => false, 'status' => 409, 'error' => 'Purchase is already confirmed. Duplicate confirmation blocked.'];
        }
        if ($purchase['status'] === 'cancelled') {
            return ['success' => false, 'status' => 400, 'error' => 'Cancelled purchase orders cannot be confirmed.'];
        }

        $itemsStmt = $pdo->prepare(
            "SELECT id, product_id, batch_number, expiry_date, quantity, unit_cost
             FROM purchase_items
             WHERE purchase_id = :pid AND organization_id = :org_id
             ORDER BY id ASC"
        );
        $itemsStmt->execute([':pid' => $purchaseId, ':org_id' => $orgId]);
        $items = $itemsStmt->fetchAll();

        if (count($items) === 0) {
            return ['success' => false, 'status' => 400, 'error' => 'Cannot confirm a purchase with no line items.'];
        }

        $linkBatchStmt = $pdo->prepare(
            'UPDATE purchase_items SET batch_id = :bid WHERE id = :id AND organization_id = :org_id'
        );

        foreach ($items as $item) {
            $moveRes = InventoryService::applyStockMovement([
                'organization_id'  => $orgId,
                'user_id'          => $adminId,
                'product_id'       => (int) $item['product_id'],
                'transaction_type' => 'purchase_in',
                'quantity'         => (float) $item['quantity'],
                'unit_cost'        => (float) $item['unit_cost'],
                'recalculate_wac'  => true,
                'batch_number'     => $item['batch_number'],
                'expiry_date'      => $item['expiry_date'],
                'reference_type'   => 'purchase',
                'reference_id'     => $purchaseId,
                'reason'           => 'Purchase confirmed: ' . $purchase['invoice_reference'],
            ], $pdo);

            if (!$moveRes['success']) {
                return $moveRes;
            }

            if (!empty($moveRes['data']['batch_id'])) {
                $linkBatchStmt->execute([
                    ':bid'    => (int) $moveRes['data']['batch_id'],
                    ':id'     => (int) $item['id'],
                    ':org_id' => $orgId,
                ]);
            }
        }

        $updPur = $pdo->prepare(
            "UPDATE purchases SET status = 'confirmed' WHERE id = :id AND organization_id = :org_id"
        );
        $updPur->execute([':id' => $purchaseId, ':org_id' => $orgId]);

        AuditLogService::record(
            $orgId,
            $adminId,
            'purchase_confirmed',
            'purchase',
            $purchaseId,
            ['status' => $purchase['status']],
            ['status' => 'confirmed'],
            $pdo
        );

        return ['success' => true, 'status' => 200, 'message' => 'Purchase confirmed. Inventory and Weighted Average Cost updated.'];
    }

    public static function cancelPurchase(int $orgId, int $adminId, int $purchaseId): array
    {
        if ($purchaseId <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid purchase ID is required.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id, status FROM purchases WHERE id = :id AND organization_id = :org_id FOR UPDATE');
            $lock->execute([':id' => $purchaseId, ':org_id' => $orgId]);
            $row = $lock->fetch();

            if (!$row) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Purchase order not found.'];
            }
            if ($row['status'] === 'confirmed') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Confirmed purchases cannot be cancelled because stock has already been received.'];
            }
            if ($row['status'] === 'cancelled') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Purchase is already cancelled.'];
            }

            $upd = $pdo->prepare("UPDATE purchases SET status = 'cancelled' WHERE id = :id AND organization_id = :org_id");
            $upd->execute([':id' => $purchaseId, ':org_id' => $orgId]);

            AuditLogService::record($orgId, $adminId, 'purchase_cancelled', 'purchase', $purchaseId, ['status' => $row['status']], ['status' => 'cancelled'], $pdo);
            $pdo->commit();

            return ['success' => true, 'status' => 200, 'message' => 'Purchase order cancelled.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise CancelPurchase] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Could not cancel purchase order.'];
        }
    }

    public static function recordPayment(int $orgId, int $adminId, int $purchaseId, float $paymentAmount): array
    {
        $paymentAmount = round($paymentAmount, 2);
        if ($purchaseId <= 0 || $paymentAmount <= 0) {
            return ['success' => false, 'status' => 422, 'error' => 'Valid purchase ID and positive payment amount are required.'];
        }

        $pdo = getDB();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare(
                'SELECT id, total_amount, paid_amount, payment_status, status FROM purchases WHERE id = :id AND organization_id = :org_id FOR UPDATE'
            );
            $lock->execute([':id' => $purchaseId, ':org_id' => $orgId]);
            $row = $lock->fetch();

            if (!$row) {
                $pdo->rollBack();
                return ['success' => false, 'status' => 404, 'error' => 'Purchase order not found.'];
            }
            if ($row['status'] === 'cancelled') {
                $pdo->rollBack();
                return ['success' => false, 'status' => 400, 'error' => 'Cannot record payment on a cancelled purchase.'];
            }

            $total   = round((float) $row['total_amount'], 2);
            $oldPaid = round((float) $row['paid_amount'], 2);
            $newPaid = round($oldPaid + $paymentAmount, 2);

            if ($newPaid > $total + 0.001) {
                $pdo->rollBack();
                $due = round($total - $oldPaid, 2);
                return ['success' => false, 'status' => 422, 'error' => "Payment exceeds remaining balance due ({$due})."];
            }

            $newPayStatus = self::resolvePaymentStatus($newPaid, $total);
            $upd = $pdo->prepare(
                'UPDATE purchases SET paid_amount = :paid, payment_status = :pstatus WHERE id = :id AND organization_id = :org_id'
            );
            $upd->execute([
                ':paid'    => min($newPaid, $total),
                ':pstatus' => $newPayStatus,
                ':id'      => $purchaseId,
                ':org_id'  => $orgId,
            ]);

            AuditLogService::record(
                $orgId,
                $adminId,
                'purchase_payment_recorded',
                'purchase',
                $purchaseId,
                ['paid_amount' => $oldPaid, 'payment_status' => $row['payment_status']],
                ['paid_amount' => min($newPaid, $total), 'payment_status' => $newPayStatus],
                $pdo
            );

            $pdo->commit();
            return ['success' => true, 'status' => 200, 'message' => 'Supplier payment recorded.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[StockWise RecordPayment] ' . $e->getMessage());
            return ['success' => false, 'status' => 500, 'error' => 'Failed to record supplier payment.'];
        }
    }
}
