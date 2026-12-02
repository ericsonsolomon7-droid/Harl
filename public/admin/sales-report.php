<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\escapeHtml;
use function Bookstore\Support\formatGhs;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$storePath = dirname($basePath) === '.' ? '' : dirname($basePath);
$period = is_string($_GET['period'] ?? null) && in_array($_GET['period'], ['daily', 'weekly', 'monthly'], true)
    ? $_GET['period']
    : 'daily';
$report = [
    'daily' => ['expression' => 'DATE_FORMAT(placed_at, \'%Y-%m-%d\')', 'interval' => '30 DAY', 'label' => 'Daily · last 30 days'],
    'weekly' => ['expression' => 'DATE_FORMAT(DATE_SUB(DATE(placed_at), INTERVAL WEEKDAY(placed_at) DAY), \'%Y-%m-%d\')', 'interval' => '12 WEEK', 'label' => 'Weekly · last 12 weeks'],
    'monthly' => ['expression' => 'DATE_FORMAT(placed_at, \'%Y-%m-01\')', 'interval' => '12 MONTH', 'label' => 'Monthly · last 12 months'],
][$period];
$pageTitle = 'Sales report';
$searchQuery = '';

try {
    $pdo = database();
    requireRole($pdo, 'admin', $storePath . '/login.php');
    $sql = 'SELECT ' . $report['expression'] . ' AS bucket,
                   COUNT(*) AS order_count, SUM(total_amount) AS gross_sales
            FROM orders
            WHERE payment_status = \'paid\' AND order_status <> \'cancelled\'
              AND placed_at >= DATE_SUB(CURRENT_DATE, INTERVAL ' . $report['interval'] . ')
            GROUP BY bucket ORDER BY bucket';
    $rows = $pdo->query($sql)->fetchAll();
    $totalSales = array_sum(array_map(static fn (array $row): float => (float) $row['gross_sales'], $rows));
    $totalOrders = array_sum(array_map(static fn (array $row): int => (int) $row['order_count'], $rows));
    $maxSales = max(1.0, ...array_map(static fn (array $row): float => (float) $row['gross_sales'], $rows ?: [['gross_sales' => 0]]));
} catch (PDOException $exception) {
    error_log('BookHub sales report database error: ' . $exception->getMessage());
    http_response_code(503);
    require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . 'database-unavailable.php';
    exit;
}

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'header.php';
?>
<section class="admin-report">
  <header class="admin-page-heading">
    <div><span class="admin-eyebrow">REVENUE &amp; ORDERS</span><h1>Sales report</h1><p>Only confirmed paid orders are included; cancelled orders are excluded.</p></div>
  </header>
  <section class="admin-metrics">
    <article><span>Recorded sales</span><strong><?= escapeHtml(formatGhs($totalSales)) ?></strong><small><?= escapeHtml($report['label']) ?></small></article>
    <article><span>Paid orders</span><strong><?= (int) $totalOrders ?></strong><small>Within the selected period</small></article>
  </section>
  <section class="admin-panel">
    <div class="admin-section-heading"><div><span class="admin-eyebrow">SALES OVER TIME</span><h2><?= escapeHtml($report['label']) ?></h2></div>
      <nav class="report-periods" aria-label="Report period">
        <?php foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $value => $label): ?>
          <a class="<?= $period === $value ? 'is-selected' : '' ?>" href="<?= escapeHtml($basePath) ?>/sales-report.php?period=<?= escapeHtml($value) ?>"><?= escapeHtml($label) ?></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <?php if ($rows === []): ?>
      <p class="admin-empty">No paid sales were recorded in this period.</p>
    <?php else: ?>
      <div class="sales-bars" role="img" aria-label="Sales bar chart for <?= escapeHtml($report['label']) ?>">
        <?php foreach ($rows as $row): ?>
          <?php $width = max(2, (int) round(((float) $row['gross_sales'] / $maxSales) * 100)); ?>
          <div class="sales-bar-row"><span><?= escapeHtml(date('M j, Y', strtotime($row['bucket']))) ?></span><div><i style="width: <?= $width ?>%"></i></div><strong><?= escapeHtml(formatGhs($row['gross_sales'])) ?></strong></div>
        <?php endforeach; ?>
      </div>
      <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Period</th><th>Paid orders</th><th>Sales (GH₵)</th></tr></thead><tbody>
      <?php foreach ($rows as $row): ?><tr><td><?= escapeHtml(date('M j, Y', strtotime($row['bucket']))) ?></td><td><?= (int) $row['order_count'] ?></td><td><?= escapeHtml(formatGhs($row['gross_sales'])) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
</section>
<?php require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
