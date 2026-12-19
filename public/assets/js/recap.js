/* Halaman Rekap (Tarif Transaksi & Tagihan Santri): filter berupa form GET biasa.
 * - Pilihan Kategori/Jenis/Status langsung diterapkan; ganti kategori mengosongkan Jenis tarif (daftarnya bergantung kategori).
 * - Tombol "Periode" membuka/menutup filter bulan, tahun, dan tanggal pada layar sempit. */
(function () {
  'use strict';
  var form = document.getElementById('recap-filters');
  if (!form) { return; }

  Array.prototype.forEach.call(form.querySelectorAll('[data-autosubmit]'), function (el) {
    el.addEventListener('change', function () {
      var reset = el.getAttribute('data-reset');
      if (reset) { var t = document.getElementById(reset); if (t) { t.value = ''; } }
      form.submit();
    });
  });

  var toggle = document.getElementById('f-toggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var open = !form.classList.contains('is-open');
      form.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', String(open));
    });
  }
})();
