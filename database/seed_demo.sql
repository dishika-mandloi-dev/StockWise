-- ============================================================================
-- StockWise - OPTIONAL Demo Seed Data (Clearly Labeled for Development/Testing)
-- DO NOT run this in a real production organization database.
-- Prerequisites: Run database/schema.sql first.
-- ============================================================================

USE `stockwise_db`;

START TRANSACTION;

-- 1. Demo Organizations (Two separate tenants to verify multi-tenant isolation)
INSERT INTO `organizations` (`id`, `name`, `business_type`, `email`, `phone`, `address`, `status`)
VALUES
  (1, 'Apex Retail & Electronics (Demo)', 'Electronics & Retail', 'demo.apex@stockwise.local', '+91-9876500001', '12 MG Road, Pune', 'active'),
  (2, 'CarePlus Pharmacy (Demo)', 'Medical Store', 'demo.careplus@stockwise.local', '+91-9876500002', '45 Station Road, Jaipur', 'active');

INSERT INTO `organization_settings`
  (`organization_id`, `currency_code`, `currency_symbol`, `default_low_stock_threshold`, `expiry_alert_days`, `dead_stock_days`, `default_lead_time_days`)
VALUES
  (1, 'INR', '₹', 10.00, 30, 60, 5),
  (2, 'INR', '₹', 15.00, 45, 90, 4);

-- 2. Demo Users (Demo bcrypt hash for "password" — replace via registration/reset in Phase 02)
INSERT INTO `users` (`id`, `organization_id`, `full_name`, `email`, `phone`, `password_hash`, `role`, `status`)
VALUES
  (1, 1, 'Aarav Mehta (Demo Admin)', 'admin.apex@stockwise.local', '9876500011', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active'),
  (2, 1, 'Riya Sharma (Demo Staff)', 'staff.apex@stockwise.local', '9876500012', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff', 'active'),
  (3, 2, 'Dr. Kabir Verma (Demo Admin)', 'admin.careplus@stockwise.local', '9876500021', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active');

-- 3. Categories
INSERT INTO `categories` (`id`, `organization_id`, `name`, `description`)
VALUES
  (1, 1, 'Accessories', 'Cables, chargers, and peripherals'),
  (2, 1, 'Networking', 'Routers and switches'),
  (3, 2, 'Tablets & Capsules', 'Oral solid dosage medicines');

-- 4. Products
INSERT INTO `products`
  (`id`, `organization_id`, `category_id`, `sku`, `name`, `unit_of_measure`, `purchase_price`, `weighted_avg_cost`, `selling_price`, `current_stock`, `min_stock_threshold`, `reorder_lead_time_days`, `safety_stock`, `track_batches`)
VALUES
  (1, 1, 1, 'APX-USB-001', 'USB-C Fast Cable 1.5m', 'pcs', 120.00, 120.00, 249.00, 40.00, 10.00, 5, 8.00, 0),
  (2, 1, 2, 'APX-RTR-002', 'Dual-Band WiFi Router', 'pcs', 1150.00, 1150.00, 1799.00, 4.00, 8.00, 7, 5.00, 0),
  (3, 2, 3, 'CP-PARA-500', 'Paracetamol 500mg Strip', 'strip', 18.00, 18.00, 30.00, 50.00, 15.00, 4, 10.00, 1);

-- 5. Product Batch (for Org 2 batch-tracked medicine)
INSERT INTO `product_batches`
  (`id`, `organization_id`, `product_id`, `batch_number`, `manufacture_date`, `expiry_date`, `quantity_received`, `quantity_remaining`, `unit_cost`, `status`)
VALUES
  (1, 2, 3, 'BATCH-2026-A1', DATE_SUB(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 25 DAY), 50.00, 50.00, 18.00, 'active');

-- 6. Suppliers & Customers
INSERT INTO `suppliers` (`id`, `organization_id`, `name`, `contact_person`, `phone`, `lead_time_days`)
VALUES
  (1, 1, 'Metro Tech Distributors', 'Sanjay Kapoor', '9811100001', 5),
  (2, 2, 'MedLife Pharma Supply', 'Neha Joshi', '9811100002', 4);

INSERT INTO `customers` (`id`, `organization_id`, `name`, `phone`)
VALUES
  (1, 1, 'Kiran Enterprises', '9822200001');

-- 7. Sample Sale (with unit_cost_snapshot) & Stock Transaction for Org 1
INSERT INTO `sales`
  (`id`, `organization_id`, `customer_id`, `created_by`, `invoice_number`, `sale_date`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `total_cost`, `gross_profit`, `payment_method`, `status`)
VALUES
  (1, 1, 1, 2, 'INV-DEMO-0001', NOW(), 498.00, 0.00, 0.00, 498.00, 240.00, 258.00, 'upi', 'completed');

INSERT INTO `sale_items`
  (`id`, `organization_id`, `sale_id`, `product_id`, `quantity`, `unit_selling_price`, `unit_cost_snapshot`, `line_total`, `line_profit`)
VALUES
  (1, 1, 1, 1, 2.00, 249.00, 120.00, 498.00, 258.00);

INSERT INTO `stock_transactions`
  (`organization_id`, `product_id`, `user_id`, `transaction_type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost_snapshot`, `reference_type`, `reference_id`, `reason`)
VALUES
  (1, 1, 2, 'sale_out', -2.00, 42.00, 40.00, 120.00, 'sale', 1, 'Demo sale INV-DEMO-0001');

-- 8. Physical Assets & Single Active Assignment
INSERT INTO `asset_categories` (`id`, `organization_id`, `name`, `description`)
VALUES
  (1, 1, 'IT Equipment', 'Laptops, scanners, and printers');

INSERT INTO `assets`
  (`id`, `organization_id`, `category_id`, `asset_code`, `name`, `serial_number`, `purchase_date`, `purchase_value`, `warranty_expiry`, `asset_condition`, `location`, `status`)
VALUES
  (1, 1, 1, 'AST-APX-001', 'Billing Counter Laptop', 'SN-DL-90812', DATE_SUB(CURDATE(), INTERVAL 180 DAY), 52000.00, DATE_ADD(CURDATE(), INTERVAL 185 DAY), 'good', 'Counter 1', 'assigned'),
  (2, 1, 1, 'AST-APX-002', 'Thermal Receipt Printer', 'SN-TP-44109', DATE_SUB(CURDATE(), INTERVAL 90 DAY), 8500.00, DATE_ADD(CURDATE(), INTERVAL 275 DAY), 'excellent', 'Storage Desk', 'available');

INSERT INTO `asset_assignments`
  (`id`, `organization_id`, `asset_id`, `assigned_to_user_id`, `assigned_by_user_id`, `assigned_at`, `notes`)
VALUES
  (1, 1, 1, 2, 1, NOW(), 'Assigned to Riya for billing counter');

COMMIT;
