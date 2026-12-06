# Dry Fruits POS

Original, locally hosted retail and wholesale POS for a dry fruits trading shop.
Built with Core PHP 8.2 OOP/MVC, PDO, MySQL 8+, Bootstrap 5 and offline JavaScript libraries.

> **Current build status: Phase 8 implementation complete and awaiting approval.**
> Phases 1-7 were reviewed and approved. Phase 6 added expenses, income, cash/bank accounts and accounting screens. Phase 7 added report screens, charts, CSV/Excel/PDF export, customer/supplier outstanding and cash-flow reports.
> Phase 8 adds employees, attendance, salaries, user management, role-based permission editing, database backup/restore and an audit-log viewer. Soft-deleted bills remain excluded from every report.

---

## 1. What is included

### Phase 1 - foundation (approved)

- Installation wizard with database creation, schema import, reference data and optional demo data.
- Login and logout with `password_hash()` / `password_verify()`.
- Database-backed login rate limiting and lockout.
- Secure session configuration, CSRF tokens, output escaping and PDO prepared statements.
- Role and permission tables with seeded roles:
  - Administrator
  - Manager
  - Billing Staff
  - Inventory Staff
  - Accountant
- Fixed collapsible sidebar containing every menu from the specification. All eight phases are implemented, so every sidebar menu opens a real database-backed module; no roadmap placeholders remain.
- Topbar with breadcrumbs, user profile, theme switch and low-stock notification count.
- Business Overview and Daily Summary dashboards with figures read directly from MySQL.
- Chart.js sales trend and retail/wholesale mix charts.
- Light and dark themes.
- Offline Bootstrap 5, Font Awesome, Chart.js, DataTables, Flatpickr, jQuery and Composer PHP libraries.

### Phase 2 - master data and settings (approved)

- **Categories:** parent/child hierarchy, status control, duplicate-name prevention, deletion blocked while products are attached.
- **Brands:** create/edit/archive, duplicate-name prevention, deletion blocked while products are attached.
- **Units:** create/edit/archive, conversion metadata, duplicate-name/symbol prevention, deletion blocked while referenced by products.
- **Products:**
  - Base-unit pricing stored per gram, matching the weighing workflow.
  - Base barcode can be entered manually or auto-assigned as a unique 13-digit EAN-13 value generated at save time; unit rows keep their own optional barcodes.
  - Product-specific unit conversion rows with their own purchase price, selling price, barcode and status.
  - JPG, PNG, GIF and WebP image upload up to 2 MB into `public/assets/uploads/products/`; PHP files are denied by Apache rules.
  - Unique name, SKU and barcode checks across products and product units.
  - Audit logging for create, update, delete and archive actions.
  - Hard delete only when there is no transaction history; products used by sales, purchases, returns, stock records, notes or quotations are archived instead.
- **Customers:**
  - Retail/wholesale/both classification, GST details, credit limit and opening balance.
  - Negotiated price rows by product, minimum quantity, price and effective-from/effective-to dates.
  - Duplicate and overlapping price validation; customer deletion always archives and preserves history.
- **Suppliers:** GST details, opening balance, edit and archive.
- **Settings:**
  - Shop profile with logo upload into `public/assets/uploads/shop/`.
  - Invoice/purchase/quotation/expense/income prefixes and document sequence updates.
  - Invoice terms, notes and GSTIN visibility.
  - GST enable/disable, inclusive-pricing toggle and shop state code.
  - HSN tax-rate CRUD with validation that CGST + SGST = GST and IGST = GST.
- Shared validation helpers, repeated-row JavaScript for product units and customer prices, and a shared error partial.
- Sidebar Phase 2 menus open real screens; Phase 3 through Phase 8 menus are covered in the next sections and all open real screens.

### Phase 3 - stock operations and barcodes (approved)

- **Stock summary:** live product quantities, active/total batch counts, location count, batch-based valuation and nearest expiry.
- **Opening stock:** multi-row entry by product, batch number, received date, location, quantity, purchase rate and optional expiry. Each row creates a batch, recalculates `products.stock_qty` and posts a signed `opening` movement.
- **Stock adjustments:** add or deduct a batch quantity with a mandatory reason, date and audited adjustment number (`ADJ/YYYY/NNNNN`). Deductions cannot exceed the available batch quantity.
- **Stock transfers:** completed transfers split batch quantities between locations, create a matching destination batch and post paired `transfer_out` / `transfer_in` movements without changing total product stock. Transfer rows select a product and any of its additional/pack units; the entered pack quantity is converted with the product's "Conversion to base" factor (e.g. Almond 100g × 10 packs deducts 1 kg). Source batches at the "From" location are allocated oldest-expiry-first automatically, or a single batch can be chosen explicitly. Transfer numbers use `TRF/YYYY/NNNNN`.
- **Batch management:** edit batch number, location, expiry date and status. Quantity is changed only through adjustments so every change has a movement and audit record.
- **Expiry management:** configurable day window, overdue highlighting, value at risk and a shortcut to adjust the expiring batch.
- **Low-stock alerts:** products at or below minimum stock plus products with no stock, with shortfall and retail price.
- **Stock valuation:** total and per-product value from actual batch purchase rates, not selling prices.
- **Stock movements:** signed ledger with product, batch, movement type, quantity, balance after, unit cost, reference and notes.
- **Barcode management:** assign auto or custom barcodes to product base units and individual pack units, check uniqueness across both tables, clear assignments and print offline SVG labels.
- **Different label counts per barcode:** select multiple barcodes on the management screen and enter a separate label count (1-50) in each row, or use "Apply to all" to set one value for every row. The print header shows the total number of labels.
- **Item and category discounts:** enter an item discount on the product form or a category discount on the category form. Item discount takes priority; category discount is the fallback when the item discount is zero. Both accept values from 0 to 100 percent.
- **Category-wise discount in POS:** the new-sale screen has a category picker, an editable discount percentage and Apply/Reset buttons. Selecting a category loads its configured discount; Apply writes that percentage to every line on the bill whose product belongs to the category, while Reset restores the category's configured value. The automatic per-line default still respects item-discount priority, and every applied value remains editable before saving.
- **Barcode label format:** each label prints the shop/company name, barcode, item name with gram or pack size, sale price, and — when an item or category discount applies — the discount percentage and calculated offer price after discount. Sale and offer prices are rounded to the nearest whole rupee using standard half-up rounding, so labels show `Rs 101`, never `Rs 100.50`. Each barcode uses its own unit price: the base product label uses the product retail price, while an additional-unit label uses that pack's selling price. A label discount is calculated from that same price, so a `1000g` pack priced `Rs 1,011` with a 5% discount shows `Offer Price Rs 960`. A product-level **Best before** date is printed on the label when set.
- **Best before per item:** set or change a `Best before` date on each product at any time from Products → Edit. It is stored in `products.best_before`, shown in the product list and printed as `Best before dd/mm/yyyy` on that product's barcode labels. Leave it blank for items where it does not apply.
- **50mm x 25mm thermal labels:** the default `50x25` setting uses an exact print page, a 1.2mm top margin, zero side/bottom padding, no label borders and a compact layout. Item/company names, sale price, discount, offer price and barcode number use larger fonts, while the barcode graphic is smaller so all text remains readable on the roll.
- **Clear barcode assignment:** the assignment form shows whether each product/pack unit is already assigned and its current barcode; base and pack units use separate auto sequences, and assignment writes are transactional.
- **Barcode settings:** configurable three-digit auto prefix, symbology, label size, copies, item-name line and price block. Auto barcodes are 13-digit EAN-style values with a standard check digit.
- All Phase 3 menus in the sidebar open these real database-backed screens.

### Phase 4 - billing, POS and quotations (approved)

