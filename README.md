# Inventory Management System

A complete, production-ready **Inventory Management System** built with **PHP 8+**, **MySQL (InnoDB)**, **PDO**, **Bootstrap 5**, **Font Awesome**, and **Chart.js**.

Designed with a Dark Green (`#123D2B`) & Emerald Green (`#217A57`) executive dashboard theme, strict server-side security, row-locked atomic stock transactions, and live real-time analytics.

---

## Key Features

- **Secure Authentication & RBAC**: Session hardening, `password_hash()` / `password_verify()`, CSRF tokens on every state-changing form, idle session timeout, Admin & Staff roles enforced server-side, profile & password management, and a self-locking initial administrator setup (`setup.php`).
- **Real-Time Admin Dashboard**: 8 live MySQL KPI cards, Chart.js Stock Movement & Inventory Category charts, Low/Out-of-Stock Alerts, Top Stock Products, Recent Stock Transactions, and Recently Added Products.
- **Product Management**: Full CRUD, unique SKU/barcode validation, automatic stock valuation & status indicators, secure MIME-validated image uploads (`uploads/products/`), search & multi-filter catalog, and immutable stock integrity (stock quantity cannot be edited directly without a transaction).
- **Category Management**: CRUD, search, live product counts, and deletion protection requiring reassignment of assigned products before deleting a category.
- **Supplier & Customer Management**: Validated contact details, vendor/customer detail views with linked products, purchase orders, and customer lifetime invoice history.
- **Atomic Stock Control**: Stock In, Stock Out, Stock Adjustment (cycle count reconciliation), and immutable Stock History using MySQL transactions and `SELECT ... FOR UPDATE` row locking to prevent negative stock and race conditions.
- **Purchases & Sales with Printable Invoices**: Multi-item purchase orders (Pending / Received / Cancelled, once-only stock receipt protection), multi-item sales with live stock validation, discounts, payment methods, automatic stock deduction, and print-ready sales invoices.
- **11 Live Reports + CSV Export**: Daily Inventory, Monthly Inventory, Product Stock, Low Stock, Out of Stock, Stock In, Stock Out, Purchases, Sales, Inventory Valuation, and Supplier reports with date filters, search, print view, and formula-safe CSV export.
- **Notification Center & Audit Logs**: Automatic alerts for Low Stock, Out of Stock, New Sales, New Purchases, and Stock Adjustments, plus Admin-only User Management and full activity logging.

---

## Windows XAMPP Installation Guide

Follow these steps to install and run the application locally on Windows:

