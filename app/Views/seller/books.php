<?php use function Bookstore\Support\escapeHtml; ?>
<main id="main-content" class="customer-page">
  <header class="customer-heading">
    <span class="eyebrow">SELLER PORTAL</span>
    <h1>Manage book listings</h1>
  </header>
  <?php if ($flashMessage !== null): ?><section class="customer-panel"><p class="form-notice form-notice-success"><?= escapeHtml($flashMessage['message']) ?></p></section><?php endif; ?>
  <?php if ($errorMessage !== ''): ?><section class="customer-panel"><p class="form-errors" role="alert"><?= escapeHtml($errorMessage) ?></p></section><?php endif; ?>

  <?php if (($seller['verification_status'] ?? '') === 'approved'): ?>
    <section class="customer-panel">
      <h2>Submit a new book</h2>
      <form method="post" action="<?= escapeHtml($basePath) ?>/seller/books.php" class="auth-form" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <input type="hidden" name="action" value="submit_book">
        <div class="auth-name-fields">
          <label>Title<input name="title" maxlength="255" required></label>
          <label>ISBN<input name="isbn" maxlength="20" required></label>
        </div>
        <label>Author or authors<input name="author_text" maxlength="255" required></label>
        <label>Description<textarea name="description" maxlength="10000" required></textarea></label>
        <div class="auth-name-fields">
          <label>Category<select name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= escapeHtml($category['name']) ?></option><?php endforeach; ?></select></label>
          <label>Condition<select name="condition_label" required><?php foreach (['new' => 'New', 'like_new' => 'Like new', 'very_good' => 'Very good', 'good' => 'Good', 'acceptable' => 'Acceptable'] as $value => $label): ?><option value="<?= escapeHtml($value) ?>"><?= escapeHtml($label) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="auth-name-fields">
          <label>Regular price (GH₵)<input name="price" type="number" min="0" step="0.01" required></label>
          <label>Discount price (optional)<input name="discount_price" type="number" min="0" step="0.01"></label>
        </div>
        <div class="auth-name-fields">
          <label>Stock<input name="stock_quantity" type="number" min="0" max="4294967295" value="0" required></label>
          <label>Low-stock alert<input name="low_stock_threshold" type="number" min="0" max="65535" value="5" required></label>
        </div>
        <div class="auth-name-fields">
          <label>Publication date<input name="publication_date" type="date"></label>
          <label>Edition<input name="edition" maxlength="100"></label>
        </div>
        <div class="auth-name-fields">
          <label>Language<input name="language" maxlength="60" value="English"></label>
          <label>Page count<input name="page_count" type="number" min="1" max="65535"></label>
        </div>
        <label>Cover image (JPG, PNG, or WebP, max 4 MB)<input name="cover_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
        <label>Free sample PDF (first five pages, max 10 MB)<input name="sample_pdf" type="file" accept="application/pdf"></label>
        <label>Full book PDF (max 50 MB; unlocked after payment)<input name="full_pdf" type="file" accept="application/pdf"></label>
        <button class="button button-dark" type="submit">Submit for review</button>
      </form>
    </section>
  <?php endif; ?>

  <section class="customer-panel">
    <h2>Your listings</h2>
    <?php if ($books === []): ?>
      <p>No book listings yet.</p>
    <?php else: ?>
      <div class="order-list">
        <?php foreach ($books as $book): ?>
          <article class="order-card">
            <div><strong><?= escapeHtml($book['title']) ?></strong><br><small><?= escapeHtml($book['isbn']) ?> · <?= escapeHtml((string) $book['category_name']) ?></small></div>
            <div><span class="admin-status"><?= escapeHtml(ucwords(str_replace('_', ' ', $book['status']))) ?></span></div>
            <?php if (!empty($book['review_reason'])): ?><p>Review feedback: <?= escapeHtml($book['review_reason']) ?></p><?php endif; ?>
            <?php if (in_array($book['status'], ['active', 'approved'], true)): ?>
              <form method="post" action="<?= escapeHtml($basePath) ?>/seller/books.php" class="admin-marketplace-actions">
                <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                <input type="hidden" name="action" value="update_stock">
                <input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">
                <label>Stock <input name="stock_quantity" type="number" min="0" max="4294967295" value="<?= (int) $book['stock_quantity'] ?>" required></label>
                <button class="button button-dark" type="submit">Update</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>