- **Retail and wholesale POS:** one screen for both sale types, product search by name/SKU/barcode, per-line quantity, unit, price and discount, plus live client-side totals that mirror the server calculation.
- **Compact bill-entry layout:** the new-sale and new-purchase screens use a document-style bill header with shop name and next bill number, party/date/state fields, a `Qty / Price / Unit / Discount / Amount` item grid with `Add Row`, a totals/payment sidebar and a Terms & Conditions area. The styling is original and uses the shop's own branding.
- **Barcode scanner on new sales:** click the scanner field once, then scan with any USB/Bluetooth keyboard-wedge (HID) scanner. The exact barcode is matched against product and pack-unit barcodes; the item is added with the correct unit, sale-type price, discount, GST and available-stock check. Scanning the same item again increments its quantity instead of creating another line.
- **GST invoices:** HSN-based effective tax rate lookup with product fallback, intra-state CGST/SGST and inter-state IGST, inclusive/exclusive pricing support and optional round-off. New sales bills expose the same per-item GST dropdown (`0, 5, 12, 18, 28%`) and `Incl. GST` / `Excl. GST` mode as New Purchase. Selecting a product fills its effective GST and defaults the mode to `Incl. GST` when the product has GST, or `Excl. GST` when it has no GST; either can be overridden per row. Newly added blank rows copy the previous row's GST defaults until a product is chosen. Non-GST bills ignore these controls and keep the same number series. Invoice numbers use `INV/YYYY/NNNNN` from `document_sequences`.
- **Discounts:** item-level discount is entered per line; bill discount is applied after line discounts. POS defaults use the Phase 3 rule where an item discount takes priority over a category discount.
- **Split payments:** multiple Cash, UPI and Card rows on one new-sale bill, with no reference number. The first payment automatically follows the final invoice total after item, category and bill discounts until it is edited manually. Server-side validation still requires the payment total to match the invoice total.
- **Cash settlement calculator:** the POS sidebar has a compact cash panel with a keypad, laid out like the reference image: **Remaining Amount**, **Received**, and **Balance (return)**. Enter the cash received from the customer and it shows the live balance to return (for example, bill `1269.00`, customer gives `1500.00`, balance `231.00`). A short payment shows a negative balance in red. The panel is informational and never changes the recorded payment amount.
- **Bill round-off:** calculated once on the final bill total for sales and purchases. 50 paise or more rounds up to the next rupee; below 50 paise is dropped. The POS and purchase previews show the same rule before saving.
- **POS customers:** name and mobile number can be typed or selected from a live name/mobile lookup; existing customers are reused and new ones are saved automatically for future reward points. A blank name is stored and printed as **Cash Sales**. The sale keeps its own customer name/phone snapshot, so old invoices never change when a customer record is edited.
- **Credit and pay-later sales:** the new POS screen accepts Cash, UPI and Card for normal bills. Users with `sales.credit` can also tick **Pay later (customer credit)**, choose an existing customer and complete the bill without payment. The full total is added to the customer balance, the invoice is marked unpaid, the badge turns orange, and a separate orange bell notification links to the filtered sales list. Historical credit invoices and the payment-method master remain available for records.
- **Held bills:** saved as `sales.status = 'held'` with no stock, cash or ledger effect until resumed; resuming restores items, payments and the original invoice number, then completes the sale with full stock posting.
- **Sales history:** retail and wholesale filtering, detail view with line items and payments, permission-gated cancellation with complete reversal of stock, cash, customer balance and audit records.
- **Invoice printing:** thermal 80mm/58mm and A4 layouts, configurable copies, optional logo/GSTIN, reusable terms and footer. Thermal receipts have a configurable right margin (default 5 mm, range 0–20 mm); A4 is unchanged. When a discount was given, the final line of the printed bill is **You Save: Rs ...**.
- **Quotations:** draft/sent/accepted/rejected/cancelled workflow, per-line discounts and GST totals, expiry date, print view, editing and conversion to a sale with `quotations.sale_id` traceability. Quotation numbers use `QUT/YYYY/NNNNN`.
- **Settings:** printer profile (format, paper size, copies, logo, thermal right margin) and payment-method CRUD screens, with duplicate-code and in-use validation.
- **Configurable Best Before alerts:** Settings → Best Before Alerts controls the enabled state, global alert and critical windows, POS banner, expired-item inclusion and a custom message. Active batch expiry dates take priority; the product's label best-before date is the fallback. Each product can override the global window from its edit form. Dashboard, Expiry Management and POS show live MySQL-backed alerts, and every settings change is audited.
- **Negative-stock sales:** new POS bills, completed held bills and quotation conversions may exceed available stock. Available batches are still consumed FEFO; the shortfall is stored in a signed `negative` stock batch with its own movement and exact `sale_stock_allocations` rows. POS warns before saving, every oversell is audited, and cancellation restores each batch precisely.
- **Home-screen alert popup:** opening Dashboard or Daily Summary shows a dismissible modal listing negative-stock items and active Best Before alerts. The dashboard also has a negative-stock count card, and the sidebar badge includes both alert types.
- **Permissions:** Billing Staff can bill, print and hold/resume but cannot cancel, set credit sales, create quotations or open settings. Managers can view settings but cannot edit them. Administrators have full access.
- **Reward points:** Settings → Reward Points controls the earn rate (default ₹100 = 1 point), point value (default ₹1), expiry window (default 365 days) and claim prefix. Completed sales with a customer earn `floor(final total / rate)` points on the rounded total. Every sale detail and print view shows **Reward points earned**, even when it is zero.
- **Reward claims:** staff with `rewards.claim` submit claims; only Managers and Administrators with `rewards.approve` approve or reject them. Pending claims reserve points so they cannot be claimed twice, expired points cannot be claimed, rejection returns reserved points, and approval writes a negative ledger entry. All claim actions are audited.
- All Phase 4 menus in the sidebar open real database-backed screens.

### Phase 5 - purchases, returns and supplier payments (approved)

- **New Purchase:** supplier, purchase date, place of supply, item batch/expiry, HSN, unit, quantity, price, line discount, GST split, freight, other charges and round-off. Typing one or more letters in an item row fetches matching existing product names; selecting a result assigns the product, its unit, HSN/SKU/barcode, GST and last purchase price. Typed names that are not selected are still created or matched automatically when the purchase is saved. A `draft` purchase saves without touching stock; `received` applies batch stock and supplier balance in one transaction; `cancelled` reverses stock and supplier balance. A purchase with active returns cannot be cancelled.
- **Purchase History:** filterable list plus detail and print views using real `purchases` and `purchase_items` rows. Purchase numbers come from the `PUR` prefix and `document_sequences`.
- **Purchase Orders:** draft/ordered/received/cancelled workflow with items, units, prices and totals. Stock is untouched until receipt; receiving asks for batch/expiry details, computes the GST mode from the shop and supplier state, creates a received purchase and posts stock, supplier balance and audit rows. Order numbers use `PO/YYYY/NNNNN`.
- **Supplier Payments:** record a payment against an outstanding purchase using `purchase_payments`, with payment method, optional cash/bank account, date and reference. Saving reduces the purchase balance, reduces the supplier balance, updates the cash/bank account, writes a payment row and audits the action. There is no separate `supplier_payments` table.
- **Purchase Returns:** select items from a received purchase, validate the remaining returnable quantity in purchase/sale units, deduct batch stock with a `purchase_return_deduct` movement, adjust the supplier balance and refund amount, and audit every return. Return numbers use `PR/YYYY/NNNNN`.
- **Sales Returns:** select items from a completed invoice, validate the remaining returnable quantity, restore stock to the original sold batch with a `sale_return_add` movement, use the sale line's `cost_price`, adjust the customer/refund position and audit the return. Return numbers use `SR/YYYY/NNNNN`.
- **Credit Notes:** create draft or issued notes for a customer, optionally linked to a sale, using either line items or a flat amount. Issuing reduces the customer balance; cancelling restores it. Notes are audited and use `CN/YYYY/NNNNN`.
- **No return allocation tables:** all return stock effects are traceable through `stock_movements.reference_type` and `reference_id` (`purchase_return` / `sales_return`), keeping the schema simple without losing the audit trail.
- **Permissions:** Phase 5 reuses existing permission keys. Purchase Orders use `purchases.view/create/edit`; supplier payments use `supplier_payments.create/view`. Inventory Staff can create purchases and purchase orders, Accountant can view supplier payments and issue credit notes, and Billing Staff is denied purchases and sales returns. Sensitive actions are permission-gated and audited.
- All Phase 5 menus in the sidebar open real database-backed screens. Phases 6, 7 and 8 also open real screens.

### Phase 6 - expenses, income and accounting (approved)

- **Expenses and income:** category-based expense entry with GST, plus other-income records. Posting writes audit rows and cash/bank effects where an account is selected. The cash and bank account lists include direct **Expense** and **Pay Purchase** action links that open the relevant form with the selected account preselected.
- **Cash and bank accounts:** account masters with opening and current balances, transaction history and protected account deletion checks. A cash account can **Deposit to Bank** and a bank account can **Withdraw to Cash**. Each transfer atomically updates both operational balances, writes two linked `cash_transactions` ledger legs, keeps any linked bank master balance in sync, posts a balancing journal entry and records an audit row. Account lists and transfer destinations are restricted to the current branch where accounts are branch-tagged; untagged accounts remain shared.
- **Payments and receipts:** supplier payments, customer receipts, day book and journal-backed general ledger. The day book labels cash deposits and bank withdrawals clearly.
- **Financial statements:** profit and loss and balance sheet built from real posted records, with soft-deleted bills excluded.
- **Bill deletion:** sales bills can be cancelled and hidden with a mandatory reason, user and audit trail; they are never hard-deleted. Purchase bills require a confirmation and are **permanently deleted**: the bill, items and linked payment rows are removed after cancelling any received bill, reversing batch stock, the supplier balance and every linked cash/bank payment. The reversal movements and audit entry remain, and every normal list, detail screen and report ignores soft-deleted sales bills.

