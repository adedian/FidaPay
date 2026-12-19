/* Riwayat Pembayaran (transaksi penerimaan): cari, filter (rekening/kategori/status/tanggal), sort, paginasi, ringkasan.
   Data awal dari JSON di halaman; diperbarui otomatis lewat polling. Semua teks lewat textContent. */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  var raw;
  try { raw = JSON.parse($('#pay-list-data').textContent); } catch (e) { return; }
  var TODAY = raw.today, Pay = App.Pay, canDelete = !!raw.can_delete;
  Pay.setCategories(raw.category_meta);

  var F = raw.filters;
  var state = { q: F.q, category: F.category, status: F.status, bank_id: F.bank_id, from: F.from, to: F.to, sort: F.sort, dir: F.dir, page: F.page, per_page: F.per_page };
  var data = raw, lastIds = null, fresh = {}, ctrl = null, seq = 0;
  var ctl = { q: $('#f-q'), bank: $('#f-bank'), category: $('#f-category'), status: $('#f-status'), from: $('#f-from'), to: $('#f-to') };

  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function today() { var p = TODAY.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

  function filterCount() { return [state.status, state.from, state.to].filter(Boolean).length; }
  function updateFilterCount() { var n = filterCount(), b = $('#f-count'); b.hidden = n === 0; b.textContent = String(n); }
  function syncControls() {
    ctl.q.value = state.q; ctl.category.value = state.category; ctl.status.value = state.status;
    ctl.bank.value = state.bank_id ? String(state.bank_id) : ''; ctl.from.value = state.from; ctl.to.value = state.to;
  }
  function queryString() {
    var p = new URLSearchParams();
    ['q', 'category', 'status', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (state.bank_id) { p.set('bank_id', state.bank_id); }
    if (raw.filters.student_id) { p.set('student_id', raw.filters.student_id); }
    if (!(state.sort === 'date' && state.dir === 'desc')) { p.set('sort', state.sort); p.set('dir', state.dir); }
    if (state.page > 1) { p.set('page', state.page); }
    if (state.per_page !== 25) { p.set('per_page', state.per_page); }
    return p.toString();
  }

  var tbody = $('#tbody'), wrap = $('#table-wrap'), empty = $('#empty');

  function renderSummary() {
    var s = data.summary;
    $('#s-count').textContent = App.formatMoney(s.count);
    $('#s-amount').textContent = App.rupiah(s.amount);
    $('#s-voided').textContent = App.formatMoney(s.voided);
  }

  function iconBtn(parent, tag, name, title, short) {
    var b = el(tag, 'btn btn-ghost btn-icon btn-sm', null, parent);
    if (tag === 'button') { b.type = 'button'; }
    b.title = title; b.dataset.short = short; b.setAttribute('aria-label', title); b.appendChild(App.icon(name));
    return b;
  }

  function renderRows() {
    tbody.textContent = '';
    var has = data.items.length > 0;
    wrap.hidden = !has; empty.hidden = has;
    if (!has) {
      var filtered = state.q || raw.filters.student_id || state.category || state.status || state.bank_id || state.from || state.to;
      $('#empty-title').textContent = filtered ? 'Tidak ada pembayaran yang cocok' : 'Belum ada pembayaran';
      $('#empty-text').textContent = filtered ? 'Coba ubah atau hapus sebagian filter.' : 'Catat pembayaran santri untuk satu atau beberapa tagihan sekaligus.';
      var cta = $('#empty-cta'); if (cta) { cta.hidden = !!filtered; }
    }
    var now = Date.now();
    data.items.forEach(function (t) { if (lastIds && lastIds.indexOf(t.id) === -1) { fresh[t.id] = now + 2500; } });

    data.items.forEach(function (t) {
      var voided = t.status === 'batal';
      var tr = el('tr', (voided ? 'is-muted ' : '') + (fresh[t.id] && fresh[t.id] > now ? 'is-new' : ''), null, tbody);
      var c = el('td', 'nowrap', null, tr), a = el('a', 'cell-link', t.code, c); a.href = App.url('pembayaran/' + t.id);
      el('td', 'nowrap tabular', Pay.fmtDate(t.date), tr);
      var nm = el('td', 'col-name', null, tr); el('div', 'cell-main', null, nm).appendChild(App.studentLink(t.student_id, t.student)); el('div', 'cell-sub nowrap', t.jenjang + ' ' + t.kelas, nm);
      el('td', 'nowrap', t.nis || t.student_code || '', tr);
      el('td', null, t.bank || '—', tr);
      var tot = el('td', 'num', null, tr); el('span', 'amt' + (voided ? ' is-strike' : ''), App.rupiah(t.total), tot);
      el('div', 'cell-sub', t.detail_count + ' tagihan', tot);
      var kd = el('td', 'cell-desc', null, tr);
      el('div', 'cell-main', t.notes || '—', kd);
      if (voided && t.void_reason) { el('div', 'cell-sub is-keluar', 'Dibatalkan: ' + t.void_reason, kd); }
      var st = el('td', null, null, tr);
      if (voided) { el('span', 'badge badge-muted', 'Dibatalkan', st); } else { el('span', 'badge badge-success', 'Berhasil', st); }
      var ac = el('td', 'col-actions', null, tr);
      var v = iconBtn(ac, 'a', 'eye', 'Detail', 'Detail'); v.href = App.url('pembayaran/' + t.id);
      if (canDelete) { iconBtn(ac, 'button', 'trash', 'Hapus transaksi', 'Hapus').addEventListener('click', function () { remove(t); }); }
    });
    lastIds = data.items.map(function (t) { return t.id; });
  }

  /* Hapus transaksi: konfirmasi memuat identitas transaksi; server mengembalikan sisa tagihan & mencatat audit. */
  function remove(t) {
    App.confirm({
      title: 'Hapus transaksi pembayaran?',
      message: 'Transaksi dihapus dari daftar. Nominalnya dikembalikan ke sisa tagihan terkait dan status tagihan dihitung ulang. Tindakan ini tercatat di Audit Log.',
      details: [
        { label: 'No. Transaksi', value: t.code }, { label: 'Nama Santri', value: t.student }, { label: 'Tanggal', value: Pay.fmtDate(t.date) },
        { label: 'Total Nominal', value: App.rupiah(t.total), total: true }
      ],
      confirmText: 'Hapus Transaksi', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      return App.api('api/payments/' + t.id, { method: 'DELETE' })
        .then(function (res) { App.toast('success', res.message); return load(); })
        .catch(function (e) { App.toast('error', e.message, { duration: 9000 }); if (e.status === 404) { load(); } });
    });
  }

  function renderPager() {
    App.Table.pager($('#pager'), {
      page: data.page, pages: data.pages, total: data.total, perPage: state.per_page, perPageOptions: [10, 25, 50], noun: 'transaksi',
      onPage: function (p) { state.page = p; load(); },
      onPerPage: function (n) { state.per_page = n; state.page = 1; load(); }
    });
  }
  /* Tombol Cetak Laporan membawa filter yang sedang aktif (tanpa urutan/halaman: laporan selalu urut tanggal). */
  function updatePrintLink() {
    var a = $('#btn-print-report'); if (!a) { return; }
    var p = new URLSearchParams();
    ['q', 'category', 'from', 'to'].forEach(function (k) { if (state[k]) { p.set(k, state[k]); } });
    if (state.bank_id) { p.set('bank_id', state.bank_id); }
    if (raw.filters.student_id) { p.set('student_id', raw.filters.student_id); }
    var qs = p.toString();
    a.href = App.url('print/laporan-pembayaran') + (qs ? '?' + qs : '');
  }
  function render() { updateFilterCount(); updatePrintLink(); renderSummary(); renderRows(); renderPager(); }

  function load(opts) {
    opts = opts || {};
    if (ctrl) { ctrl.abort(); }
    ctrl = new AbortController(); var mine = ++seq;
    wrap.classList.add('is-refreshing');
    var qs = queryString();
    history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
    var api = new URLSearchParams(qs); api.set('sort', state.sort); api.set('dir', state.dir);
    return App.api('api/payments/list?' + api.toString(), { signal: ctrl.signal, headers: opts.background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) { if (mine !== seq) { return; } data = res.data; state.page = data.page; render(); })
      .catch(function (e) { if (e && e.name === 'AbortError') { return; } if (mine === seq) { App.toast('error', e.message); } })
      .then(function () { if (mine === seq) { wrap.classList.remove('is-refreshing'); } });
  }

  var sorter = App.Table.sortHeaders($('#thead'), state, function () { state.page = 1; load(); });
  syncControls(); render();
  var deletedCode = new URLSearchParams(location.search).get('deleted');
  if (deletedCode) { App.toast('success', 'Transaksi ' + deletedCode + ' dihapus. Sisa tagihan sudah dikembalikan.'); var q0 = queryString(); history.replaceState(null, '', location.pathname + (q0 ? '?' + q0 : '')); }

  function bind(c, key, num) { c.addEventListener('change', function () { state[key] = num ? (parseInt(c.value, 10) || 0) : c.value; state.page = 1; load(); }); }
  /* Kolom Cari berupa dropdown santri: pilih santri → daftar difilter ke santri itu (student_id).
   * Mengetik bebas tanpa memilih tetap mencari berdasarkan potongan teks (nama, NIS, atau nomor transaksi). */
  var studentCombo = App.Combobox(ctl.q, {
    fetch: function (q, signal) { return App.api('api/students/search?status=semua&limit=10&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; }); },
    render: function (s) {
      var kelas = (s.jenjang + ' ' + s.kelas).trim();
      return { title: s.name, sub: (kelas ? kelas + ' • ' : '') + 'NIS ' + (s.nis || s.code) + (s.status === 'nonaktif' ? ' • nonaktif' : '') };
    },
    display: function (s) { return s.name; },
    emptyText: 'Tidak ada santri yang cocok.',
    onSelect: function (s) { raw.filters.student_id = s.id; state.q = ''; state.page = 1; load(); },
    onClear: function () {
      raw.filters.student_id = 0;
      if (ctl.q.value.trim() === '') { state.q = ''; state.page = 1; load(); } // tombol hapus; bila sedang mengetik, pencarian teks di bawah yang memuat ulang
    }
  });
  if (raw.student) { studentCombo.setValue(raw.student); }
  ctl.q.addEventListener('input', App.debounce(function () { if (studentCombo.value) { return; } state.q = ctl.q.value.trim(); state.page = 1; load(); }, 260));
  $('#filters').addEventListener('submit', function (e) { e.preventDefault(); });
  bind(ctl.category, 'category'); bind(ctl.status, 'status'); bind(ctl.bank, 'bank_id', true); bind(ctl.from, 'from'); bind(ctl.to, 'to');

  $$('.chip[data-range]').forEach(function (c) {
    c.addEventListener('click', function () {
      var t = today(), from = new Date(t);
      if (c.dataset.range === 'week') { from.setDate(from.getDate() - 6); } else if (c.dataset.range === 'month') { from.setDate(1); }
      state.from = iso(from); state.to = iso(t); ctl.from.value = state.from; ctl.to.value = state.to; state.page = 1; load();
    });
  });
  var toolbar = $('#filters'), toggle = $('#f-toggle');
  toggle.addEventListener('click', function () { var open = !toolbar.classList.contains('is-open'); toolbar.classList.toggle('is-open', open); toggle.setAttribute('aria-expanded', String(open)); });
  if (filterCount() > 0) { toolbar.classList.add('is-open'); toggle.setAttribute('aria-expanded', 'true'); }

  $('#f-reset').addEventListener('click', function () {
    state.q = ''; state.category = ''; state.status = ''; state.bank_id = 0; state.from = ''; state.to = ''; state.sort = 'date'; state.dir = 'desc'; state.page = 1;
    raw.filters.student_id = 0; studentCombo.clear();
    syncControls(); sorter.paint(); load();
  });

  App.watch(['payments', 'students', 'accounts'], function () { return load({ background: true }); }, data.rev);
})();
