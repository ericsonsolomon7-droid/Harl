# BookHub Ghana

A PHP 8+ and MySQL bookstore application for local development with XAMPP. The system will use server-rendered HTML, custom CSS, vanilla JavaScript, and PDO; it will not depend on a PHP framework or frontend framework.

## Project status

The normalized MySQL schema, PDO connection helper, responsive database-backed storefront, protected customer accounts, seller portal, and transactional checkout are implemented. Checkout supports Cash on Delivery and Paystack-hosted card/mobile-money payments. Paystack payments are only marked paid after the server verifies the transaction; signed webhooks and the customer return callback both use the same verification and settlement flow. PHP/MySQL runtime checks are pending because command-line tools are unavailable in this workspace.

## Planned implementation

1. **Workspace and initialization — implemented** — inspect the environment, establish project conventions, and initialize Git.
2. **Database foundation — implemented, import unverified** — create `bookstore_db`, schema/sample records, and PDO configuration.
3. **UI foundation — implemented, browser unverified** — create responsive shared layouts and database-backed storefront.
4. **Catalogue and search — implemented, runtime unverified** — add listings, details, filters, sorting, and pagination.
5. **Authentication and access control — implemented, runtime unverified** — add session/CSRF protections, customer sign-in and registration, throttling, and role-check helpers.
6. **Customer accounts — implemented, runtime unverified** — add protected profile/password settings, address management, wishlist management, and paginated order history.
7. **Cart and checkout — implemented, runtime unverified** — persist customer carts, calculate totals from current database prices/settings, and validate coupons, addresses, and stock.
8. **Orders and inventory — partially implemented, runtime unverified** — place Cash-on-Delivery and Paystack orders transactionally, deduct stock, record inventory movements, manage order transitions, and restore eligible unpaid/failed cancellations; catalogue/inventory administration and refunds remain.
9. **Payments — implemented, runtime unverified** — Paystack hosted checkout, transaction verification, signed webhooks, retry handling, and digital-book entitlements; Cash on Delivery remains unpaid until an administrator records collection. Refund processing is not implemented.
10. **Administration — partially implemented, runtime unverified** — protected real-query overview and order desk; catalogue, customer, and direct inventory management remain.
11. **Reports** — build database-backed analytics, printable reports, and CSV export.
12. **Notifications and reviews** — add configurable email delivery and moderated, purchase-verified reviews.
13. **Security and verification** — run focused checks and address findings; report only tests actually performed.
14. **Documentation and final verification** — complete academic and operational documentation and verify the assembled system.

## Planned structure

```text
app/
  Controllers/
  Middleware/
  Models/
  Services/
  Views/
config/
database/
docs/
public/
  assets/
storage/
```

## Local setup

1. Install XAMPP with PHP 8+ (`pdo_mysql` enabled) and MySQL 8.0.16+, then place this project under the XAMPP `htdocs` directory.
2. Copy `.env.example` to `.env` and set local database and application values. Do not commit `.env`.
3. Import `database/bookstore.sql` through phpMyAdmin into a new `bookstore_db`. The installer does not drop existing data; it is intended for a fresh database.
4. Create the initial admin using the CLI instructions below. The installer does not seed a shared/default admin password.
5. Open `http://localhost/Harl/public/` through Apache. The project root and sensitive configuration directories are blocked by `.htaccess`; for deployment, configure Apache's document root to `public/`.

### Initial administrator

The one-time CLI script uses PHP `password_hash()` and refuses to create another admin when one already exists. Do not put the password in `.env`, source code, or a command-line argument. In PowerShell, enter it through a hidden prompt:

```powershell
$secure = Read-Host "Initial administrator password" -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
  $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
  & "C:\xampp\php\php.exe" ".\database\create_admin.php"
} finally {
  Remove-Item Env:\ADMIN_PASSWORD -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
```

The script prompts for the administrator's name and email. Use a password with at least 12 characters and no more than 72 bytes. To reset an existing administrator, use the same hidden PowerShell prompt and run `database\reset_admin_password.php` instead; it updates only an existing admin account, increments its session version to invalidate existing authenticated sessions on their next protected request, and does not change its role or status.

### Current local database