### Phase 7 - reports, charts and exports (approved)

- **Twelve report screens:** sales, purchases, retail, wholesale, product-wise, profit, inventory, GST, expense, customer outstanding, supplier outstanding and cash flow.
- **Real records only:** completed sales, received purchases, posted expenses, stock batches, cash transactions and the current customer/supplier balances. Soft-deleted bills are excluded.
- **Charts:** each report includes a Chart.js visual built from the same rows shown in the table.
- **Export:** CSV, Excel (`.xlsx`) and PDF downloads are permission-gated by `reports.export`; CSV is the safe fallback if Excel/PDF generation fails.
- **Outstanding balances:** customer and supplier reports combine bills, returns, credit notes/payments and receipts with the stored party balance.

### Phase 8 - staff, access control and system tools (current)

- **Employees:** staff master records with code, contact details, designation, department, joining date, monthly salary, optional user link and active/inactive status. Employees are deactivated, not hard-deleted.
- **Attendance:** one record per employee per date with present/absent/leave/half-day status, check-in, check-out, overtime and notes. Only today or an earlier date can be recorded; future dates are rejected by both the form and server validation.
- **Salary:** monthly salary records with basic, allowance, deduction, calculated net pay, payment date/method and pending/paid workflow.
- **User management:** create and edit login accounts, assign roles, reset passwords and disable accounts. The signed-in user cannot disable themselves or change their own role here.
- **Roles and permissions:** edit the seeded role permission matrix grouped by module. Administrator remains a read-only full-access role. New custom roles can be created.
- **Backup and restore:** create SQL backups from real tables and rows, download them, upload a downloaded `.sql` backup for restore, verify SHA-256 checksums before restore and prune old automatic backups using the seeded retention setting. Uploads are stored under `storage/backups/`, recorded with their checksum and then restored through the same recorded-path flow. Restores are permission-gated and audited.
- **Audit logs:** filter real audit rows by user, action, module and date. The logger now stores browser/user-agent details in the existing `user_agent` column.

### Dashboard figures sourced from MySQL

Today sales, today purchases, today expenses, gross profit, net profit, total customers,
total suppliers, low-stock and negative-stock products, expiring batches, best-before alert counts, account balance, UPI collection,
customer outstanding, last 7 days sales, monthly retail/wholesale mix, top selling items,
recent sales and recent purchases.

No sales, stock, customer or profit values are hardcoded in the dashboard.

---

## 2. Folder structure

```text
dryfruits-pos/
  app/
    Controllers/        Auth, Dashboard, Roadmap, Phase 2 CRUD/settings, Stock, Barcode, POS, Sale, Quotation, Purchase, PurchaseOrder, PurchaseReturn, SalesReturn, CreditNote, SupplierPayment, Report, Employee, Attendance, Salary, User, Role, Backup and AuditLog controllers
    Core/               Database, Request, Router, View, Controller, Auth
    Helpers/            URL, escaping, CSRF, flash, money, module and form helpers
    Middleware/         Login and permission guards
    Models/             Dashboard, User, AuditLog, Phase 2 models, Stock, Barcode, Sale, Quotation, PaymentMethod, BestBefore, Purchase, PurchaseOrder, PurchaseReturn, SalesReturn, CreditNote, Ledger, Accounting, Report, Employee, Attendance, Salary, Role, Permission and Backup models
    Services/           PurchaseImportService, ReportExportService and BackupService
    Validators/         LoginValidator and shared Validator
  config/               App, database and sidebar module configuration
  database/
    schema.sql          Complete normalized schema for all 8 phases
    seeders/
      seed.sql          Mandatory reference data
      demo.sql          Optional realistic demo data
    migrations/
      phase3.sql        One-time upgrade for existing Phase 2 databases
      phase3_discounts.sql / phase3_best_before.sql  Smaller Phase 3 upgrades
      phase4.sql                    One-time billing upgrade for existing Phase 3 databases
      phase4_customer_details.sql   Customer name/mobile snapshot and reward-points upgrade
      phase4_best_before_alerts.sql Configurable alert settings and per-product alert window
      phase4_negative_stock.sql     Negative batch status and precise sale stock allocations
      phase5.sql                    Purchase orders and Phase 5 document prefixes
      phase6_non_gst.sql / phase6_purchase_attachment.sql  Non-GST mode and purchase-bill attachments
      phase7_bill_soft_delete.sql   Soft-delete flags for sales and purchase bills
      phase8_dynamic_items.sql      Dynamic purchase item support
      phase8_transfer_units.sql     Pack-unit stock transfers and gram-pack factor correction
      phase16_pricing_units.sql     20 g and 50 g pack units for the retail price rule
      phase17_retail_price_manual.sql  Remember manually edited retail prices
      phase18_25g_unit.sql          25 g pack unit and rounded retail formula
      phase19_retail_hike_percent.sql  Configurable retail hike percentage
  public/               Apache document root
    index.php           Front controller
    install.php         Installation wizard
    assets/             Offline CSS, JS, fonts and protected upload folders
      uploads/
        .htaccess       Blocks directory listing and PHP execution
        products/       Product images
        shop/           Shop logo
  resources/views/      Layouts, partials, auth, dashboard, roadmap, Phase 2-8 views including reports/show.php, employees/, attendance/, salaries/, users/, roles/, backups/ and audit_logs/
  routes/               web.php and api.php route maps
  storage/              Logs, invoices, backups and cache outside public access
  tests/                Shipped smoke test (HTTP integration tests are internal, not shipped)
  vendor/               Composer libraries
  .env.example
  composer.json
  composer.lock
  README.md
```

`.htaccess` at the project root denies direct web access. Only `public/` is intended to be reachable. Upload folders have their own restrictive `.htaccess` files.

---

## 3. XAMPP installation on Windows

### 3.1 Enable required PHP extensions

Open `C:\xampp\php\php.ini` and make sure these lines are uncommented:

```ini
extension=gd
extension=zip
extension=mbstring
extension=pdo_mysql
extension=openssl
```

Restart Apache after changing `php.ini`.

### 3.2 Copy the project

Extract the ZIP **directly into the XAMPP `htdocs` folder**. The ZIP already contains the top-level `dryfruits-pos` folder, so do not create another folder with that name first.

```text
C:\xampp\htdocs\dryfruits-pos          (default C: install)
D:\xampp\htdocs\dryfruits-pos          (if your Apache runs from D:)
```

After extraction, this file must exist:

```text
<your htdocs>\dryfruits-pos\public\index.php
```

If you instead see `<your htdocs>\dryfruits-pos\dryfruits-pos\public\index.php`, the ZIP was extracted into an existing `dryfruits-pos` folder. Move all files and folders from the inner `dryfruits-pos` folder up one level and remove the empty inner folder. Otherwise links such as `/dryfruits-pos/public/sales` will return **Not Found**.

### 3.3 Install Composer dependencies

The ZIP/package already includes `vendor/`. If you need to reinstall:

```powershell
cd C:\xampp\htdocs\dryfruits-pos
composer install
```

If Composer reports missing `gd` or `zip`, enable them in `php.ini` as shown above.

### 3.4 Run the installer

Option A - recommended, with `public/` as document root:

1. Point a virtual host or folder alias to `C:\xampp\htdocs\dryfruits-pos\public`.
2. Visit `http://localhost/install.php`, or your virtual-host URL such as `http://dryfruits-pos.local/install.php`.

Option B - simple XAMPP folder access:

1. Visit `http://localhost/dryfruits-pos/public/install.php`.

Enter:

- Database host: `127.0.0.1`
- Port: `3306`
- Database: `dryfruits_pos`
- User: `root`
- Password: blank, unless you configured one
- Administrator name, username and password of your choice
- Shop name, GSTIN, phone and address

For testing, tick **Load realistic demo data**. For a real shop, leave it unchecked.

After installation, open the login URL:

