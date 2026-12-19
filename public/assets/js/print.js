/* Halaman cetak: tombol Cetak, cetak otomatis (?autoprint=1), terapkan opsi otomatis, dan pencatatan audit. */
(function () {
  'use strict';

  var body = document.body, ref = body.getAttribute('data-log-ref') || '';
  var logged = false;

  function meta(n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; }

  // Catat ke audit log sekali per pemuatan halaman (gagal mencatat tidak menghalangi pencetakan)
  function log() {
    if (logged || !ref) { return; }
    logged = true;
    try {
      fetch(meta('base-url').replace(/\/$/, '') + '/api/print/log', {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': meta('csrf-token'), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ ref: ref })
      }).catch(function () { /* diam */ });
    } catch (e) { /* diam */ }
  }

  window.addEventListener('beforeprint', log);

  // Tombol Kembali: ke halaman asal bila datang dari halaman lain di aplikasi ini, selain itu ke tautan induk
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-back]') : null;
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    try {
      var r = document.referrer ? new URL(document.referrer) : null;
      if (r && r.origin === location.origin && r.pathname !== location.pathname && history.length > 1) { e.preventDefault(); history.back(); }
    } catch (err) { /* ikuti tautan */ }
  });

  var btn = document.getElementById('btn-print');
  if (btn) { btn.addEventListener('click', function () { window.print(); }); }

  // Ubah opsi -> terapkan otomatis
  var form = document.getElementById('print-options');
  if (form) {
    Array.prototype.forEach.call(form.querySelectorAll('input[type="date"], select, input[type="checkbox"]'), function (el) {
      el.addEventListener('change', function () { form.submit(); });
    });
  }

  /* ---------- Ponsel/tablet: pratinjau pas lebar layar + ukuran 75%/100% + opsi yang bisa dilipat ---------- */
  var toolbar = document.querySelector('.print-toolbar');
  var area = document.querySelector('.print-area');
  var small = window.matchMedia('(max-width: 860px)');
  var zoomMode = 'fit'; // 'fit' | angka (skala terhadap ukuran kertas asli, maks. 1)

  function applyZoom() {
    if (!area) { return; }
    var sheets = area.querySelectorAll('.sheet');
    var z = 1;
    if (small.matches && sheets.length) {
      area.style.setProperty('--fit', '1');                     // ukur lebar asli (210 mm / 297 mm) tanpa skala
      var natural = 0;
      Array.prototype.forEach.call(sheets, function (sh) { natural = Math.max(natural, sh.offsetWidth); });
      var cs = getComputedStyle(area), avail = area.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
      var fit = natural > 0 ? Math.min(1, avail / natural) : 1;
      z = zoomMode === 'fit' ? fit : Math.min(1, Math.max(fit, zoomMode));
    }
    area.style.setProperty('--fit', String(z));
  }

  if (toolbar) {
    var zoomBtns = toolbar.querySelectorAll('.print-zoom [data-zoom]');
    Array.prototype.forEach.call(zoomBtns, function (b) {
      b.addEventListener('click', function () {
        var v = b.getAttribute('data-zoom');
        zoomMode = v === 'fit' ? 'fit' : parseFloat(v);
        Array.prototype.forEach.call(zoomBtns, function (o) { o.setAttribute('aria-pressed', String(o === b)); });
        applyZoom();
      });
    });
    var optBtn = toolbar.querySelector('.print-opt-toggle');
    if (optBtn) {
      optBtn.addEventListener('click', function () {
        var open = !toolbar.classList.contains('opts-open');
        toolbar.classList.toggle('opts-open', open);
        optBtn.setAttribute('aria-expanded', String(open));
      });
    }
  }
  window.addEventListener('resize', applyZoom);
  window.addEventListener('orientationchange', applyZoom);
  if (small.addEventListener) { small.addEventListener('change', applyZoom); }
  window.addEventListener('beforeprint', function () { if (area) { area.style.setProperty('--fit', '1'); } });
  window.addEventListener('afterprint', applyZoom);
  applyZoom();

  if (body.getAttribute('data-autoprint') === '1') { window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); }); }
})();
