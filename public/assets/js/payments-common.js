/* ==========================================================================
   App.Pay — pembantu bersama modul Pembayaran (daftar, form, detail)
     App.Pay.status(due, paid)         -> 'belum_bayar' | 'belum_lunas' | 'lunas'
     App.Pay.statusBadge(status)       -> <span class="badge ...">
     App.Pay.catBadge(category)        -> <span class="badge badge-outline">
     App.Pay.fmtDate('2026-12-17')     -> '17/12/2026'
     App.Pay.detailLabel(item, months) -> 'Desember 2026' | 'Antar-Jemput — Desember 2026' | 'Biaya Kegiatan'
   Semua teks lewat textContent.
   ========================================================================== */
(function () {
  'use strict';

  var CATEGORIES = { spp: 'SPP', antar_jemput: 'Antar Jemput', lainnya: 'Lain-lain' };
  var STATUSES = {
    belum_bayar: { label: 'Belum Bayar', cls: 'badge-keluar', icon: 'circle-x' },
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
    var b = document.createElement('span'); b.className = 'badge badge-outline cat-' + c;
    b.textContent = CATEGORIES[c] || c; return b;
  }

  function fmtDate(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : (iso || ''); }

  function detailLabel(it, months) {
    var period = (it.period_month && it.period_year) ? (months[it.period_month] || '') + ' ' + it.period_year : '';
    if (it.category === 'spp') { return period; }
    if (it.category === 'antar_jemput') { return ((it.description || '') + (period ? ' — ' + period : '')).replace(/^ — /, ''); }
    return it.description || '';
  }

  /** Kunci anti-duplikasi (sama dengan Payment::dupKey di server), tanpa id santri karena satu form = satu santri. */
  function dupKey(it) {
    if (it.category === 'spp') { return 'spp:' + it.period_year + '-' + it.period_month; }
    if (it.category === 'antar_jemput') { return 'aj:' + it.period_year + '-' + it.period_month + ':' + String(it.description || '').trim().toLowerCase(); }
    return null;
  }

  App.Pay = { CATEGORIES: CATEGORIES, STATUSES: STATUSES, status: status, statusBadge: statusBadge, catBadge: catBadge, fmtDate: fmtDate, detailLabel: detailLabel, dupKey: dupKey };
})();