- `http://localhost/login` with document root at `public/`
- `http://localhost/dryfruits-pos/public/login` with folder access
- `http://dryfruits-pos.local/login` with the virtual-host form

Default administrator username is the one you entered in the installer.

### 3.5 Upgrading an existing Phase 2 or Phase 3 database

Fresh Phase 3 installs already include these changes in `schema.sql` and need no extra step. If you installed Phase 2 already, back up your database and import `database/migrations/phase3.sql` once before opening Phase 3 screens. The migration adds `stock_batches.location`, its index, `categories.label_discount_percent`, barcode label/prefix settings, adjustment/transfer prefixes and the two document sequences.

If you already installed the previous Phase 3 package, import the small `database/migrations/phase3_discounts.sql` upgrade once. It adds `categories.label_discount_percent` and enables the barcode sale-price/discount/offer-price block. Existing product item discounts are kept unchanged.

For databases already on the latest Phase 3 package, import `database/migrations/phase3_best_before.sql` once to add the product `best_before` column. Fresh installs already contain it in `schema.sql`; the Phase 2 `phase3.sql` migration also includes it.

### 3.6 Upgrading to Phase 4 billing

Fresh Phase 4 installs already contain every change in `schema.sql` and need no extra step. For an existing Phase 3 database, back it up and import the migrations in this order, once each:

```text
database/migrations/phase3.sql           (only if coming from Phase 2)
database/migrations/phase3_discounts.sql (only if your Phase 3 package predates it)
database/migrations/phase3_best_before.sql (only if your Phase 3 package predates it)
database/migrations/phase4.sql
database/migrations/phase4_customer_details.sql
database/migrations/phase4_best_before_alerts.sql
database/migrations/phase4_negative_stock.sql
```

`phase4.sql` adds `sale_items.batch_id`, `sale_items.unit_id` and `quotations.sale_id` with their indexes and foreign keys, plus the invoicing/printer settings. `phase4_customer_details.sql` adds `customers.reward_points` and the `sales.customer_name` / `sales.customer_phone` snapshot columns, then backfills existing invoices. `phase4_best_before_alerts.sql` adds `products.best_before_alert_days` and the six Best Before alert settings. `phase4_negative_stock.sql` adds the `negative` batch status and the `sale_stock_allocations` ledger used to reverse oversold batches exactly. Existing sales, quotations, products and stock records are preserved.

### 3.7 Upgrading to Phase 5 purchases and returns

Fresh Phase 5 installs already contain every change in `schema.sql` and need no extra step. For an existing Phase 4 database, back it up and import `database/migrations/phase5.sql` once. The migration is idempotent and adds the `purchase_orders` and `purchase_order_items` tables with their indexes and foreign keys, plus the `purchase_order_prefix`, `purchase_return_prefix`, `sales_return_prefix` and `credit_note_prefix` settings. All other Phase 5 tables and permissions were already present in the Phase 4 schema. Existing purchases, sales, products, stock and audit records are preserved.

### 3.8 Upgrading to Phases 6, 7 and 8

Fresh installs already contain every change in `schema.sql` and need no extra step. For an existing Phase 5 database, back it up and import the migrations in this order, once each:

```text
database/migrations/phase6_non_gst.sql
database/migrations/phase6_purchase_attachment.sql
database/migrations/phase7_bill_soft_delete.sql
database/migrations/phase8_dynamic_items.sql
```

`phase6_non_gst.sql` adds non-GST mode settings; `phase6_purchase_attachment.sql` adds supplier-bill attachment columns. `phase7_bill_soft_delete.sql` adds `deleted_at`, `deleted_by` and `delete_reason` to `sales` and `purchases` so deleted bills are hidden but retained for audit. `phase8_dynamic_items.sql` adds dynamic manual purchase item support. Phase 7 reports and the Phase 8 staff/access/system screens need no additional schema changes; the `employees`, `attendance`, `salaries`, `users`, `roles`, `permissions`, `role_permissions`, `backups` and `audit_logs` tables and all Phase 8 permissions are already in the Phase 1 schema and seed data.

Make `storage/backups/` writable by the web server user before creating or uploading backups. Backups store the full SQL dump there. Uploaded backups are first saved and recorded in the `backups` table, and restore accepts only those recorded paths with a matching SHA-256 checksum. PHP `upload_max_filesize` and `post_max_size` must allow the backup size being uploaded.

### 3.9 Supplier bill number

Fresh installs include `purchases.supplier_bill_no` in `schema.sql`. For an existing database, back it up and import `database/migrations/phase9_packing_wastage.sql` if not already applied, then `database/migrations/phase9_supplier_bill_number.sql` once. The migration only adds the nullable `supplier_bill_no` column and leaves existing purchases untouched. The field is editable on new purchases, purchase edits, and imported-bill previews, and it is shown on the purchase detail, list, and print views.

### 3.10 Reward points and pay-later sales

Fresh installs include `sales.reward_points_earned`, the `reward_points_ledger` and `reward_claims` tables, the reward settings and the three `rewards.*` permissions in `schema.sql` / `seed.sql`. For an existing database, back it up and import `database/migrations/phase9_reward_points.sql` once; it is idempotent and can be re-run safely. Existing sales keep `0` earned points, so historical invoices are not retroactively changed. Reward points are recalculated from the ledger when settings change or claims are created/approved/rejected. Cancelling, deleting or editing a completed sale reverses its original earning. Pay-later sales require `sales.credit`, an existing customer and no payment row; the customer balance is increased for the unpaid amount.

### 3.11 Sales history page

The **Sale Invoices** screen (`Sales → Sales History`) now has a transaction-style layout:

- A `Filter by` period picker (`Custom`, `Today`, `Last 7 days`, `This month`, `All dates`), from/to date inputs, shop name, user filter and an `Apply` button. Sale type, status and payment filters are available under **More filters**.
- Two summary cards: **Total Sales Amount** with received/balance totals, and **Total Loyalty Points Rewarded** with the value of approved reward claims redeemed in the period.
- A **Transactions** table with Date, Invoice no., Party Name, Transaction, Payment Type, Amount, Balance, Status and Actions columns. Pay-later bills stay highlighted in orange, and each row includes view, print, edit and delete actions according to permissions.
- An `Export CSV` button and a print button for the filtered transactions.

When no filter is supplied the page defaults to the current month; notification links with `payment_status` use all dates so older unpaid bills are not missed.

### 3.12 Profit calculation fix

Gross profit and net profit on **Dashboard → Overview** and **Dashboard → Daily**, in **Reports → Profit**, and in **Accounts → Profit and Loss** now use the same rules:

- Revenue is taken from `taxable_value` / `taxable_amount`, so GST is not counted as profit.
- Cost is `cost_price × base_quantity`. Product cost is stored per base unit (for example per kg), while `sale_items.quantity` is the number of sold packs (for example one 100 g pack). Using `cost_price × quantity` made a ₹125 pack appear to cost ₹1000 and produced large negative profit figures.
- Completed sales returns deduct their ex-GST value and add the returned stock cost back.
- Net profit deducts only posted expenses, including their GST amount.

Run `php tests/profit_calculation_test.php` to verify the calculation on a disposable `dryfruits_pos_profit_test` database. It never touches the live shop database.

### 3.14 WhatsApp Cloud API

The Official Meta WhatsApp Cloud API is the only WhatsApp sending path in this version. After it is configured, completed POS sales and recorded purchases are sent automatically with approved templates. Sending failures are logged and audited but never roll back a saved bill. Manual resend/test actions remain available for recovery.

Setup:

1. Create/use a Meta app with the WhatsApp product and obtain a **temporary or system-user access token** plus the **WhatsApp phone number ID** from Meta Business Suite.
2. Approve these utility templates in the chosen language (default `en`) and use the variable order below exactly. Do not add promotional text to utility templates.
   - `sale_bill`: `{{1}}` invoice no., `{{2}}` date, `{{3}}` customer, `{{4}}` total, `{{5}}` paid, `{{6}}` balance, `{{7}}` shop name.
   - `purchase_bill`: `{{1}}` purchase no., `{{2}}` date, `{{3}}` supplier, `{{4}}` supplier bill no., `{{5}}` total, `{{6}}` paid, `{{7}}` balance, `{{8}}` shop name.
   - `product_offer`: `{{1}}` product/test title, `{{2}}` SKU/test ID, `{{3}}` regular price, `{{4}}` offer price, `{{5}}` shop name. The same template is used for the connection test.