### 1. Install XAMPP
Download and install **XAMPP (PHP 8.0 or higher)** from [apachefriends.org](https://www.apachefriends.org/).

### 2. Start Apache
Open the **XAMPP Control Panel** and click **Start** next to **Apache**.

### 3. Start MySQL
In the **XAMPP Control Panel**, click **Start** next to **MySQL**.

### 4. Copy the Project Folder
Copy (or clone) the `inventory-management-system` folder into your XAMPP `htdocs` directory:
```text
C:\xampp\htdocs\inventory-management-system
```

### 5. Open phpMyAdmin
Open your web browser and navigate to:
```text
http://localhost/phpmyadmin/
```

### 6. Create the Database `inventory_db`
1. Click **New** in the left sidebar of phpMyAdmin.
2. Enter Database Name: `inventory_db`
3. Select Collation: `utf8mb4_unicode_ci`
4. Click **Create**.

### 7. Import `database.sql`
1. Select `inventory_db` in phpMyAdmin.
2. Click the **Import** tab.
3. Click **Choose File** and select `C:\xampp\htdocs\inventory-management-system\database.sql`.
4. Scroll down and click **Import** (or **Go**).

> This creates all 12 InnoDB tables with foreign keys, indexes, and safe sample data (categories, suppliers, products, customers, purchases, sales, stock transactions, and notifications). No plain-text or default passwords are stored in `database.sql`.

### 8. Configure Database Credentials Safely
By default, `config/database.php` works out-of-the-box with standard XAMPP settings (`127.0.0.1`, database `inventory_db`, user `root`, empty password).

For custom MySQL credentials (recommended — never commit passwords to GitHub):
1. Copy `config/config.local.example.php` to `config/config.local.php` (already listed in `.gitignore`).
2. Update `db_host`, `db_name`, `db_user`, `db_pass`, and `currency_symbol` inside `config/config.local.php`.
3. Alternatively, set environment variables: `IMS_DB_HOST`, `IMS_DB_PORT`, `IMS_DB_NAME`, `IMS_DB_USER`, `IMS_DB_PASS`.

### 9. Run the Project
Open your browser and visit:
```text
http://localhost/inventory-management-system/
```

### 10. Create the Initial Administrator Account Securely
1. On your first visit, the application detects that no administrator account exists yet and automatically redirects you to:
   ```text
   http://localhost/inventory-management-system/setup.php
   ```
2. Enter your **Full Name**, **Username**, **Email Address**, and a strong **Password** (minimum 8 characters including letters and numbers).
3. Submit the form. Your password is hashed with PHP's `password_hash()` and saved to the `users` table with role `admin`.
4. Once the first admin account is created, `setup.php` **permanently locks itself** and cannot be run again.
5. Sign in at `http://localhost/inventory-management-system/login.php` with your new Administrator account.
6. To create Staff accounts, open **User Management** from the left sidebar.

---

## Project Structure

```text
inventory-management-system/
├── index.php                 # Entry router (Setup -> Login -> Dashboard)
├── setup.php                 # Self-locking secure initial Admin setup
├── login.php                 # Authentication page
├── logout.php                # CSRF-protected logout handler
├── profile.php               # User profile & change password
├── database.sql              # Complete 12-table MySQL schema & sample data
├── .gitignore                # Protects local secrets & uploaded files
├── config/
│   ├── database.php          # PDO connection & app configuration
│   └── config.local.example.php
├── includes/
│   ├── auth.php              # Session security, login, RBAC guards
│   ├── functions.php         # Validation, CSRF, uploads, atomic stock engine
│   ├── header.php
│   ├── sidebar.php
│   ├── navbar.php
│   └── footer.php
├── dashboard/index.php       # Live KPI dashboard & Chart.js analytics
├── products/                 # index.php, create.php, edit.php, view.php, delete.php
├── categories/index.php      # Category CRUD with reassignment protection
├── suppliers/index.php       # Supplier CRUD & supplier detail panel
├── customers/index.php       # Customer CRUD & purchase history panel
├── stock/                    # index.php, stock-in.php, stock-out.php, adjustment.php, history.php
├── purchases/                # index.php, create.php, view.php (once-only receipt)
├── sales/                    # index.php, create.php, invoice.php (printable)
├── reports/index.php         # 11 reports with filters, print & CSV export
├── users/index.php           # Admin-only account management & activity logs
├── notifications/index.php   # Notification center
├── assets/
│   ├── css/style.css
│   ├── js/script.js
│   └── images/placeholder-product.svg
└── uploads/products/         # Protected image upload directory (.htaccess)
```

---

## Security Highlights

- **SQL Injection Prevention**: 100% PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`).
- **XSS Prevention**: Consistent `htmlspecialchars()` output escaping via the `e()` helper.
- **CSRF Protection**: Cryptographic per-session tokens verified via `hash_equals()` on all POST forms.
- **Password Security**: `password_hash(..., PASSWORD_DEFAULT)` and `password_verify()` with automatic `password_needs_rehash()`.
- **Session Security**: `HttpOnly`, `SameSite=Lax`, strict session mode, session ID regeneration on login/password change, and 30-minute idle timeout.
- **Safe File Uploads**: Real MIME inspection via `finfo`, `getimagesize()` check, strict extension whitelist, 2 MB size cap, randomized filenames, and `.htaccess` blocking script execution inside `uploads/products/`.
- **Atomic Inventory Integrity**: Row-level `SELECT ... FOR UPDATE` locks inside MySQL transactions prevent negative stock, duplicate purchase receipts, and unlogged quantity edits.
