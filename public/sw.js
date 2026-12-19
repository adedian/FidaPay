/* FidaPay — service worker.
 * Sengaja HANYA menyimpan aset statis (CSS/JS/font/ikon) dan satu halaman offline.
 * Halaman aplikasi (HTML), API, cetak, dan semua POST TIDAK PERNAH disimpan: datanya keuangan dan sensitif, dan di
 * perangkat bersama data pengguna sebelumnya tidak boleh tersisa setelah keluar. Saat offline pengguna melihat halaman
 * "Tidak ada koneksi", bukan data lama.
 * Naikkan VERSION bila daftar PRECACHE berubah. */
'use strict';

var VERSION = 'fidapay-v1';
var SCOPE = self.registration.scope;               // mis. https://situs/ atau https://situs/FidaPay/public/
var ASSETS = SCOPE + 'assets/';
var OFFLINE = ASSETS + 'offline.html';
var PRECACHE = [OFFLINE, ASSETS + 'img/icon-192.png', ASSETS + 'img/favicon.svg'];

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(VERSION).then(function (c) { return c.addAll(PRECACHE); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys()
      .then(function (keys) { return Promise.all(keys.filter(function (k) { return k !== VERSION; }).map(function (k) { return caches.delete(k); })); })
      .then(function () { return self.clients.claim(); })
  );
});

/** Kunci cache tanpa ?v=… agar versi lama tidak menumpuk. */
function keyOf(url) { var u = new URL(url); return u.origin + u.pathname; }

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') { return; }
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }

  // Navigasi halaman: selalu ke jaringan; hanya bila gagal total tampilkan halaman offline.
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(function () { return caches.match(OFFLINE); }));
    return;
  }

  // Aset statis: jaringan dulu (tetap memakai cache HTTP browser), cadangan dari cache bila offline.
  if (req.url.indexOf(ASSETS) === 0 && !/offline\.html$/.test(url.pathname)) {
    event.respondWith(
      fetch(req).then(function (res) {
        if (res && res.ok && res.type === 'basic') {
          var copy = res.clone();
          caches.open(VERSION).then(function (c) { c.put(keyOf(req.url), copy); });
        }
        return res;
      }).catch(function () { return caches.match(keyOf(req.url)).then(function (hit) { return hit || Response.error(); }); })
    );
  }
  // selain itu (API, cetak, logo lembaga, dll.) tidak disentuh.
});