3. Open **Settings → WhatsApp Cloud API** as an Administrator. Save the access token, phone number ID, API version, verify token, app secret and template names. The token is masked in the page, encrypted at rest with `APP_KEY` (or a generated application key), and never returned to a view, URL, audit entry or delivery log.
4. Point the Meta webhook at `https://your-domain/dryfruits-pos/public/whatsapp/webhook`, use the same verify token, and subscribe to `messages`. Configure the Meta app secret so webhook signatures are verified.
5. Keep **Require opt-in** enabled and mark customers/suppliers as WhatsApp opted-in on their forms. Automatic sale/purchase sending can be switched off independently. Manual **Resend on WhatsApp** actions remain available on sales and purchases, and an offer/test form is available from the products list and settings page.

Delivery attempts are recorded under **Settings → WhatsApp Delivery Logs** with the Meta message ID and status. Webhook status callbacks update the matching log to sent, delivered, read or failed. Permissions are `whatsapp.view`, `whatsapp.send` and `whatsapp.configure`; the configuration page is Administrator-only.

Run `php tests/whatsapp_cloud_test.php` to verify encryption, template payloads, opt-in enforcement, skip rules, signature verification, webhook updates and malformed-payload handling using an injected fake Graph client. The test uses the disposable `dryfruits_pos_cloud_test` database and makes no live Meta requests.

### 3.15 Phase 11 - branches, hub dispatch and remote support (testing build)

This build is a **separate testing copy**. Do not replace the live production app or database with it until the branch workflows are approved.

- One shared application and database serve the hub and every branch. No branch has its own installation.
- Locations are typed as `hub`, `branch` or `internal`. Seeded locations: `Main Store` (hub), `Packed Stock` and `In Transit` (internal), `Bangalore Branch` and `Mysore Branch` (branches).
- Hub → branch stock flow: **Branch Operations → Dispatch Stock** moves stock into `In Transit`; the destination branch receives it from **Branch Stock Transfers → Receive**. The branch form offers only its own location as the source; the hub form offers hub-to-branch dispatch.
- Branch → hub return flow: a branch opens **Branch Operations → Dispatch Stock** (shown as **Return Stock to Head Office**), selects its own location as the source and `Main Store` as the destination, and sends stock into `In Transit`. The hub receives it from **Branch Stock Transfers → Receive**, which moves it into `Main Store`. A hub can receive only returns addressed to it; it cannot receive its own outbound dispatch on the branch's behalf.
- Both directions use the same audited `branch_transfers` record and paired `stock_transfers` legs. Stock becomes available at the destination only after receipt. Cancelling a dispatched leg restores it to the sending location. The transfer list and detail show the direction explicitly.
- Branch users see only their own branch's stock, bills, purchases, expenses, income and reports. Direct links to another branch's records return `403`.
- Hub users see all branches and can review each branch's overview, stock, accounts and users from **Branch Operations**.
- Remote help is an audited support session: the hub opens **Remote support** on one branch, works inside that branch, and exits when finished. Every action keeps the hub user id and also records the target `location_id`. Sensitive changes (backups, shop settings, roles, WhatsApp configuration, location master) are blocked while support mode is active.
- New roles: **Branch Admin**, **Branch Billing**, **Branch Inventory** and **Branch Accountant**. Each can only manage users and records inside its assigned branch.

Testing logins (all with password `admin123`; change them before real use):

| Username | Role | Location |
| --- | --- | --- |
| `admin` | Administrator (hub) | all branches |
| `blr_admin` | Branch Admin | Bangalore Branch |
| `blr_billing` | Branch Billing | Bangalore Branch |
| `blr_inventory` | Branch Inventory | Bangalore Branch |
| `mys_accountant` | Branch Accountant | Mysore Branch |

Every signed-in account, including the hub Administrator and all branch users, can change its own password from the user menu → **Change Password**. The form requires the current password, a new password of at least 8 characters, and a matching confirmation. Successful changes are audited as `password_changed`.

Upgrading an existing production database:

1. Take a full database backup first.
2. Import `database/migrations/phase11_branches.sql`. It is idempotent and safe to run more than once.
3. Import `database/seeders/seed.sql` to add the four branch roles, permissions and testing users.
4. Log in as an Administrator and assign each real branch user to its location under **Users**.

