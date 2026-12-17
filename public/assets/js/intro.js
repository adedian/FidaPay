/* Animasi pembuka sebelum login (uang + tabungan, hijau).
   Dimuat sinkron di <head> agar overlay sudah terpasang sebelum cat pertama (tidak ada kilasan halaman login).
   Tidak diputar bila: <html> tanpa data-intro (login menampilkan pesan), atau prefers-reduced-motion.
   Dapat dilewati: tombol "Lewati", klik di mana saja, atau tombol Esc. */
(function () {
  'use strict';

  var root = document.documentElement;
  if (!root.hasAttribute('data-intro')) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  root.classList.add('intro-on');

  var DROP_FALL = 0.56;     // detik dari mulai jatuh sampai benda masuk celah (sama dengan keyframes di CSS)
  var SAVED_GAP = 0.15;     // jeda setelah benda terakhir sebelum cincin/kilau
  var BRAND_GAP = 0.55;     // jeda dari "tersimpan" sampai nama FidaPay
  var EXIT_GAP  = 1.45;     // jeda dari nama FidaPay sampai tirai menutup
  var EXIT_MS   = 950;      // sama dengan transition clip-path

  var timers = [];
  var raf = 0;
  var overlay, piggy, counter, exiting = false, finished = false;
  var shown = 0;

  function later(fn, seconds) { timers.push(window.setTimeout(fn, Math.round(seconds * 1000))); }

  function fmt(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }

  function tweenTo(target) {
    var from = shown, start = null, dur = 380;
    window.cancelAnimationFrame(raf);
    function step(ts) {
      if (start === null) start = ts;
      var p = Math.min(1, (ts - start) / dur);
      shown = from + (target - from) * (1 - Math.pow(1 - p, 3));
      counter.textContent = fmt(shown);
      if (p < 1) raf = window.requestAnimationFrame(step); else shown = target;
    }
    raf = window.requestAnimationFrame(step);
    counter.classList.remove('bump');
    counter.getBoundingClientRect();
    counter.classList.add('bump');
  }

  function hit() {
    piggy.classList.remove('hit');
    piggy.getBoundingClientRect();
    piggy.classList.add('hit');
  }

  function finish() {
    if (finished) return;
    finished = true;
    timers.forEach(window.clearTimeout);
    window.cancelAnimationFrame(raf);
    document.removeEventListener('keydown', onKey);
    root.classList.remove('intro-on');
    if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
    var field = document.getElementById('identifier');
    if (field) { try { field.focus({ preventScroll: true }); } catch (e) { field.focus(); } }
  }

  function exit(fast) {
    if (exiting) return;
    exiting = true;
    timers.forEach(window.clearTimeout);
    timers = [];
    if (fast) overlay.classList.add('is-skip');
    overlay.classList.add('is-exit');
    root.classList.add('intro-exit');   // halaman login ikut beranimasi masuk
    later(finish, (fast ? 500 : EXIT_MS) / 1000 + 0.05);
  }

  function onKey(e) { if (e.key === 'Escape') exit(true); }

  function start() {
    overlay = document.getElementById('intro');
    if (!overlay) { root.classList.remove('intro-on'); return; }
    piggy = overlay.querySelector('.pg');
    counter = document.getElementById('intro-count');

    var drops = overlay.querySelectorAll('[data-drop]');
    var total = 0, last = 0, i, d, delay, amount;
    for (i = 0; i < drops.length; i++) {
      d = drops[i];
      delay = parseFloat(d.getAttribute('data-drop')) || 0;
      amount = parseInt(d.getAttribute('data-amount'), 10) || 0;
      d.style.animationDelay = delay + 's';
      total += amount;
      last = Math.max(last, delay + DROP_FALL);
      (function (t, sum) {
        later(function () { hit(); tweenTo(sum); }, t);
      })(delay + DROP_FALL, total);
    }

    var savedAt = last + SAVED_GAP;
    var brandAt = savedAt + BRAND_GAP;
    later(function () { overlay.classList.add('is-saved'); }, savedAt);
    later(function () { overlay.classList.add('is-brand'); }, brandAt);
    later(function () { exit(false); }, brandAt + EXIT_GAP);

    overlay.addEventListener('click', function () { exit(true); });
    document.addEventListener('keydown', onKey);
    window.requestAnimationFrame(function () { overlay.classList.add('is-playing'); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
