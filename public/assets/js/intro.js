/* Animasi pembuka sebelum login: logo + nama FidaPay.
   Dimuat sinkron di <head> agar overlay sudah terpasang sebelum cat pertama (tidak ada kilasan halaman login).
   Tidak diputar bila: <html> tanpa data-intro (login menampilkan pesan), atau prefers-reduced-motion.
   Dapat dilewati: tombol "Lewati", klik di mana saja, atau tombol Esc. */
(function () {
  'use strict';

  var root = document.documentElement;
  if (!root.hasAttribute('data-intro')) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  root.classList.add('intro-on');

  var BRAND_AT = 0.95;   // detik: huruf nama merek mulai muncul (setelah cincin & logo)
  var SUB_AT   = 1.75;   // detik: garis & subjudul
  var EXIT_AT  = 3.15;   // detik: tirai mulai menutup
  var EXIT_MS  = 950;    // sama dengan transition clip-path

  var timers = [];
  var overlay, exiting = false, finished = false;

  function later(fn, seconds) { timers.push(window.setTimeout(fn, Math.round(seconds * 1000))); }

  function finish() {
    if (finished) return;
    finished = true;
    timers.forEach(window.clearTimeout);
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
    later(function () { overlay.classList.add('is-brand'); }, BRAND_AT);
    later(function () { overlay.classList.add('is-sub'); }, SUB_AT);
    later(function () { exit(false); }, EXIT_AT);
    overlay.addEventListener('click', function () { exit(true); });
    document.addEventListener('keydown', onKey);
    window.requestAnimationFrame(function () { overlay.classList.add('is-playing'); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