Run `php tests/branch_http_test.php` while the testing copy is served on port `8130` with `DB_NAME=dryfruits_pos_branch_test`. It verifies hub dispatch, branch return, both receipt legs, direction guards, branch isolation, role limits, support-mode auditing and sensitive-action blocking. The full suite is:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File ..\run_full_tests.ps1 -Mode branch
```

### 3.16 GST returns (GSTR-1 and GSTR-3B)

**Reports → GST Returns** prepares both portal-ready JSON files from the recorded GST data for a selected month:

- **GSTR-1** includes B2B invoices, inter-state B2C large invoices (B2CL, current ₹1,00,000 threshold), rate-wise B2C small supplies (B2CS), HSN summary and invoice document details.
- **GSTR-3B** includes outward taxable/non-GST supplies, inter-state supplies to unregistered buyers, eligible purchase ITC under `OTH`, simplified IGST-first set-off and cash payable per tax head.
- The screen shows an on-screen preview and warnings before either JSON is downloaded. Downloads are audited and require `reports.export`; viewing requires `reports.view`.

Set the shop GSTIN and two-digit state code under **Settings → Shop Profile** before generating a return. Customer/supplier GSTIN and state code are read from their party records, while line-level CGST/SGST/IGST and HSN come from saved sale and purchase items. The POS does not record reverse charge, credit/debit notes, exports, e-invoice IRNs or GSTR-2B reconciliation; those fields are reported as nil/empty and listed as review warnings.

The JSON follows the GSTN offline-utility structure and should be validated with the current GST portal offline tool before filing. Run `php tests/gst_return_test.php` for deterministic JSON checks and `php tests/gst_return_http_test.php` for the preview/download routes; both use disposable databases.

### 3.17 GSTIN address lookup for suppliers

**Settings → GST → GSTIN address lookup for suppliers** accepts a provider-neutral HTTPS JSON endpoint containing `{gstin}`, an optional encrypted API key, a custom auth header and prefix (`Bearer`, `Token`, blank/raw, or `None`). The API key is stored encrypted and only its last six characters are shown in the settings screen. The GST portal does not offer a free public GSTIN-to-address API, so a configured third-party provider is required.

On **Suppliers → New/Edit**, enter a 15-character GSTIN and choose **Fetch address**. The app fills name (only when empty), address, city, pincode, state and the two-digit GST state code from the provider response, but never saves until you submit the form. Responses may use common nested shapes such as `data.result` and common field names such as `legalName`, `address`, `city`, `stateCode` and `pincode`. The state code is always taken from the GSTIN itself, so a valid GSTIN such as `33AGTPP2979G2ZR` resolves to state code `33`.

**Purchases → New Purchase** also uses the selected supplier's GSTIN state code for **State of supply**, instead of defaulting to the shop state code such as `KA`. Walk-in suppliers still use the configured shop state code. New purchase records derive the GST mode from that supplier state, and the server re-checks it when the bill is saved so a stale form value cannot override it.

Run `php tests/gstin_lookup_test.php` for the injected-client service test and `php tests/gstin_lookup_http_test.php` for the settings, supplier form, endpoint and purchase-state checks; both use disposable databases and never contact a real provider.

### 3.18 Simultaneous login approval

The main shop owner (a hub Administrator) may stay signed in on any number of devices. Every other account, including Branch Admin and branch staff, is limited to **one active login** by default. If the same account signs in on another browser or device while the first session is still active, the second login is blocked with a message explaining that the main administrator must approve multiple logins. A failed-login lockout is not triggered by this block.

Only a hub Administrator can approve simultaneous logins. Open **Users → Edit** for that person and tick **Allow multiple logins**. The approval is per user, is shown as a badge in the user list, and is written to the audit log. Branch administrators and staff cannot grant or change this approval, even though they may edit ordinary user fields inside their own branch. Hub Administrator accounts are always exempt and display **Always allowed (main shop owner)** on their own form.

Active sessions are tracked in `user_sessions` with hashed session tokens, IP address, user agent and last-seen time. Sessions are refreshed on each request, closed on logout and ignored after 12 hours of inactivity so an abandoned browser does not block a legitimate login. Existing installations must run `database/migrations/phase14_multi_login.sql` once before using this build. Run `php tests/multi_login_test.php` and `php tests/multi_login_http_test.php` for deterministic coverage; both use disposable databases.

### 3.19 Financial year change and opening balances

The active financial year follows the Indian convention: **1 April to 31 March**. A hub Administrator can open **Settings → Financial Year** to see the current year, the exact next year and the balances that will be carried forward. The page reports the outstanding balance of every customer, supplier, cash account, bank account and chart-of-account before the change.

Clicking **Change to YYYY-YY** is a deliberate, audited year-end action. For the next year the app creates a financial-year record, stores a per-year opening/closing snapshot for each party and account, and copies the closing balance into that record's opening balance. It also updates the party/account `opening_balance` field so all existing ledgers and reports continue to show the correct opening for the newly active year. Outstanding `balance`/`current_balance` values are not altered, and historical sales, purchases, receipts and payments are never copied, deleted or rewritten.

The change is global (all branches share one accounting calendar), can only be done from the head office, and is blocked during remote support sessions. Repeating the same change is idempotent: an already-open next year is simply re-activated without duplicating snapshots or audit entries. Customer and supplier ledgers default to the active year's dates and show a clearly labelled `Opening Balance` row from that year's snapshot. A **Financial year** filter allows historical years to be reviewed without changing the active year.

Existing installations must run `database/migrations/phase15_financial_year.sql` once. It creates `financial_years` and `financial_year_balances`, adds the `financial_year.change` permission and seeds the active year from today's date. Run `php tests/financial_year_test.php` and `php tests/financial_year_http_test.php` for deterministic coverage; both use disposable databases.

### 3.20 Retail price calculation

The purchase price entered on a product is the **GST-inclusive price for 1 kg**. Retail price auto-fills at that purchase price plus a configurable hike, **25% by default**. Set the percentage in **Settings → GST Settings → Retail hike %** (0–1000, two decimals allowed); the saved value applies to product forms, quick-item dialogs and received purchase bills. The auto-filled retail price and MRP are rounded to the nearest rupee. Retail price remains editable on the product form and in the quick-item dialog used by purchase and POS bills. An edited retail price is remembered when the purchase price stays the same or falls: received purchase bills then update the purchase cost and MRP but keep the manual retail price. Whenever the purchase price increases, however, retail is recalculated from the **revised purchase price** using the configured hike and the manual flag is cleared. MRP is always set to the final retail price and cannot be edited separately. Pack selling prices are recalculated from the final retail price, whether it was auto-filled or entered manually.

Pack selling prices are derived **from the retail price only** and rounded to the nearest rupee:

| Pack | Calculation |
| --- | --- |
| 100 g | retail price / 10 |
| 50 g | retail price / 20 + 5 |
| 25 g | retail price / 40 + 5 |
| 20 g | retail price / 50 + 5 |
| 250 g | (100 g price − 2) × 2.5 |
| 500 g | (100 g price − 6) × 5 |
| 1 kg | retail price − (retail price × 6%) |

For example, a ₹1,000 inclusive purchase price gives a ₹1,250 retail price and MRP; the packs are ₹125 (100 g), ₹68 (50 g), ₹36 (25 g), ₹30 (20 g), ₹308 (250 g), ₹595 (500 g) and ₹1,175 (1 kg). Pack purchase costs remain proportional to the inclusive purchase price for profit reporting. Other gram weights fall back to a proportional retail price, also rounded to the nearest rupee.

When a purchase bill is received, the product master's purchase price is refreshed from the invoice line total **including GST**. If that cost is higher than the stored purchase price, retail/MRP are recalculated from the revised cost using the configured retail hike even when a manual retail price was set; for a lower or unchanged cost the manual retail price is kept. Stock batches continue to store the ex-GST cost so profit reports remain correct.

Because retail, MRP and pack prices are already GST-inclusive, `gst_inclusive_pricing` is enabled in fresh installs and switched on by the phase 16 migration so GST is not charged twice. Existing installations must run `database/migrations/phase16_pricing_units.sql` once to add the 20 g and 50 g units and set that flag, then `database/migrations/phase17_retail_price_manual.sql` once to remember manual retail edits, `database/migrations/phase18_25g_unit.sql` once to add the 25 g pack, and `database/migrations/phase19_retail_hike_percent.sql` once to add the configurable hike setting. Fresh installs already include all four changes. The code detects when phase 17 has not been applied yet and omits the `retail_price_manual` column from product saves, so older databases can still edit products without a duplicate-SKU-style warning; manual-retail memory is only available after that migration. Run `php tests/product_pricing_test.php` and `php tests/product_pricing_http_test.php` for deterministic coverage; both use disposable databases.

---

## 4. Local network (LAN) configuration

The app is designed for one shop server that other computers can reach over the LAN.

1. Keep MySQL bound to localhost. In `C:\xampp\mysql\bin\my.ini`:

   ```ini
   [mysqld]
   bind-address=127.0.0.1
   skip-networking
   ```

2. Allow Apache through Windows Firewall on port 80, preferably limited to your LAN subnet.
3. In Apache configuration, allow only your LAN subnet. Example:

   ```apache
   <Directory "C:/xampp/htdocs/dryfruits-pos/public">
       Require ip 192.168.1.0/24
   </Directory>
   ```

4. Find the server IP with `ipconfig`, for example `192.168.1.50`.
5. Other computers open `http://192.168.1.50/login`.
6. Do not forward port 80 or 3306 from the router to the internet.
7. Keep `config/`, `database/`, `storage/`, `resources/`, `app/` and `vendor/` outside the Apache document root where possible.

---

## 5. Database

Database name: `dryfruits_pos`.

The schema creates all tables required for the full 8-phase specification, including:

- Authentication: `users`, `roles`, `permissions`, `role_permissions`, `login_attempts`
- Business: `shop_settings`, `settings`, `document_sequences`, `financial_years`, `financial_year_balances`
- Product: `categories`, `brands`, `units`, `products`, `product_units`, `customer_prices`
- Inventory: `stock_batches`, `stock_movements`, `stock_adjustments`, `stock_transfers`, `stock_transfer_items`
- Parties: `customers`, `suppliers`
- Sales: `sales`, `sale_items`, `sale_payments`, `sales_returns`, `sales_return_items`, `credit_notes`, `credit_note_items`
- Purchase: `purchases`, `purchase_items`, `purchase_payments`, `purchase_orders`, `purchase_order_items`, `purchase_returns`, `purchase_return_items`, `debit_notes`, `debit_note_items`
- Quotation: `quotations`, `quotation_items`
- Accounting: `expense_categories`, `expenses`, `income`, `cash_accounts`, `bank_accounts`, `payment_methods`, `cash_transactions`, `chart_of_accounts`, `journal_entries`, `journal_entry_lines`
- GST: `tax_rates`
- Staff: `employees`, `attendance`, `salaries`
- System: `audit_logs`, `backups`

All quantities and financial values use `DECIMAL`, not `FLOAT` or `DOUBLE`. Historical transaction rows preserve product names, SKUs, barcodes, HSN codes, prices and tax rates. Financial documents are never hard-deleted by the application.

Phase 2 master-data deletion rules:

- Categories, brands and units are blocked from deletion while they are referenced.
- Products with transaction history are archived, not hard-deleted.
- Customers and suppliers are archived, not hard-deleted.
- Tax rates used by historical documents should be archived rather than removed.

Phase 3 stock rules:

- `stock_batches.location` lets the same product hold stock in multiple places.
- Every opening, adjustment and transfer posts signed rows to `stock_movements`; nothing is silently changed.
- `products.stock_qty` is always recalculated from batch quantities after a stock change.
- Batch quantity is never edited directly in the batch form; use an adjustment so the reason, user and movement are preserved.
- Transfers create a destination batch and paired inward/outward movements while keeping total product stock unchanged.
- Stock adjustments, transfers, batch edits and barcode assignment/clearing are permission-gated and audited.

Phase 4 billing rules:

- `products.stock_qty` remains derived from `stock_batches`; every completed sale locks the batch rows, deducts oldest-first, posts a signed `sale_deduct` movement and syncs the product quantity.
- Held bills do not move stock, cash or customer balances. Completing or resuming a held bill performs the full posting exactly once.
- Every non-held new POS bill must have Cash/UPI/Card payments summing to the invoice total. Reference numbers are not collected or required. Credit is not accepted on new POS sales.
- Cancelling a completed sale reverses the batch quantity, cash transaction, customer credit and audit state; a cancelled sale cannot be cancelled again.
- On new POS sales, `sale_payments.payment_method` is validated as an active `cash`, `upi` or `card` code; historical invoices retain older methods.
- Invoice and quotation numbers are generated inside a transaction from `document_sequences`, so concurrent bills cannot reuse a number.
- Sales, payments, holds, cancellations, quotations and settings changes are permission-gated and audited. Financial documents are never hard-deleted.

