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

  /* Nama & NIS berupa pilihan yang bisa dicari: ketik atau klik kolom, pilih santri, filter langsung diterapkan.
   * Mengetik bebas lalu menekan "Terapkan" tetap mencari berdasarkan potongan teks seperti sebelumnya. */
  if (window.App && App.Combobox && App.api) {
    Array.prototype.forEach.call(form.querySelectorAll('[data-pick]'), function (input) {
      var byNis = input.getAttribute('data-pick') === 'nis';
      var show  = function (s) { return byNis ? (s.nis || s.code) : s.name; };
      var cb = App.Combobox(input, {
        fetch: function (q, signal) {
          return App.api('api/students/search?limit=10&status=semua&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; });
        },
        render: function (s) {
          var kelas = (s.jenjang + ' ' + s.kelas).trim();
          return byNis ? { title: s.nis || s.code, sub: s.name + (kelas ? ' • ' + kelas : '') }
                       : { title: s.name, sub: (kelas ? kelas + ' • ' : '') + 'NIS ' + (s.nis || s.code) };
        },
        display: show,
        emptyText: 'Tidak ada santri yang cocok.',
        onSelect: function () { form.submit(); }
      });
      if (input.value) { cb.setValue({ name: input.value, nis: input.value, code: input.value }); } // nilai filter aktif: tampilkan tombol hapus
      var x = input.parentNode.querySelector('.combo-clear');
      if (x) { x.addEventListener('click', function () { form.submit(); }); } // tombol hapus = cabut filter ini
    });
  }

  var toggle = document.getElementById('f-toggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var open = !form.classList.contains('is-open');
      form.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', String(open));
    });
  }
})();
