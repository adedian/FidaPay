/* FidaPay — aplikasi web (PWA): daftar service worker, tombol "Pasang aplikasi", dan pemberitahuan offline. */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="base-url"]');
  var base = (meta ? meta.getAttribute('content') : '').replace(/\/$/, '');
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var ua = navigator.userAgent || '';
  var isIOS = /iphone|ipad|ipod/i.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  var deferred = null;

  /* ---------- Service worker (hanya HTTPS atau localhost) ---------- */
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch(function () { /* tanpa SW aplikasi tetap berjalan normal */ });
    });
  }

  /* ---------- Tombol pasang ---------- */
  function buttons() { return document.querySelectorAll('[data-pwa-install]'); }
  function show(v) { buttons().forEach(function (b) { b.hidden = !v; }); }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    if (!standalone) { show(true); }
  });
  window.addEventListener('appinstalled', function () {
    deferred = null; show(false);
    if (window.App && App.toast) { App.toast('success', 'FidaPay terpasang. Buka dari layar utama Anda.'); }
  });

  document.addEventListener('DOMContentLoaded', function () {
    // iOS Safari tidak punya prompt bawaan: tampilkan tombol yang memberi petunjuk manual.
    if (isIOS && !standalone) { show(true); }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-pwa-install]') : null;
    if (!btn) { return; }
    if (deferred) {
      deferred.prompt();
      deferred.userChoice.then(function () { deferred = null; show(false); });
    } else if (isIOS && window.App && App.toast) {
      App.toast('success', 'Ketuk tombol Bagikan di Safari, lalu pilih "Tambah ke Layar Utama".', { duration: 9000 });
    }
  });

  /* ---------- Status koneksi ---------- */
  window.addEventListener('offline', function () {
    if (window.App && App.toast) { App.toast('warning', 'Anda sedang offline. Perubahan tidak dapat disimpan sampai terhubung kembali.', { duration: 6000 }); }
  });
  window.addEventListener('online', function () {
    if (window.App && App.toast) { App.toast('success', 'Terhubung kembali.', { duration: 2500 }); }
  });
})();
