<?php
/**
 * shared/invoice_print.php
 * Print-ready HTML/CSS customer invoice.
 * Enforces organization isolation and Staff own-invoice ownership; never prints internal costs.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/services/SaleService.php';

requireAuth();

$saleId = (int) ($_GET['id'] ?? 0);
if ($saleId <= 0) {
    http_response_code(400);
    exit('Invalid invoice ID.');
}

$detail = SaleService::getSaleDetail(currentOrgId(), currentUserId(), currentUserRole(), $saleId);
if (!$detail) {
    http_response_code(404);
    exit('Invoice not found or access denied.');
}

$sale  = $detail['sale'];
$items = $detail['items'];
$cur   = $detail['currency_symbol'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice <?= e($sale['invoice_number']) ?> — <?= e($sale['org_name']) ?></title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px;
      font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      background: #f8fafc;
      color: #0f172a;
      font-size: 14px;
    }
    .invoice-sheet {
      max-width: 820px;
      margin: 0 auto;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 32px 36px;
    }
    .inv-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 16px;
      border-bottom: 2px solid #0d9488;
      padding-bottom: 16px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }
    .inv-title { font-size: 24px; font-weight: 800; color: #0f172a; margin: 0; }
    .muted { color: #64748b; font-size: 13px; }
    .inv-meta-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 20px;
    }
    .meta-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 12px 14px;
    }
    table { width: 100%; border-collapse: collapse; margin: 14px 0 20px; }
    th, td { border: 1px solid #e2e8f0; padding: 9px 10px; text-align: left; }
    th { background: #0f172a; color: #ffffff; font-size: 12.5px; text-transform: uppercase; }
    .num { text-align: right; }
    .totals-box {
      max-width: 300px;
      margin-left: auto;
      display: grid;
      gap: 6px;
    }
    .totals-row {
      display: flex;
      justify-content: space-between;
      padding: 4px 0;
    }
    .totals-grand {
      border-top: 2px solid #0f172a;
      padding-top: 8px;
      margin-top: 4px;
      font-size: 16px;
      font-weight: 800;
    }
    .toolbar {
      max-width: 820px;
      margin: 0 auto 14px;
      display: flex;
      justify-content: space-between;
      gap: 10px;
    }
    .btn {
      padding: 9px 16px;
      border-radius: 6px;
      border: 1px solid #cbd5e1;
      background: #fff;
      color: #0f172a;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      font-size: 13.5px;
    }
    .btn-primary {
      background: #0d9488;
      border-color: #0d9488;
      color: #fff;
    }
    @media print {
      body { background: #fff; padding: 0; }
      .toolbar { display: none; }
      .invoice-sheet { border: none; border-radius: 0; padding: 0; max-width: 100%; }
      th { background: #0f172a !important; color: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <a class="btn" href="<?= e(appUrl(currentUserRole() === 'admin' ? '/admin/sales.php' : '/staff/pos_sales.php')) ?>">&larr; Back to Sales</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Print Invoice</button>
  </div>

  <div class="invoice-sheet">
    <div class="inv-top">
      <div>
        <h1 class="inv-title"><?= e($sale['org_name']) ?></h1>
        <div class="muted"><?= e($sale['org_address'] ?? '') ?></div>
        <div class="muted"><?= e($sale['org_phone'] ?? '') ?> <?= !empty($sale['org_email']) ? '· ' . e($sale['org_email']) : '' ?></div>
      </div>
      <div style="text-align:right;">
        <div style="font-size:18px; font-weight:800; color:#0d9488;">TAX / SALES INVOICE</div>
        <div><strong><?= e($sale['invoice_number']) ?></strong></div>
        <div class="muted">Date: <?= e($sale['sale_date']) ?></div>
        <div class="muted">Status: <?= e(strtoupper($sale['status'])) ?></div>
      </div>
    </div>

    <div class="inv-meta-grid">
      <div class="meta-box">
        <div class="muted" style="font-weight:700; text-transform:uppercase; font-size:11px;">Billed To</div>
        <strong><?= e($sale['customer_display']) ?></strong>
        <?php if (!empty($sale['customer_phone'])): ?>
          <div class="muted"><?= e($sale['customer_phone']) ?></div>
        <?php endif; ?>
        <?php if (!empty($sale['customer_address'])): ?>
          <div class="muted"><?= e($sale['customer_address']) ?></div>
        <?php endif; ?>
      </div>
      <div class="meta-box">
        <div class="muted" style="font-weight:700; text-transform:uppercase; font-size:11px;">Billing Details</div>
        <div>Payment Method: <strong><?= e(strtoupper($sale['payment_method'])) ?></strong></div>
        <div class="muted">Cashier: <?= e($sale['cashier_name']) ?></div>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Product</th>
          <th class="num">Qty</th>
          <th class="num">Unit Price</th>
          <th class="num">Discount</th>
          <th class="num">Line Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $idx => $it): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td>
              <strong><?= e($it['product_name']) ?></strong>
              <div class="muted"><?= e($it['sku']) ?><?= !empty($it['batch_number']) ? ' · Batch ' . e($it['batch_number']) : '' ?></div>
            </td>
            <td class="num"><?= number_format((float) $it['quantity'], 2) ?> <?= e($it['unit_of_measure']) ?></td>
            <td class="num"><?= e($cur) ?><?= number_format((float) $it['unit_selling_price'], 2) ?></td>
            <td class="num"><?= e($cur) ?><?= number_format((float) $it['discount_amount'], 2) ?></td>
            <td class="num"><strong><?= e($cur) ?><?= number_format((float) $it['line_total'], 2) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="totals-box">
      <div class="totals-row"><span>Subtotal</span><span><?= e($cur) ?><?= number_format((float) $sale['subtotal'], 2) ?></span></div>
      <div class="totals-row"><span>Invoice Discount</span><span>-<?= e($cur) ?><?= number_format((float) $sale['discount_amount'], 2) ?></span></div>
      <div class="totals-row"><span>Tax</span><span><?= e($cur) ?><?= number_format((float) $sale['tax_amount'], 2) ?></span></div>
      <div class="totals-row totals-grand"><span>Grand Total</span><span><?= e($cur) ?><?= number_format((float) $sale['total_amount'], 2) ?></span></div>
    </div>

    <?php if (!empty($sale['notes'])): ?>
      <p class="muted" style="margin-top:20px;"><strong>Notes:</strong> <?= e($sale['notes']) ?></p>
    <?php endif; ?>
    <p class="muted" style="text-align:center; margin-top:28px; border-top:1px dashed #cbd5e1; padding-top:12px;">
      Thank you for your business! Generated by StockWise.
    </p>
  </div>
</body>
</html>
