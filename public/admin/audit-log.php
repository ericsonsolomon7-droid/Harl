<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\escapeHtml;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$pageTitle = 'Audit log';
$searchQuery = '';

try {
    $pdo = database();
    requireRole($pdo, 'admin', $basePath . '/login.php');
    $rows = $pdo->query(
        'SELECT a.action, a.details, a.ip_address, a.created_at,
                u.first_name, u.last_name, u.email
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.user_id
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT 250'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log('BookHub audit log database error: ' . $exception->getMessage());
    http_response_code(503);
    require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . 'database-unavailable.php';
    exit;
}

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'header.php';
?>
<section class="admin-report">
  <header class="admin-page-heading"><div><span class="admin-eyebrow">SECURITY &amp; ACTIVITY</span><h1>Audit log</h1><p>Most recent 250 account and marketplace events.</p></div></header>
  <section class="admin-panel">
    <?php if ($rows === []): ?><p class="admin-empty">No activity has been recorded yet.</p><?php else: ?>
      <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP address</th></tr></thead><tbody>
      <?php foreach ($rows as $row): ?>
        <?php
        $details = is_string($row['details']) ? json_decode($row['details'], true) : null;
        $ipAddress = is_string($row['ip_address']) && in_array(strlen($row['ip_address']), [4, 16], true)
            ? inet_ntop($row['ip_address'])
            : false;
        ?>
        <tr><td><?= escapeHtml(date('M j, Y g:i a', strtotime($row['created_at']))) ?></td>
          <td><?= escapeHtml(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: ($row['email'] ?? 'Deleted user')) ?></td>
          <td><span class="admin-status"><?= escapeHtml($row['action']) ?></span></td>
          <td><?= escapeHtml(is_array($details) ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '') ?></td>
          <td><?= escapeHtml($ipAddress === false ? '—' : $ipAddress) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
</section>
<?php require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
