<?php use function Bookstore\Support\escapeHtml; ?>
  <footer class="site-footer">
    <div class="footer-main">
      <div class="footer-brand">
        <a class="brand brand-light" href="<?= escapeHtml($basePath) ?>/">
          <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M16 8C12 5 7 5 3 6v18c5-1 9 0 13 3m0-19c4-3 9-3 13-2v18c-5-1-9 0-13 3m0-19v19"></path></svg></span>
          <span class="brand-name">BookHub Ghana<small>READ · DISCOVER · SHARE</small></span>
        </a>
        <p>A good book opens a new door. Find your next one here.</p>
      </div>
      <div class="footer-note">
        <a class="footer-about-link" href="<?= escapeHtml($basePath) ?>/about.php">About us</a>
        <span class="eyebrow">WHERE READERS, AUTHORS &amp; BOOKSHOPS MEET</span>
        <p>Discover stories, meet Ghanaian authors, and shop independent bookshops.</p>
      </div>
      <a class="back-to-top" href="#top">Back to top <span aria-hidden="true">↑</span></a>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> BookHub Ghana</span>
      <span>Where Readers, Authors &amp; Bookshops Meet.</span>
    </div>
  </footer>
</body>
</html>
