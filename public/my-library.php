<?php
declare(strict_types=1);

use Bookstore\Services\DigitalLibrary;
use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\bookCoverPath;
use function Bookstore\Support\escapeHtml;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'DigitalLibrary.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$pageTitle = 'My library';
$searchQuery = '';

try {
    $pdo = database();
    $reader = requireRole($pdo, 'customer', $basePath . '/login.php');
    $books = (new DigitalLibrary($pdo))->booksForReader((int) $reader['id']);
} catch (PDOException $exception) {
    error_log('BookHub digital library database error: ' . $exception->getMessage());
    http_response_code(503);
    require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . 'database-unavailable.php';
    exit;
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>
<main id="main-content" class="customer-page">
  <header class="customer-heading">
    <span class="eyebrow">YOUR READING SHELF</span>
    <h1>My library</h1>
    <p>Purchased books unlock after payment is confirmed. Free previews are available while you explore.</p>
  </header>
  <?php if ($books === []): ?>
    <section class="customer-panel customer-empty">
      <h2>Your shelf is waiting.</h2>
      <p>Browse books with a digital preview, or find your next read in the catalogue.</p>
      <a class="button button-dark" href="<?= escapeHtml($basePath) ?>/books.php">Explore books</a>
    </section>
  <?php else: ?>
    <section class="digital-book-grid">
      <?php foreach ($books as $book): ?>
        <?php $cover = bookCoverPath($book['cover_image']); ?>
        <article class="digital-book-card">
          <a class="digital-book-cover" href="<?= escapeHtml($basePath) ?>/book.php?slug=<?= rawurlencode((string) $book['slug']) ?>">
            <?php if ($cover !== null): ?>
              <img src="<?= escapeHtml(str_starts_with($cover, 'https://') ? $cover : $basePath . '/' . $cover) ?>" alt="Cover of <?= escapeHtml($book['title']) ?>" loading="lazy">
            <?php else: ?>
              <span><?= escapeHtml($book['title']) ?></span>
            <?php endif; ?>
          </a>
          <div class="digital-book-copy">
            <h2><?= escapeHtml($book['title']) ?></h2>
            <p><?= escapeHtml($book['author_text'] ?: 'BookHub Ghana title') ?></p>
            <?php if ((int) $book['is_owned'] === 1): ?>
              <span class="digital-access-status">Purchased · full book unlocked</span>
              <a class="button button-dark" href="<?= escapeHtml($basePath) ?>/read-book.php?book=<?= (int) $book['id'] ?>&amp;type=full">Read full book</a>
            <?php else: ?>
              <span class="digital-locked-status">Preview only · full book locked</span>
              <a class="button button-outline" href="<?= escapeHtml($basePath) ?>/read-book.php?book=<?= (int) $book['id'] ?>&amp;type=sample" target="_blank" rel="noopener">Read free preview</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
<?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
