<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';

bootstrap();

$pageTitle = 'About us';
$searchQuery = '';
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>
<main id="main-content" class="about-page">
  <section class="about-hero">
    <div>
      <span class="eyebrow">ABOUT BOOKHUB GHANA</span>
      <h1>Where Readers, Authors &amp; Bookshops Meet.</h1>
    </div>
    <p>We connect Ghana’s readers with authors and independent bookshops, helping every story find its readers.</p>
  </section>

  <section class="about-section">
    <article>
      <span class="about-number">01</span>
      <div>
        <span class="eyebrow">WHO WE ARE</span>
        <h2>Passionate about every reading journey</h2>
        <p>At BookHub Ghana, we're passionate about connecting readers with books they love. From Ghanaian fiction and timeless classics to educational resources, our marketplace makes discovery accessible for everyone.</p>
      </div>
    </article>

    <article>
      <span class="about-number">02</span>
      <div>
        <span class="eyebrow">OUR STORY</span>
        <h2>Created around a shared love of books</h2>
        <p>BookHub Ghana was created to give readers, local authors, and bookshops a shared online space. Readers can browse a preview of digital books before their purchase unlocks the full edition.</p>
      </div>
    </article>

    <article>
      <span class="about-number">03</span>
      <div>
        <span class="eyebrow">OUR VISION</span>
        <h2>Making knowledge easier to reach</h2>
        <p>We envision a community where every reader can discover knowledge and inspiration, and where Ghanaian authors and bookshops can reach more people.</p>
      </div>
    </article>
  </section>

  <section class="about-team">
    <div>
      <span class="eyebrow">MEET THE TEAM</span>
      <h2>People behind the pages</h2>
    </div>
    <p>BookHub Ghana brings together book enthusiasts and local sellers to make reading and shopping for books more accessible across Ghana.</p>
  </section>
</main>
<?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
