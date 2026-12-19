/* ==========================================================================
   FidaPay — perilaku khusus tampilan ponsel/tablet (≤ 1023px). Tanpa dependensi, tanpa inline script.
   - Bayangan topbar saat halaman digulir; judul halaman muncul di topbar setelah judul besar tergulir lewat
   - Tab bar bawah disembunyikan saat papan ketik terbuka (agar tidak menutupi isian)
   - Geser ke bawah untuk menutup: lembar Menu dan dialog (bottom sheet)
   ========================================================================== */
(function () {
  'use strict';

  var mq = window.matchMedia('(max-width: 1023px)');
  var body = document.body;
  var $ = function (s, r) { return (r || document).querySelector(s); };

  /* ---------- Topbar: bayangan + judul saat judul besar tidak terlihat ---------- */
  function initScrollChrome() {
    var ticking = false;
    function sync() { ticking = false; body.classList.toggle('is-scrolled', (window.pageYOffset || document.documentElement.scrollTop) > 4); }
    window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(sync); } }, { passive: true });
    sync();

    var title = $('.page-title');
    if (title && 'IntersectionObserver' in window) {
      var topbarH = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--topbar-h'), 10) || 56;
      new IntersectionObserver(function (entries) {
        body.classList.toggle('title-hidden', !entries[0].isIntersecting && entries[0].boundingClientRect.top < topbarH);
      }, { rootMargin: '-' + topbarH + 'px 0px 0px 0px', threshold: 0 }).observe(title);
    }
  }

  /* ---------- Papan ketik terbuka: sembunyikan tab bar ---------- */
  function initKeyboard() {
    var t;
    var isField = function (el) { return el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && !/^(checkbox|radio|button|submit|file|range|color)$/.test(el.type || ''); };
    document.addEventListener('focusin', function (e) { if (mq.matches && isField(e.target)) { clearTimeout(t); body.classList.add('kbd-open'); } });
    document.addEventListener('focusout', function () { clearTimeout(t); t = setTimeout(function () { if (!isField(document.activeElement)) { body.classList.remove('kbd-open'); } }, 120); });
  }

  /* ---------- Geser ke bawah untuk menutup ---------- */
  function makeSwipeClose(opts) {
    var handle = opts.handle, target = opts.target, startY = 0, dy = 0, dragging = false, t0 = 0;
    if (!handle || !target) { return; }
    handle.addEventListener('touchstart', function (e) {
      if (!mq.matches || e.touches.length !== 1) { return; }
      if (opts.canStart && !opts.canStart(e)) { return; }
      startY = e.touches[0].clientY; dy = 0; dragging = true; t0 = Date.now();
      target.style.transition = 'none';
    }, { passive: true });
    handle.addEventListener('touchmove', function (e) {
      if (!dragging) { return; }
      dy = Math.max(0, e.touches[0].clientY - startY);
      target.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: true });
    function end() {
      if (!dragging) { return; }
      dragging = false;
      var fast = dy > 40 && (Date.now() - t0) < 260;
      target.style.transition = ''; target.style.transform = '';
      if (dy > 110 || fast) { opts.close(); }
    }
    handle.addEventListener('touchend', end);
    handle.addEventListener('touchcancel', end);
  }

  function initSheets() {
    // Lembar Menu: tarik bagian kepala ke bawah
    var sb = $('#sidebar'), head = $('[data-sheet-head]');
    if (sb && head) {
      makeSwipeClose({
        handle: head, target: sb,
        canStart: function (e) { return !(e.target.closest && e.target.closest('button, a')); },
        close: function () { var ov = $('.sidebar-overlay'); if (ov) { ov.click(); } }
      });
    }
    // Dialog (bottom sheet): tarik bagian kepala dialog ke bawah
    Array.prototype.forEach.call(document.querySelectorAll('dialog.modal'), function (dlg) {
      var h = $('.modal-head', dlg); if (!h) { return; }
      makeSwipeClose({
        handle: h, target: dlg,
        canStart: function (e) { return window.innerWidth <= 640 && !(e.target.closest && e.target.closest('button, a, input, select, textarea')); },
        close: function () {
          var ev = new Event('cancel', { cancelable: true });
          if (dlg.dispatchEvent(ev)) { dlg.close(); }
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () { initScrollChrome(); initKeyboard(); initSheets(); });
})();
