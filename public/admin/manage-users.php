<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\consumeFlashMessage;
use function Bookstore\Support\csrfToken;
use function Bookstore\Support\escapeHtml;
use function Bookstore\Support\setFlashMessage;
use function Bookstore\Support\verifyCsrfToken;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'flash.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'security.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$storePath = dirname($basePath) === '.' ? '' : dirname($basePath);
$pageTitle = 'Manage users';
$searchQuery = '';
$currentAdmin = null;

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST'], true)) {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method not allowed.');
    }
    $pdo = database();
    $currentAdmin = requireRole($pdo, 'admin', $storePath . '/login.php');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(400);
            throw new DomainException('This form expired. Refresh the page and try again.');
        }
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $action = $_POST['action'] ?? '';
        if ($targetId === false || !in_array($action, ['suspend', 'activate'], true)) {
            throw new DomainException('Choose a valid user action.');
        }
        if ((int) $targetId === (int) $currentAdmin['id']) {
            throw new DomainException('You cannot suspend your own administrator account.');
        }
        $pdo->beginTransaction();
        $update = $pdo->prepare(
            'UPDATE users SET status = :status, session_version = session_version + 1
             WHERE id = :user_id AND role <> \'admin\''
        );
        $newStatus = $action === 'suspend' ? 'suspended' : 'active';
        $update->execute(['status' => $newStatus, 'user_id' => (int) $targetId]);
        if ($update->rowCount() !== 1) {
            $check = $pdo->prepare('SELECT status FROM users WHERE id = :user_id AND role <> \'admin\'');
            $check->execute(['user_id' => (int) $targetId]);
            if ($check->fetchColumn() === false) {
                throw new DomainException('That non-administrator account could not be found.');
            }
        }
        $audit = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, details, ip_address)
             VALUES (:user_id, :action, :details, :ip_address)'
        );
        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
        $ipAddress = is_string($remoteAddress) ? inet_pton($remoteAddress) : false;
        $audit->bindValue(':user_id', (int) $currentAdmin['id'], PDO::PARAM_INT);
        $audit->bindValue(':action', $action === 'suspend' ? 'user.suspended' : 'user.activated', PDO::PARAM_STR);
        $audit->bindValue(':details', json_encode(['target_user_id' => (int) $targetId], JSON_THROW_ON_ERROR), PDO::PARAM_STR);
        $audit->bindValue(':ip_address', $ipAddress === false ? null : $ipAddress, $ipAddress === false ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $audit->execute();
        $pdo->commit();
        setFlashMessage('success', 'The account status has been updated.');
        header('Location: ' . $basePath . '/manage-users.php', true, 303);
        exit;
    }
    $users = $pdo->query(
        'SELECT id, first_name, last_name, email, phone, role, status, created_at
         FROM users ORDER BY created_at DESC, id DESC LIMIT 250'
    )->fetchAll();
    $flashMessage = consumeFlashMessage();
} catch (DomainException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $errorMessage = $exception->getMessage();
    $users = [];
    $flashMessage = null;
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('BookHub user management database error: ' . $exception->getMessage());
    http_response_code(503);
    require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . 'database-unavailable.php';
    exit;
}

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'header.php';
?>
<?php if (!empty($errorMessage)): ?><p class="form-notice form-notice-error" role="alert"><?= escapeHtml($errorMessage) ?></p><?php endif; ?>
<?php if ($flashMessage !== null): ?><p class="form-notice form-notice-success" role="status"><?= escapeHtml($flashMessage['message']) ?></p><?php endif; ?>
<header class="admin-page-heading"><div><span class="admin-eyebrow">ACCOUNT ACCESS</span><h1>Manage users</h1><p>Reader and seller accounts. Administrator accounts are protected from suspension here.</p></div></header>
<section class="admin-panel">
  <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>User</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Joined</th><th>Action</th></tr></thead><tbody>
  <?php foreach ($users as $account): ?>
    <tr>
      <td><?= escapeHtml($account['first_name'] . ' ' . $account['last_name']) ?></td>
      <td><?= escapeHtml($account['email']) ?></td>
      <td><?= escapeHtml($account['phone'] ?? '—') ?></td>
      <td><?= escapeHtml(ucfirst($account['role'])) ?></td>
      <td><span class="admin-status"><?= escapeHtml(ucfirst($account['status'])) ?></span></td>
      <td><?= escapeHtml(date('M j, Y', strtotime($account['created_at']))) ?></td>
      <td>
        <?php if ($account['role'] !== 'admin'): ?>
          <form method="post" action="<?= escapeHtml($basePath) ?>/manage-users.php" class="user-status-form">
            <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
            <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
            <?php if ($account['status'] === 'active'): ?>
              <button class="admin-button admin-button-danger" name="action" value="suspend" type="submit">Suspend</button>
            <?php else: ?>
              <button class="admin-button" name="action" value="activate" type="submit">Activate</button>
            <?php endif; ?>
          </form>
        <?php else: ?>Protected<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
