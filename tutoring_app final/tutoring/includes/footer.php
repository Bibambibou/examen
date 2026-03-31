<?php // includes/footer.php ?>
  </div><!-- /.container -->
</main>

<footer class="site-footer">
  <div class="container footer-inner">
    <div class="footer-brand">
      <span class="logo-mark">T</span><span class="logo-text">utorMatch</span>
      <p>Connecting students with expert tutors.</p>
    </div>
    <div class="footer-links">
      <a href="<?= BASE_URL ?>/pages/services.php">Browse Services</a>
      <a href="<?= BASE_URL ?>/pages/register.php">Become a Tutor</a>
      <a href="<?= BASE_URL ?>/pages/login.php">Log In</a>
    </div>
    <div class="footer-copy">
      &copy; <?= date('Y') ?> TutorMatch. All rights reserved.
    </div>
  </div>
</footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
  // ── User menu dropdown ────────────────────────────────────
  var toggle = document.querySelector('.user-menu-toggle');
  var dd     = document.querySelector('.user-dropdown');

  if (toggle && dd) {
    toggle.addEventListener('click', function(e) {
      e.stopPropagation();
      var isOpen = dd.classList.contains('open');
      // Close all modals first to prevent z-index conflicts
      closeAllModals();
      dd.classList.toggle('open', !isOpen);
    });

    // Close when clicking outside
    document.addEventListener('click', function(e) {
      if (!toggle.contains(e.target) && !dd.contains(e.target)) {
        dd.classList.remove('open');
      }
    });

    // Close when a link inside dropdown is clicked
    dd.querySelectorAll('a').forEach(function(link) {
      link.addEventListener('click', function() {
        dd.classList.remove('open');
      });
    });

    // Keyboard: close on Escape
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        dd.classList.remove('open');
        closeAllModals();
      }
    });
  }

  // ── Modal helpers ─────────────────────────────────────────
  window.openModal = function(id) {
    dd && dd.classList.remove('open'); // close dropdown first
    var m = document.getElementById(id);
    if (m) { m.style.display = 'flex'; m.style.zIndex = '1000'; }
  };
  window.closeModal = function(id) {
    var m = document.getElementById(id);
    if (m) m.style.display = 'none';
  };
  window.closeAllModals = function() {
    document.querySelectorAll('[id^="cancel-"],[id^="pcancel-"],[id^="override-"],[id^="eu-"],[id^="ov-"]')
      .forEach(function(m) { m.style.display = 'none'; });
  };

  // Close modal when clicking the dark overlay background
  document.addEventListener('click', function(e) {
    if (e.target.matches('[id^="cancel-"],[id^="pcancel-"],[id^="override-"],[id^="eu-"],[id^="ov-"]')) {
      e.target.style.display = 'none';
    }
  });

  // ── Auto-dismiss alerts ───────────────────────────────────
  document.querySelectorAll('.alert').forEach(function(a) {
    setTimeout(function() { if (a.parentElement) a.remove(); }, 5000);
  });
});
</script>
</body>
</html>
