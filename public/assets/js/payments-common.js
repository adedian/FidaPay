/* ==========================================================================
   App.Pay — pembantu bersama modul Tagihan & Pembayaran (daftar, form, detail)
     App.Pay.status(due, paid)         -> 'belum_bayar' | 'belum_lunas' | 'lunas'
     App.Pay.statusBadge(status)       -> <span class="badge ...">
     App.Pay.catBadge(category)        -> <span class="badge badge-outline">  (nama & warna dari Master Data)
     App.Pay.setCategories(meta)       -> pasang data kategori dari server (code => {name, type, ...})
     App.Pay.fmtDate('2026-12-17')     -> '17/12/2026'
     App.Pay.detailLabel(item, months) -> 'Desember 2026' | 'Antar-Jemput — Desember 2026' | 'Biaya Kegiatan'
   Semua teks lewat textContent.
   ========================================================================== */
(function () {
  'use strict';

  // Kategori berasal dari Master Data: setCategories(meta) dipanggil tiap halaman dengan data dari server.
  // BUILTIN dipakai hanya bila meta belum dipasang (kategori bawaan sistem).
  var BUILTIN = { spp: { name: 'SPP', type: 'spp' }, antar_jemput: { name: 'Antar Jemput', type: 'antar_jemput' }, lainnya: { name: 'Lain-lain', type: 'lainnya' } };
  var META = {};
  function setCategories(meta) { META = meta || {}; }
  function catInfo(c) { return META[c] || BUILTIN[c] || { name: c, type: 'lainnya' }; }
  /** Bentuk isian kategori: 'spp' | 'antar_jemput' | 'lainnya' (menentukan field & warna). */
  function typeOf(c) { return catInfo(c).type; }
  function catName(c) { return catInfo(c).name; }
  var STATUSES = {
    belum_bayar: { label: 'Belum Dibayar', cls: 'badge-keluar', icon: 'circle-x' },
    belum_lunas: { label: 'Belum Lunas', cls: 'badge-gold', icon: 'triangle-alert' },
    lunas: { label: 'Lunas', cls: 'badge-success', icon: 'circle-check' }
  };

  function status(due, paid) {
    due = Number(due) || 0; paid = Number(paid) || 0;
    if (paid <= 0) { return 'belum_bayar'; }
    return paid >= due ? 'lunas' : 'belum_lunas';
  }

  function statusBadge(s) {
    var m = STATUSES[s] || STATUSES.belum_bayar;
    var b = document.createElement('span'); b.className = 'badge ' + m.cls;
    b.appendChild(App.icon(m.icon)); b.appendChild(document.createTextNode(m.label));
    return b;
  }

  function catBadge(c) {
    var b = document.createElement('span'); b.className = 'badge badge-outline cat-' + typeOf(c);
    b.textContent = catName(c); return b;
  }

  function fmtDate(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : (iso || ''); }

  function detailLabel(it, months) {
    var period = (it.period_month && it.period_year) ? (months[it.period_month] || '') + ' ' + it.period_year : '';
    var t = typeOf(it.category);
    if (t === 'spp') { return period; }
    if (t === 'antar_jemput') { return ((it.description || '') + (period ? ' — ' + period : '')).replace(/^ — /, ''); }
    return it.description || '';
  }

  /** Kunci anti-duplikasi (sama dengan Payment::dupKey di server), tanpa id santri karena satu form = satu santri. */
  function dupKey(it) {
    var t = typeOf(it.category), per = it.period_year + '-' + it.period_month;
    if (t === 'spp') { return it.category + ':' + per; }
    if (t === 'antar_jemput') { return it.category + ':' + per + ':' + String(it.description || '').trim().toLowerCase(); }
    return null;
  }

  App.Pay = { setCategories: setCategories, typeOf: typeOf, catName: catName, catInfo: catInfo, STATUSES: STATUSES, status: status, statusBadge: statusBadge, catBadge: catBadge, fmtDate: fmtDate, detailLabel: detailLabel, dupKey: dupKey };
})();
