<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Support\escapeHtml;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$pageTitle = 'Our services';
$searchQuery = '';

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>
<main id="main-content" class="customer-page services-page">
  <header class="customer-heading">
    <span class="eyebrow">BOOKHUB GHANA · OUR SERVICES</span>
    <h1>A better home for every book.</h1>
    <p>We bring readers, authors, and bookshops together in one Ghana-focused marketplace.</p>
  </header>
  <section class="service-card-grid">
    <article class="service-card"><span>01</span><h2>Find your next read</h2><p>Browse books by category, compare local sellers, and explore a free sample before buying a digital title.</p><a class="text-link" href="<?= escapeHtml($basePath) ?>/books.php">Explore the catalogue →</a></article>
    <article class="service-card"><span>02</span><h2>Publish as an author</h2><p>Apply as an author, submit your book for review, share a sample, and offer the full digital edition after purchase.</p><a class="text-link" href="<?= escapeHtml($basePath) ?>/seller-register.php">Join as an author →</a></article>
    <article class="service-card"><span>03</span><h2>Grow your bookshop online</h2><p>Bring your shop catalogue to a wider audience, manage stock, and follow order activity from your seller dashboard.</p><a class="text-link" href="<?= escapeHtml($basePath) ?>/seller-register.php">Register a bookshop →</a></article>
    <article class="service-card"><span>04</span><h2>Buy with confidence</h2><p>Secure customer accounts, verified seller listings, purchase-linked reviews, and support based in Accra.</p><a class="text-link" href="<?= escapeHtml($basePath) ?>/location.php">Contact BookHub →</a></article>
  </section>
  <section class="services-note"><h2>Digital books unlock after payment confirmation.</h2><p>BookHub protects full book files from public access. A seller-uploaded preview remains available before purchase; the full PDF becomes readable only when the related order is marked paid.</p></section>
</main>
<?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
