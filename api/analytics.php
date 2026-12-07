<?php
/**
 * api/analytics.php
 *
 * Strictly Admin-only Business Analytics JSON & CSV Export API.
 * Confidential financial analytics (revenue, gross profit, inventory value,
 * dead-stock capital, supplier spend, maintenance expenses) are blocked for Staff.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/services/AnalyticsService.php';

requireRole(['admin'], true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed.'], 405);
}

$orgId    = currentOrgId();
$resource = cleanString($_GET['resource'] ?? 'report', 30);

try {
    if ($resource === 'export_csv') {
        $reportKey = cleanString($_GET['report'] ?? '', 40);
        $csvData   = AnalyticsService::getCsvExportData($orgId, $reportKey, $_GET);

        if (empty($csvData['success'])) {
            jsonResponse(
                ['success' => false, 'error' => $csvData['error'] ?? 'Could not export CSV.'],
                (int) ($csvData['status'] ?? 422)
            );
        }

        $safeFilename = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', (string) $csvData['filename']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fputcsv($out, $csvData['headers']);
            foreach ($csvData['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }
        exit;
    }

    $result = AnalyticsService::getAnalyticsReport($orgId, $_GET);
    if (empty($result['success'])) {
        jsonResponse(
            ['success' => false, 'error' => $result['error'] ?? 'Invalid analytics request.'],
            (int) ($result['status'] ?? 422)
        );
    }

    jsonResponse(['success' => true, 'data' => $result]);
} catch (Throwable $e) {
    error_log('[StockWise Analytics API] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Failed to compute business analytics.'], 500);
}