This workspace's ignored `.env` is configured to connect to the existing XAMPP database `harl` at `127.0.0.1:3306`. It already contains the required 25 tables and 10 active sample books, so it was not re-imported or modified during configuration. Fresh installations may continue to use `bookstore_db`; set `DB_DATABASE` in `.env` to match the database you intend to use.

## Validation status

Static checks for required tables, sample books, catalogue filters, customer/admin authorization, CSRF-protected POST forms, CSS balance, and whitespace passed. Checkout recalculates coupons and totals on the server and transactionally stores orders, stock deductions, payment records, shipments, and cart clearing. Paystack callback/webhook settlement checks the provider reference, exact GHS amount, currency, and order metadata before recording payment or granting digital-book access. Admin cancellation/restock and COD collection are also transactional and activity-logged. PHP linting, live Paystack tests, and MySQL import/queries have not been run because the required command-line tools and credentials are unavailable in this workspace.

## Configuration

`.env.example` contains non-secret development placeholders only. Use environment-specific values in `.env`; do not store live credentials or provider API keys in source control.

### Paystack checkout

1. Enable the PHP cURL extension (`extension=curl` in XAMPP's `php.ini`). The Docker image installs the extension automatically.
2. Set `PAYSTACK_SECRET_KEY` in `.env` to a Paystack test key while developing. Never put the key in PHP, browser JavaScript, or a committed file. The online option appears only when a valid key and cURL are available.
3. Keep `APP_URL` set to the externally reachable base URL of the `public/` directory. Paystack returns to `PAYSTACK_CALLBACK_URL` when set; otherwise, the app uses `<APP_URL>/paystack-callback.php`. Non-local callback URLs must use HTTPS.
4. In the Paystack dashboard, configure the webhook URL as `<APP_URL>/paystack-webhook.php`. The webhook validates `x-paystack-signature`; both callback and webhook independently verify the reference, amount, currency, and BookHub order metadata against Paystack's API.
5. Test successful and abandoned payments with Paystack test credentials before switching to live keys. A browser redirect alone never marks an order paid. Refunds must currently be handled and reconciled manually in the Paystack dashboard.

### Railway deployment

The production site is hosted at `https://harl-production.up.railway.app`. Attach persistent Railway volumes to the Harl service at both `/var/www/html/storage/uploads/ebooks` (private book PDFs) and `/var/www/html/public/uploads/sellers` (seller logos and book covers). The container startup prepares these directories for Apache; uploaded files otherwise may be lost when the service is redeployed.

Set `APP_URL=https://harl-production.up.railway.app`, `PAYSTACK_CALLBACK_URL=https://harl-production.up.railway.app/paystack-callback.php`, and the Paystack secret key in Railway's service variables. Configure the Paystack webhook as `https://harl-production.up.railway.app/paystack-webhook.php`. Keep live keys in Railway, never in GitHub or chat. For an existing production database, back it up and verify which migrations have already run before applying any; do not import the fresh-install schema over it.

## BookHub Ghana marketplace and digital library

The storefront is branded BookHub Ghana (“Where Readers, Authors & Bookshops Meet”). Existing `customer` accounts are readers; approved `seller` accounts can register as authors, bookshops, publishers, or other sellers. Both seller types use the protected seller portal and administrator-reviewed listings.

The schema at `database/bookstore.sql` includes the digital-library tables and columns for a fresh installation. When upgrading an existing installation created before this feature, back up the database and run `database/migrations/002_digital_library.sql` once after the marketplace migration. Keep the Apache document root at `public/`; uploaded full and sample PDFs are stored under `storage/uploads/ebooks`, outside the public directory. Sellers must upload a separate sample PDF containing no more than the first five pages and a full-book PDF. The application serves the sample publicly and serves a full PDF only when a matching purchase is linked to a paid, non-cancelled order.

Order payment processing supports Cash on Delivery and Paystack checkout. The admin records a COD collection only after payment is received; Paystack orders are marked paid only after server-side verification, and verified payments create ebook entitlements. Card and supported mobile-money options are provided by Paystack's hosted checkout; provider availability is controlled by the Paystack account. Other direct MoMo integrations and refund processing are not implemented.

`public/my-library.php` lists available previews and owned books. `public/read-book.php` enforces server-side PDF access, `public/services.php` describes author and bookshop services, `public/location.php` stores contact requests, and the admin pages provide paid-sales reports, user status management, and audit history. Reviews are accepted only from a customer with a paid, non-cancelled order containing that book.