Phase 5 purchase and return rules:

- A draft purchase has no stock, batch or supplier-balance effect. Receiving a purchase creates batches, posts signed `purchase_add` movements, recalculates `products.stock_qty`, increases the supplier balance and audits the receive action.
- Cancelling a received purchase posts compensating stock movements and reverses the supplier balance. Cancellation is blocked while any active purchase return exists.
- Purchase orders never alter stock or balances. Receiving an order creates a received purchase with the captured batch/expiry details and the correct intra/inter-state GST split.
- Supplier payments are stored in `purchase_payments`. Each payment reduces the purchase balance, supplier balance and selected cash/bank account inside one transaction; all rows and audit entries remain for history.
- Purchase returns validate the remaining returnable quantity, deduct batch stock, reduce the supplier balance, record the refund and write `purchase_return_deduct` movements. Returns cannot exceed what was received and not already returned.
- Sales returns validate the remaining sold quantity, restore stock to the original sold batch, record the refund/customer adjustment and write `sale_return_add` movements. Batch cost comes from the original sale line's `cost_price`.
- Credit notes in `issued` status reduce the customer balance; cancelling an issued note restores the exact amount. Draft notes have no balance effect.
- Purchase, order, return, payment and credit-note numbers are generated transactionally from `document_sequences` and the Phase 5 prefixes. Purchase bills are the only financial record hard-deleted by this branch-testing build, and only after all linked stock, supplier and cash/bank effects are reversed and an audit entry is written. Sales bills and all other financial records are retained.

---

## 6. Testing and verification

### 6.1 Automated checks already run for this build

- `php tests/smoke.php` - **PASS**: 57 required schema tables, Phase 5 files, routes, sidebar module routes, views, upload protections, billing markers and category-wise discount controls verified.
- PHP lint on all non-vendor PHP files - **0 failures**.
- Fresh temporary MySQL import of `schema.sql` + `seed.sql` and the Phase 10 Cloud migration - PASS: Cloud opt-in columns, settings and permissions are present, and the migration is idempotent.
- Phase 2 regression HTTP + database integration test - **94/94 checks passed**.
- Phase 3 HTTP + database integration test - **163/163 checks passed**, covering:
  - all Phase 3 page renders and real sidebar links
  - barcode settings validation and persistence
  - item and category discount entry, validation, persistence and over-100 rejection
  - auto/custom barcode assignment, duplicate rejection, clearing, audit logs and per-barcode label counts
  - best-before date create, invalid-date rejection, later change and barcode-label rendering
  - label printing with company name, item name with gram, sale price, discount and offer price
  - exact 50mm x 25mm print page, top-only margin, other sides flush, compact thermal layout, larger name/price/number fonts and a smaller barcode graphic
  - assignment form shows each target's current barcode; base and pack-unit auto barcodes use distinct sequences
  - item discount priority and category discount fallback
  - opening stock batches, recalculated product quantities and signed opening movements
  - stock summary, valuation, low stock and expiry calculations from batch data
  - batch detail edits without direct quantity changes
  - add/deduct adjustments, over-deduction rejection, sequenced numbers and movements
  - completed transfers, destination batches, paired movements and unchanged total stock
  - CSRF rejection and role-based 403 denials for stock/barcode actions
- Phase 4 HTTP + database integration test - **317/317 checks passed**, covering:
  - all Phase 4 page renders, real sidebar links and no stale POS/sales roadmap links
  - retail/wholesale product search, price selection, GST rate and item/category discount defaults
  - completed retail sale with GST split, line discount, batch allocation, stock movement, cash ledger and audit rows
  - inter-state wholesale sale with IGST, bill discount, cash + UPI split payments and out-of-state place of supply
  - rejection of Credit / Udhaar on the new POS screen with no sale, customer-balance or payment side effects
  - held bill with no stock/cash side effects, resume, completion and original invoice number
  - cancellation reversal of stock, cash, movements and audit; double cancellation rejection
  - quotation create, totals, print, edit, status update and conversion traceability
  - printer settings persistence and validation; payment-method create, duplicate rejection and edit
  - invalid payment method, category-wise discount UI and barcode category fields, negative-stock sale completion/audit/cancellation, held-bill oversell, quotation oversell, dashboard popup, CSRF rejection and Billing Staff 403 denials
  - category-wise discount picker data, configured/custom percentages, matching-line application, reset behavior, raw item/category discount fields and scanner-added category metadata
  - Cash/UPI/Card-only payment options, absence of any reference field, auto-filled discounted invoice total and the final **You Save** print line
  - thermal right-margin default, persisted custom value and rejection of values outside 0–20 mm
- Phase 5 HTTP + database integration test - **131/131 checks passed**, covering:
  - all Phase 5 page renders, real sidebar links, detail pages and no PHP warnings
  - purchase draft/receive/cancel lifecycle with batch stock, supplier balance, movements and audit rows
  - cancellation blocked while an active purchase return exists
  - supplier payment reducing purchase balance, supplier balance and cash account
  - purchase return quantity validation, stock deduction, refund and audit
  - sales return quantity validation, original-batch restoration, cost price and audit
  - credit note create, issue, cancel and exact customer-balance restoration
  - purchase order create, receive, GST mode and generated purchase
  - JSON item lookups, CSRF rejection with no side effects, and role-based 403 denials for Billing Staff, Inventory Staff and Accountant
- Browser interaction check - **PASS**: applied a custom category discount to two matching lines only, reset them to the configured value, and applied another category discount to a barcode-scanned row. Phase 5 UI checks also received a draft purchase into stock, cancelled a purchase, recorded a supplier payment, created purchase and sales returns, created/issued/cancelled a credit note, and created/received a purchase order while confirming stock, balances, movements and audit rows in MySQL.
- `database/migrations/phase3.sql` was verified on a simulated Phase 2 database; location column, index, category discount column, settings and document sequences were all restored.
- `database/migrations/phase3_discounts.sql` was verified on a simulated earlier Phase 3 database; `categories.label_discount_percent` was restored, the price/discount block was enabled and the label size was set to `50x25`.
- `database/migrations/phase3_best_before.sql` and `database/migrations/phase4.sql` were verified on fresh and simulated earlier schemas; all Phase 4 columns, indexes, foreign keys and settings were present after the upgrade.
- `database/migrations/phase4_best_before_alerts.sql` and `database/migrations/phase4_negative_stock.sql` were verified on an older Phase 4 database; the alert settings, per-product alert window, `negative` batch status and `sale_stock_allocations` table were present after the upgrade.
- `database/migrations/phase5.sql` was verified on a fresh Phase 4-style database; `purchase_orders`, `purchase_order_items`, their indexes/foreign keys and all four Phase 5 prefix settings were present after the upgrade.
- Sales history HTTP test - **27/27 checks passed**, covering the transaction-style page layout, filter controls, summary totals, table columns, pay-later highlighting, custom date filtering and user filtering.
- Profit calculation test - **18/18 checks passed**, covering Dashboard, Profit report and P&L figures before and after a sales return, using ex-GST revenue and `cost_price × base_quantity`.
- WhatsApp Cloud API test - **35/35 checks passed**, covering token encryption, masked display, template payloads, opt-in enforcement, automatic/manual skip rules, webhook signature verification, delivery-status updates and malformed payload safety. The fake Graph client makes no live Meta requests.
- Cloud HTTP route check - **11/11 checks passed**, covering authenticated settings/log/resend UI, webhook verification challenge, invalid-signature rejection and valid signed webhook acceptance. Live Apache route check - **5/5 checks passed**.

Run the shipped smoke test yourself with:

```powershell
cd C:\xampp\htdocs\dryfruits-pos
php tests\smoke.php
```

### 6.2 Fresh install without demo data

1. Use a new database, for example `dryfruits_pos_test`.
2. Run the installer and leave demo data unchecked.
3. Log in with the administrator credentials you entered.
4. Confirm all dashboard cards show `0` or real counts.
5. Confirm no sales, stock or profit figures are invented.

### 6.3 Fresh install with demo data

Use a separate test database and tick demo data. Expected dashboard values:

- Today sales: `Rs 1,575.00`
- Today purchase: `Rs 2,150.00`
- Today expenses: `Rs 1,000.00`
- Gross profit: `Rs 650.00`
- Net profit: `-Rs 350.00`
- Total customers: `2`
- Total suppliers: `2`
- Low stock items: `2`
- UPI today: `Rs 75.00`
- Account balance: `Rs 62,925.00`
- Customer outstanding: `Rs 500.00`

