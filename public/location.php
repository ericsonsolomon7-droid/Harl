<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Support\csrfToken;
use function Bookstore\Support\escapeHtml;
use function Bookstore\Support\verifyCsrfToken;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'security.php';

bootstrap();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($requestMethod, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed.');
}
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$pageTitle = 'Location and contact';
$searchQuery = '';
$errorMessage = '';
$success = false;
$csrfToken = csrfToken();
$fields = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];

if ($requestMethod === 'POST') {
    foreach ($fields as $key => $value) {
        $raw = $_POST[$key] ?? '';
        $fields[$key] = is_string($raw) ? trim($raw) : '';
    }
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        $errorMessage = 'This form expired. Refresh the page and try again.';
    } elseif (
        $fields['name'] === '' || strlen($fields['name']) > 200
        || !filter_var($fields['email'], FILTER_VALIDATE_EMAIL) || strlen($fields['email']) > 254
        || ($fields['phone'] !== '' && strlen($fields['phone']) > 30)
        || $fields['subject'] === '' || strlen($fields['subject']) > 200
        || $fields['message'] === '' || strlen($fields['message']) > 5000
    ) {
        $errorMessage = 'Complete each required field with valid contact details.';
    } else {
        try {
            $pdo = database();
            $insert = $pdo->prepare(
                'INSERT INTO contact_messages (name, email, phone, subject, message)
                 VALUES (:name, :email, :phone, :subject, :message)'
            );
            $insert->execute([
                'name' => $fields['name'],
                'email' => strtolower($fields['email']),
                'phone' => $fields['phone'] !== '' ? $fields['phone'] : null,
                'subject' => $fields['subject'],
                'message' => $fields['message'],
            ]);
            $success = true;
            $fields = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];
        } catch (PDOException $exception) {
            error_log('BookHub contact form database error: ' . $exception->getMessage());
            http_response_code(503);
            $errorMessage = 'We could not send your message just now. Please try again later.';
        }
    }
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>
<main id="main-content" class="customer-page location-page">
  <header class="customer-heading">
    <span class="eyebrow">ROOTED IN GHANA</span>
    <h1>Visit or write to us.</h1>
    <p>BookHub Ghana serves readers, authors, and bookshops from Accra.</p>
  </header>
  <div class="location-grid">
    <section class="customer-panel location-details">
      <span class="eyebrow">BOOKHUB GHANA</span>
      <h2>Accra, Ghana</h2>
      <p>Accra<br>Greater Accra Region, Ghana<br>Office visits by appointment.</p>
      <p><strong>Hours</strong><br>Monday–Friday · 9:00 AM–5:00 PM<br>Saturday · 10:00 AM–2:00 PM<br>Sunday · Closed</p>
      <p><strong>Contact</strong><br>Send us a message using the form and our team will follow up.</p>
      <iframe title="Map of Accra, Ghana" src="https://maps.google.com/maps?q=Accra%2C%20Ghana&amp;output=embed" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
    </section>
    <section class="customer-panel">
      <h2>Send us a message</h2>
      <?php if ($success): ?><p class="form-notice form-notice-success" role="status">Thanks — your message has been received.</p><?php endif; ?>
      <?php if ($errorMessage !== ''): ?><p class="form-notice form-notice-error" role="alert"><?= escapeHtml($errorMessage) ?></p><?php endif; ?>
      <form class="customer-form" method="post" action="<?= escapeHtml($basePath) ?>/location.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <label>Name<input name="name" maxlength="200" value="<?= escapeHtml($fields['name']) ?>" required></label>
        <label>Email<input name="email" type="email" maxlength="254" value="<?= escapeHtml($fields['email']) ?>" required></label>
        <label>Phone (optional)<input name="phone" type="tel" maxlength="30" value="<?= escapeHtml($fields['phone']) ?>"></label>
        <label>Subject<input name="subject" maxlength="200" value="<?= escapeHtml($fields['subject']) ?>" required></label>
        <label>Message<textarea name="message" maxlength="5000" rows="6" required><?= escapeHtml($fields['message']) ?></textarea></label>
        <button class="button button-dark" type="submit">Send message</button>
      </form>
    </section>
  </div>
</main>
<?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
