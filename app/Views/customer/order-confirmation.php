<?php
use function Bookstore\Support\escapeHtml;
use function Bookstore\Support\formatGhs;
?>
<main id="main-content" class="customer-page">
  <section class="customer-panel order-confirmation">
    <?php if ($flashMessage !== null): ?><p class="form-notice form-notice-<?= escapeHtml($flashMessage['type']) ?>" role="status"><?= escapeHtml($flashMessage['message']) ?></p><?php endif; ?>
    <span class="eyebrow">ORDER RECEIVED</span>
    <h1>Thank you for your order.</h1>
    <?php if ($confirmation['payment_method'] === 'paystack'): ?>
      <p>Your order <strong><?= escapeHtml($confirmation['order_number']) ?></strong> is <?= $confirmation['payment_status'] === 'paid' ? 'paid' : 'awaiting Paystack payment confirmation' ?>.</p>
      <?php if (in_array($confirmation['payment_status'], ['pending', 'failed'], true) && $paystackAvailable): ?>
        <form method="post" action="<?= escapeHtml($basePath) ?>/paystack-initiate.php" class="confirmation-actions">
          <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
          <input type="hidden" name="order_number" value="<?= escapeHtml($confirmation['order_number']) ?>">
          <button class="button button-dark" type="submit"><?= $confirmation['payment_status'] === 'failed' ? 'Retry Paystack payment' : 'Continue to Paystack' ?> <span aria-hidden="true">→</span></button>
        </form>
      <?php endif; ?>
    <?php else: ?>
      <p>Your order <strong><?= escapeHtml($confirmation['order_number']) ?></strong> is pending confirmation. Payment is due on delivery.</p>
    <?php endif; ?>
    <div class="order-confirmation-status">
      <span>Order status <strong><?= escapeHtml(ucfirst($confirmation['order_status'])) ?></strong></span>
      <span>Payment status <strong><?= escapeHtml(ucfirst($confirmation['payment_status'])) ?></strong></span>
    </div>
    <div class="orders-table-wrap">
      <table class="orders-table">
        <thead><tr><th>Book</th><th>Quantity</th><th>Unit price</th><th>Line total</th></tr></thead>
        <tbody>
          <?php foreach ($confirmationItems as $item): ?>
            <tr><td><?= escapeHtml($item['book_title']) ?></td><td><?= (int) $item['quantity'] ?></td><td><?= escapeHtml(formatGhs($item['unit_price'])) ?></td><td><?= escapeHtml(formatGhs($item['line_total'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <dl class="confirmation-totals">
      <div><dt>Subtotal</dt><dd><?= escapeHtml(formatGhs($confirmation['subtotal'])) ?></dd></div>
      <div><dt>Discount</dt><dd><?= escapeHtml(formatGhs($confirmation['discount_amount'])) ?></dd></div>
      <div><dt>Delivery</dt><dd><?= escapeHtml(formatGhs($confirmation['delivery_fee'])) ?></dd></div>
      <div><dt>Tax</dt><dd><?= escapeHtml(formatGhs($confirmation['tax_amount'])) ?></dd></div>
      <div><dt><?= $confirmation['payment_method'] === 'paystack' ? 'Order total' : 'Total due on delivery' ?></dt><dd><?= escapeHtml(formatGhs($confirmation['total_amount'])) ?></dd></div>
    </dl>
    <div class="confirmation-actions">
      <a class="button button-dark" href="<?= escapeHtml($basePath) ?>/orders.php">View my orders <span aria-hidden="true">→</span></a>
      <a class="text-link" href="<?= escapeHtml($basePath) ?>/books.php">Continue browsing</a>
    </div>
  </section>
</main>