Demo products include almonds, cashews, pistachios, walnuts, raisins, dates, figs, Brazil nuts, macadamia nuts and hazelnuts.

### 6.4 Manual Phase 2 checks

1. Open Products, then create a product with one extra unit row and a small valid PNG/JPG image.
2. Confirm the base unit row is added automatically and the extra conversion is saved.
3. Open Customers, create a customer and add a negotiated price row for that product.
4. Edit the customer and confirm the negotiated price is updated without duplicating rows.
5. Try to delete the product before it has transaction history; it should be hard-deleted.
6. Recreate a product and attach it to demo sale/purchase data; deletion should archive it instead.
7. Try to delete a category, brand or unit attached to a product; deletion should be blocked.
8. Open Settings and change shop, invoice and GST values; confirm they persist after refresh.
9. Add an HSN tax rate where CGST + SGST does not equal GST; it should be rejected.
10. Log in as a non-administrator role and confirm sensitive settings/product-delete actions are denied.

### 6.5 Manual Phase 3 checks

1. Open Barcode Settings and change the prefix, symbology, label size, copies and name/price switches; confirm they persist after refresh.
2. Open Barcode Management, assign an auto barcode to a product and a custom barcode to a pack unit; try to reuse the custom barcode and confirm it is rejected.
3. Set a discount on a category and leave the product item discount at zero; print that product's label and confirm the category discount and offer price appear.
4. Set an item discount on a product in the same category; print again and confirm the item discount overrides the category discount.
5. Select two barcodes, give each a different label count, print and confirm each barcode appears the requested number of times. Then print on a 50mm x 25mm thermal roll and confirm the dialog uses a 50 x 25 mm page, a top-only margin and no borders, with the offline SVG barcode, item name with gram and sale price fitting on one label.
6. Post opening stock for two batches in different locations; confirm Stock Summary, Valuation and Low Stock Alerts update from real batch data.
7. Deduct more than a batch contains and confirm the adjustment is rejected without changing stock.
8. Complete a transfer between locations and confirm the source batch falls, a destination batch appears and total product stock stays the same.
9. Open Stock Movements and confirm opening, adjustment and paired transfer movements are present with signed quantities.
10. Try the same stock or barcode actions as Billing Staff; they should be denied with `403`.

### 6.6 Manual Phase 4 checks

1. Open POS with opening stock available. Click the barcode scanner field and scan an assigned product or pack-unit barcode; confirm the correct item, unit, price, discount and GST are added automatically and that a second scan increments quantity. Also add a product from the dropdown, set quantity and discount, change its GST% and Incl./Excl. GST mode, and confirm the on-screen total matches the saved invoice total.
2. Complete a retail cash bill, then open the sale detail and printed invoice; confirm line items, CGST/SGST, payments and invoice number are correct.
3. Complete a wholesale bill for an out-of-state customer with GSTIN; confirm IGST is used and place of supply shows the customer state.
4. Enter two payment methods whose amounts do not add up to the invoice total; confirm the bill is rejected and stock is unchanged.
5. Hold a bill, confirm Stock Summary and Cash Account are unchanged, then resume and complete it; confirm stock, movements and cash are posted exactly once.
6. Cancel a completed bill, confirm stock and cash return to their original values, and confirm a second cancellation is rejected.
7. Create a quotation, print it, change its status, then convert it to a sale; confirm the quotation shows the converted invoice number.
8. In Printer Settings choose thermal or A4, copies, logo, GSTIN visibility and the thermal right margin (default 5 mm), then print an invoice and confirm the layout follows the setting.
9. Confirm the POS payment section offers only Cash, UPI and Card, has no reference field, and that the first payment follows the invoice total after entering a discount. Also print a discounted bill and confirm **You Save** is the last line.
10. Log in as Billing Staff and confirm cancellation, quotations, settings and attempts to post a Credit payment are rejected.

### 6.7 Manual Phase 5 checks

1. Create a draft purchase with batch and expiry details; confirm Stock Summary and Supplier Outstanding are unchanged. Receive it, then confirm batch quantity, `products.stock_qty`, supplier balance, stock movements and audit rows.
2. Try to cancel a purchase that has an active purchase return; confirm it is rejected with a clear message.
3. Record a supplier payment against an outstanding purchase; confirm purchase balance, supplier balance and the selected cash/bank account all decrease by the same amount and that the payment appears in history.
4. Create a purchase return and enter more than the remaining returnable quantity; confirm it is rejected. Then return a valid quantity and confirm stock is deducted and the supplier balance/refund is adjusted.
5. Complete a POS sale, then create a sales return for more than the sold quantity; confirm rejection, then return a valid quantity and confirm stock returns to the original batch with a `sale_return_add` movement.
6. Create a draft credit note; confirm the customer balance is unchanged. Issue it and confirm the balance falls. Cancel it and confirm the exact amount is restored.
7. Create a purchase order and confirm stock is untouched. Receive it with batch/expiry details and confirm a received purchase is created with the correct GST split and stock posted once.
8. Log in as Billing Staff, Inventory Staff and Accountant and confirm the Phase 5 permission boundaries described above.

### 6.8 Not yet tested

- Live GST API lookup was not performed because no `gak_...` API key was provided.
- Physical barcode scanner hardware was not connected; keyboard-wedge input was simulated with Enter-key events and exact product/pack-unit barcode lookup tests.
- A physical 50mm x 25mm thermal printer was not connected; label layout was verified from generated print HTML only.
- A physical invoice receipt printer was not connected; invoice output was verified from generated print HTML only.
- Full XAMPP Apache virtual-host/rewrite runtime was not exercised here; HTTP integration used the PHP built-in server with the front controller. Please verify the virtual-host install on your XAMPP setup.

---

## 7. Authentication and roles

The installer creates only the administrator account you specify. Seed roles and permissions are available.

Administrator has full access automatically. Other roles receive permissions through `role_permissions`:

- Manager: operations, approvals and reports
- Billing Staff: POS, printing and customer payments
- Inventory Staff: products, stock and purchases
- Accountant: expenses, accounts, ledgers and reports

Phase 2-8 sensitive actions are permission-gated and audited. For example, a Manager can view settings but cannot save shop settings or delete products; Billing Staff can view barcodes but cannot assign them or open stock screens, and can bill but cannot cancel sales, create credit sales, create quotations or change settings. Billing Staff is also denied purchases and sales returns; Inventory Staff can create purchases and purchase orders; Accountant can view supplier payments and issue credit notes. Opening stock, adjustments, transfers, batch edits, barcode changes, sales, holds, cancellations, quotations, purchases, orders, returns, supplier payments, credit notes, settings changes, role permission changes, backups and restores all write audit-log rows. Report exports need `reports.export`; backups need `backup.create`, `backup.download` or `backup.restore`.

---

## 8. Scope boundaries

All eight roadmap phases now have real database-backed screens. The following are intentionally out of scope and must not be treated as complete:

- Per-user permission overrides. Access control is role-based through `role_permissions`; there is no `user_permissions` table.
- Statutory payroll calculations, salary slips and statutory deductions. Phase 8 stores salary records and payment state only.
- Automatic scanned-PDF/OCR extraction and vendor-specific Vyapar mapping. Digital PDF text extraction works when Poppler `pdftotext` is available; scanned PDFs need a sample for an OCR provider decision.

Phase 7 reports and Phase 8 screens are backed by real records only. No hardcoded or dummy report rows, employees, attendance entries, salaries, roles, backups or audit rows are created by the app. The legacy `debit_notes` tables remain in the schema for compatibility only; there is no Debit Notes menu, permission or module because Debit Notes are not part of the approved Phase 5 scope.

---

## 9. Phase roadmap

1. **Phase 1 - approved:** setup, database, MVC, login, roles, sidebar, dashboard.
2. **Phase 2 - approved:** categories, brands, units, products, customers, suppliers and settings.
3. **Phase 3 - approved:** opening stock, batches, movements, adjustments, transfers, expiry, valuation and barcode management.
4. **Phase 4 - approved:** retail POS, wholesale POS, GST, discounts, split payments, held bills, quotations and invoice printing.
5. **Phase 5 - approved:** purchases, purchase orders, purchase returns, sales returns, credit notes and supplier payments.
6. **Phase 6 - approved:** expenses, income, cash, bank and accounting.
7. **Phase 7 - approved:** report screens, charts, CSV/Excel/PDF export, customer/supplier outstanding and cash flow.
8. **Phase 8 - current/complete, awaiting approval:** employees, attendance, salary, user management, role-based permission editing, backup/restore and audit logs.

Development stops after each phase for review and approval.
